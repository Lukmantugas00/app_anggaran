<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BudgetEntry;
use App\Models\Kegiatan;
use App\Models\PrioritasKabupaten;
use App\Models\PrioritasNasional;
use App\Models\PrioritasProvinsi;
use App\Models\Program;
use App\Models\Subkegiatan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Server-side recapitulation for the Rekapitulasi and Laporan pages.
 *
 * Aturan (sama dengan tampilan sebelumnya, tanpa menggabungkan tingkat):
 * - Prioritas Nasional/Provinsi/Kabupaten & Subkegiatan: pagu Subkegiatan dijumlah per entri.
 * - Program & Kegiatan: pagu dicatat sekali per Program/Kegiatan (tidak dijumlah per entri).
 * - Perbandingan & Validasi: satu baris per entri.
 */
class ReportController extends Controller
{
    /** @var array<int, string> */
    protected const LEVELS = [
        'nasional', 'provinsi', 'kabupaten', 'program', 'kegiatan', 'subkegiatan', 'perbandingan', 'validasi',
    ];

    public function rekap(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'level' => 'required|in:'.implode(',', self::LEVELS),
            'tahun' => 'required|string|size:4',
            'status_scope' => 'nullable|in:disetujui,non_draft,semua',
            'opd_id' => 'nullable|integer|exists:opds,id',
        ], [], [
            'level' => 'tingkat rekap',
            'tahun' => 'tahun anggaran',
            'status_scope' => 'cakupan status',
            'opd_id' => 'SKPD',
        ]);

        $level = $validated['level'];
        $tahun = $validated['tahun'];
        $scope = $validated['status_scope'] ?? 'disetujui';
        $query = $this->scopedEntries($request, $tahun, $scope, $validated['opd_id'] ?? null);

        $rows = match ($level) {
            'nasional' => $this->sumByMaster(PrioritasNasional::class, 'prioritas_nasional_id', $query, $tahun),
            'provinsi' => $this->sumByMaster(PrioritasProvinsi::class, 'prioritas_provinsi_id', $query, $tahun),
            'kabupaten' => $this->sumByMaster(PrioritasKabupaten::class, 'prioritas_kabupaten_id', $query, $tahun),
            'subkegiatan' => $this->sumByMaster(Subkegiatan::class, 'subkegiatan_id', $query, $tahun),
            'program' => $this->onceByMaster(Program::class, 'program_id', 'kua_ppas_program', 'rapbd_program', $query, $tahun),
            'kegiatan' => $this->onceByMaster(Kegiatan::class, 'kegiatan_id', 'kua_ppas_kegiatan', 'rapbd_kegiatan', $query, $tahun),
            'perbandingan', 'validasi' => $this->perEntry($query, $level === 'validasi'),
        };

        $kua = (int) $rows->sum('kua_ppas');
        $rapbd = (int) $rows->sum('rapbd_perubahan');

        return response()->json([
            'data' => $rows->values(),
            'totals' => ['kua_ppas' => $kua, 'rapbd_perubahan' => $rapbd, ...$this->diff($kua, $rapbd)],
            'meta' => [
                'level' => $level,
                'tahun' => $tahun,
                'status_scope' => $scope,
                'opd_id' => $request->user()->role_id === 'OPERATOR' ? $request->user()->opd_id : ($validated['opd_id'] ?? null),
            ],
        ]);
    }

    /**
     * Entries in the requested year and status scope; operators are always limited to their own SKPD.
     */
    protected function scopedEntries(Request $request, string $tahun, string $scope, ?int $opdId): Builder
    {
        $user = $request->user();
        $query = BudgetEntry::query()->where('tahun', $tahun);

        match ($scope) {
            'disetujui' => $query->where('status', 'Disetujui'),
            'non_draft' => $query->where('status', '!=', 'Draft'),
            default => null,
        };

        if ($user->role_id === 'OPERATOR') {
            $user->opd_id ? $query->where('opd_id', $user->opd_id) : $query->whereRaw('1 = 0');
        } elseif ($opdId) {
            $query->where('opd_id', $opdId);
        }

        return $query;
    }

    /**
     * @param  class-string<Model>  $model
     */
    protected function sumByMaster(string $model, string $column, Builder $query, string $tahun): Collection
    {
        $sums = (clone $query)
            ->selectRaw("{$column} as ref_id, COUNT(*) as n, COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd")
            ->groupBy($column)
            ->get()
            ->keyBy('ref_id');

        return $this->masterRows($model, $tahun, $sums->keys())->map(function (Model $master) use ($sums) {
            $sum = $sums->get($master->getKey());

            return $this->row($master, (int) ($sum->n ?? 0), (int) ($sum->kua ?? 0), (int) ($sum->rapbd ?? 0));
        });
    }

    /**
     * @param  class-string<Model>  $model
     */
    protected function onceByMaster(string $model, string $column, string $kuaColumn, string $rapbdColumn, Builder $query, string $tahun): Collection
    {
        $values = (clone $query)
            ->selectRaw("{$column} as ref_id, COUNT(*) as n, MAX({$kuaColumn}) as kua, MAX({$rapbdColumn}) as rapbd")
            ->groupBy($column)
            ->get()
            ->keyBy('ref_id');

        return $this->masterRows($model, $tahun, $values->keys())->map(function (Model $master) use ($values) {
            $value = $values->get($master->getKey());

            return $this->row($master, (int) ($value->n ?? 0), (int) ($value->kua ?? 0), (int) ($value->rapbd ?? 0));
        });
    }

    /**
     * Master records of the year, plus any (e.g. other-year) record that entries still reference.
     *
     * @param  class-string<Model>  $model
     */
    protected function masterRows(string $model, string $tahun, Collection $referencedIds): Collection
    {
        return $model::query()
            ->where(fn (Builder $q) => $q->where('tahun', $tahun)->orWhereIn('id', $referencedIds->all()))
            ->orderBy('kode')
            ->get();
    }

    protected function perEntry(Builder $query, bool $withValidation): Collection
    {
        return (clone $query)
            ->with(['subkegiatan:id,kode,nama', 'opd:id,nama,singkatan'])
            ->orderBy('opd_id')
            ->orderBy('nomor_urut')
            ->get()
            ->map(function (BudgetEntry $entry) use ($withValidation) {
                $kua = (int) $entry->kua_ppas_subkegiatan;
                $rapbd = $entry->rapbd_subkegiatan === null ? null : (int) $entry->rapbd_subkegiatan;
                $row = [
                    'id' => $entry->id,
                    'kode' => $entry->subkegiatan?->kode ?? '-',
                    'nama' => $entry->subkegiatan?->nama ?? '-',
                    'jumlah_entri' => 1,
                    'kua_ppas' => $kua,
                    'rapbd_perubahan' => $rapbd ?? 0,
                    'rapbd_terisi' => $rapbd !== null,
                    ...$this->diff($kua, $rapbd),
                    'status' => $entry->status,
                    'nomor_urut' => $entry->nomor_urut,
                    'opd' => $entry->opd?->nama,
                ];

                if ($withValidation) {
                    $check = $entry->autoCheck();
                    $row['auto_check_passed'] = $check['passed'];
                    $row['auto_checks'] = $check['checks'];
                    $row['catatan'] = $entry->catatan_verifikator ?: ($entry->catatan_operator ?: null);
                }

                return $row;
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(Model $master, int $count, int $kua, int $rapbd): array
    {
        return [
            'id' => $master->getKey(),
            'kode' => $master->getAttribute('kode'),
            'nama' => $master->getAttribute('nama'),
            'jumlah_entri' => $count,
            'kua_ppas' => $kua,
            'rapbd_perubahan' => $rapbd,
            ...$this->diff($kua, $rapbd),
        ];
    }

    /**
     * Shared FASE 6 rule (RecapQuery::diff): no RAPBD value or KUA-PPAS = 0 → no percentage.
     *
     * @return array{selisih: int|null, pct: float|null, keterangan: string}
     */
    protected function diff(int $kua, ?int $rapbd): array
    {
        return RecapQuery::diff($kua, $rapbd);
    }
}
