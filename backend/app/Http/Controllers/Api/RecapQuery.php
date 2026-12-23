<?php

namespace App\Http\Controllers\Api;

use App\Models\BudgetEntry;
use App\Models\Indikator;
use App\Models\Kegiatan;
use App\Models\Opd;
use App\Models\PrioritasKabupaten;
use App\Models\PrioritasNasional;
use App\Models\PrioritasProvinsi;
use App\Models\Program;
use App\Models\Subkegiatan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Single source of every recapitulation number (FASE 6): dashboard, Rekapitulasi page,
 * report preview, Excel and PDF all read from this class, so they can never disagree.
 *
 * Aturan agregasi (disepakati, tidak menggabungkan tingkat):
 * - Pagu Subkegiatan dijumlah per usulan (satu usulan = satu Subkegiatan = total rinciannya).
 *   Total SKPD dan total prioritas memakai pagu Subkegiatan.
 * - Pagu Program dan Kegiatan tercatat berulang di setiap usulan, sehingga dihitung SEKALI per
 *   Program/Kegiatan (MAX); bila nilainya berbeda antar-usulan ditandai "tidak konsisten".
 * - Program + Kegiatan + Subkegiatan tidak pernah dijumlahkan menjadi satu angka.
 * - Setiap usulan memiliki tepat satu PN, satu PP, dan satu PK, sehingga rekap per prioritas
 *   tidak menghitung satu usulan dua kali pada tingkat yang sama.
 * - Angka utama memakai filter status (default: Disetujui); rincian per status selalu
 *   disertakan dengan label masing-masing.
 * - Selisih = RAPBD Perubahan - KUA-PPAS; Persentase = Selisih / KUA-PPAS x 100%.
 *   KUA-PPAS = 0 atau RAPBD belum diisi -> persentase tidak dihitung (null).
 */
class RecapQuery
{
    public const STATUSES = ['Draft', 'Diajukan', 'Dikembalikan', 'Disetujui'];

    /** Values accepted by the status filter. */
    public const STATUS_FILTERS = ['Draft', 'Diajukan', 'Dikembalikan', 'Disetujui', 'non_draft', 'semua'];

    /** @var array<string, string> filter key => budget_entries column */
    protected const FILTER_COLUMNS = [
        'opd_id' => 'opd_id',
        'prioritas_nasional_id' => 'prioritas_nasional_id',
        'prioritas_provinsi_id' => 'prioritas_provinsi_id',
        'prioritas_kabupaten_id' => 'prioritas_kabupaten_id',
        'program_id' => 'program_id',
        'kegiatan_id' => 'kegiatan_id',
        'subkegiatan_id' => 'subkegiatan_id',
    ];

    /** @var array<string, array{0: class-string, 1: string, 2: string}> tingkat => [model, column, label] */
    public const PRIORITAS = [
        'nasional' => [PrioritasNasional::class, 'prioritas_nasional_id', 'Prioritas Nasional'],
        'provinsi' => [PrioritasProvinsi::class, 'prioritas_provinsi_id', 'Prioritas Provinsi'],
        'kabupaten' => [PrioritasKabupaten::class, 'prioritas_kabupaten_id', 'Prioritas Kabupaten'],
    ];

    /**
     * @param  array{tahun: string, status: string, opd_id?: int|null, prioritas_nasional_id?: int|null, prioritas_provinsi_id?: int|null, prioritas_kabupaten_id?: int|null, program_id?: int|null, kegiatan_id?: int|null, subkegiatan_id?: int|null}  $filters
     */
    public function __construct(public User $user, public array $filters) {}

    /**
     * Validates the shared filter set. Operators are always locked to their own SKPD.
     */
    public static function fromRequest(Request $request, string $defaultStatus = 'Disetujui'): self
    {
        $validated = $request->validate([
            'tahun' => 'required|string|size:4',
            'status' => 'nullable|in:'.implode(',', self::STATUS_FILTERS),
            'opd_id' => 'nullable|integer',
            'prioritas_nasional_id' => 'nullable|integer',
            'prioritas_provinsi_id' => 'nullable|integer',
            'prioritas_kabupaten_id' => 'nullable|integer',
            'program_id' => 'nullable|integer',
            'kegiatan_id' => 'nullable|integer',
            'subkegiatan_id' => 'nullable|integer',
        ], [], [
            'tahun' => 'tahun anggaran',
            'status' => 'status pengajuan',
            'opd_id' => 'SKPD',
            'prioritas_nasional_id' => 'Prioritas Nasional',
            'prioritas_provinsi_id' => 'Prioritas Provinsi',
            'prioritas_kabupaten_id' => 'Prioritas Kabupaten',
            'program_id' => 'Program',
            'kegiatan_id' => 'Kegiatan',
            'subkegiatan_id' => 'Subkegiatan',
        ]);

        $user = $request->user();
        $filters = ['tahun' => $validated['tahun'], 'status' => $validated['status'] ?? $defaultStatus];
        foreach (array_keys(self::FILTER_COLUMNS) as $key) {
            $filters[$key] = isset($validated[$key]) ? (int) $validated[$key] : null;
        }
        if ($user->role_id === 'OPERATOR') {
            $filters['opd_id'] = $user->opd_id ? (int) $user->opd_id : -1;
        }

        return new self($user, $filters);
    }

    /**
     * Entries matching every filter. With $applyStatus = false the status filter is skipped
     * (used for the per-status breakdown).
     */
    public function entries(bool $applyStatus = true): Builder
    {
        $query = BudgetEntry::query()->where('budget_entries.tahun', $this->filters['tahun']);

        foreach (self::FILTER_COLUMNS as $key => $column) {
            if (($this->filters[$key] ?? null) !== null) {
                $query->where("budget_entries.{$column}", $this->filters[$key]);
            }
        }

        if ($applyStatus) {
            match ($this->filters['status']) {
                'semua' => null,
                'non_draft' => $query->where('budget_entries.status', '!=', 'Draft'),
                default => $query->where('budget_entries.status', $this->filters['status']),
            };
        }

        return $query;
    }

    /** True when any filter besides tahun/status narrows the data. */
    public function narrowed(): bool
    {
        foreach (array_keys(self::FILTER_COLUMNS) as $key) {
            if (($this->filters[$key] ?? null) !== null && ! ($key === 'opd_id' && $this->user->role_id === 'OPERATOR')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Status label for output. Without verification, "Disetujui" is the result of
     * "Simpan Final" and is shown as "Final". The stored value does not change.
     */
    public static function displayStatus(string $status): string
    {
        return $status === 'Disetujui' && ! config('rapbd.verification_required') ? 'Final' : $status;
    }

    /**
     * Status summary for printed reports: verification-only rows are dropped when
     * verification is off and there is nothing in them.
     *
     * @param  array<string, array<string, int>>  $summary
     * @return array<string, array<string, int>>
     */
    public static function printableSummary(array $summary): array
    {
        $rows = [];
        foreach ($summary as $status => $figures) {
            $unused = in_array($status, ['Diajukan', 'Dikembalikan'], true) && $figures['jumlah'] === 0;
            if ($unused && ! config('rapbd.verification_required')) {
                continue;
            }
            $rows[self::displayStatus($status)] = $figures;
        }

        return $rows;
    }

    public function statusLabel(): string
    {
        return match ($this->filters['status']) {
            'semua' => 'Semua status ('.implode(', ', array_map(self::displayStatus(...), self::STATUSES)).')',
            'non_draft' => 'Diajukan, Dikembalikan, dan '.self::displayStatus('Disetujui'),
            default => self::displayStatus($this->filters['status']),
        };
    }

    /**
     * Human-readable filter list for report headers.
     *
     * @return array<string, string>
     */
    public function filterSummary(): array
    {
        $summary = ['Tahun Anggaran' => $this->filters['tahun'], 'Status' => $this->statusLabel()];
        $labels = [
            'opd_id' => ['SKPD', Opd::class],
            'prioritas_nasional_id' => ['Prioritas Nasional', PrioritasNasional::class],
            'prioritas_provinsi_id' => ['Prioritas Provinsi', PrioritasProvinsi::class],
            'prioritas_kabupaten_id' => ['Prioritas Kabupaten', PrioritasKabupaten::class],
            'program_id' => ['Program', Program::class],
            'kegiatan_id' => ['Kegiatan', Kegiatan::class],
            'subkegiatan_id' => ['Subkegiatan', Subkegiatan::class],
        ];
        foreach ($labels as $key => [$label, $model]) {
            $id = $this->filters[$key] ?? null;
            if ($id === null) {
                continue;
            }
            $record = $model::withTrashed()->find($id);
            $summary[$label] = $record ? trim(($record->kode ?? '').' '.($record->nama ?? '')) : "ID {$id}";
        }

        return $summary;
    }

    /**
     * Count and pagu Subkegiatan per status, ignoring the status filter (always labelled).
     *
     * @return array<string, array{jumlah: int, kua_ppas: int, rapbd_perubahan: int, rapbd_belum_diisi: int}>
     */
    public function statusBreakdown(): array
    {
        $rows = $this->entries(false)
            ->selectRaw('budget_entries.status, COUNT(*) as n, COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd, SUM(CASE WHEN rapbd_subkegiatan IS NULL THEN 1 ELSE 0 END) as kosong')
            ->groupBy('budget_entries.status')
            ->get()
            ->keyBy('status');

        $out = [];
        foreach (self::STATUSES as $status) {
            $row = $rows->get($status);
            $out[$status] = [
                'jumlah' => (int) ($row->n ?? 0),
                'kua_ppas' => (int) ($row->kua ?? 0),
                'rapbd_perubahan' => (int) ($row->rapbd ?? 0),
                'rapbd_belum_diisi' => (int) ($row->kosong ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Totals of the filtered scope (pagu Subkegiatan) with distinct master counts.
     *
     * @return array{jumlah_usulan: int, jumlah_opd: int, jumlah_program: int, jumlah_kegiatan: int, jumlah_subkegiatan: int, kua_ppas: int, rapbd_perubahan: int, selisih: int|null, pct: float|null, keterangan: string}
     */
    public function totals(): array
    {
        $row = $this->entries()->selectRaw(
            'COUNT(*) as n, COUNT(DISTINCT budget_entries.opd_id) as jo, COUNT(DISTINCT program_id) as jp, COUNT(DISTINCT kegiatan_id) as jk, COUNT(DISTINCT subkegiatan_id) as js, COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd'
        )->toBase()->first();

        $kua = (int) $row->kua;
        $rapbd = (int) $row->rapbd;

        return [
            'jumlah_usulan' => (int) $row->n,
            'jumlah_opd' => (int) $row->jo,
            'jumlah_program' => (int) $row->jp,
            'jumlah_kegiatan' => (int) $row->jk,
            'jumlah_subkegiatan' => (int) $row->js,
            'kua_ppas' => $kua,
            'rapbd_perubahan' => $rapbd,
            ...self::diff($kua, (int) $row->n > 0 ? $rapbd : null),
        ];
    }

    /**
     * One row per SKPD: distinct Program/Kegiatan/Subkegiatan, pagu Subkegiatan and the
     * per-status count. Returned as a query so the caller can sort and paginate in SQL.
     */
    public function opdQuery(?string $search = null, string $sort = 'kode', string $direction = 'asc'): Builder
    {
        $scoped = $this->entries()->toBase()
            ->selectRaw('budget_entries.opd_id, COUNT(*) as jumlah_usulan, COUNT(DISTINCT program_id) as jumlah_program, COUNT(DISTINCT kegiatan_id) as jumlah_kegiatan, COUNT(DISTINCT subkegiatan_id) as jumlah_subkegiatan, COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua_ppas, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd_perubahan')
            ->groupBy('budget_entries.opd_id');

        $statusCols = collect(self::STATUSES)
            ->map(fn (string $s) => "SUM(CASE WHEN budget_entries.status = '{$s}' THEN 1 ELSE 0 END) as n_".strtolower($s))
            ->implode(', ');
        $byStatus = $this->entries(false)->toBase()
            ->selectRaw("budget_entries.opd_id, {$statusCols}")
            ->groupBy('budget_entries.opd_id');

        $query = Opd::query()
            ->leftJoinSub($scoped, 'agg', 'agg.opd_id', '=', 'opds.id')
            ->leftJoinSub($byStatus, 'st', 'st.opd_id', '=', 'opds.id')
            ->select('opds.id', 'opds.kode', 'opds.nama', 'opds.singkatan')
            ->selectRaw('COALESCE(agg.jumlah_usulan, 0) as jumlah_usulan, COALESCE(agg.jumlah_program, 0) as jumlah_program, COALESCE(agg.jumlah_kegiatan, 0) as jumlah_kegiatan, COALESCE(agg.jumlah_subkegiatan, 0) as jumlah_subkegiatan, COALESCE(agg.kua_ppas, 0) as kua_ppas, COALESCE(agg.rapbd_perubahan, 0) as rapbd_perubahan')
            ->selectRaw('COALESCE(st.n_draft, 0) as n_draft, COALESCE(st.n_diajukan, 0) as n_diajukan, COALESCE(st.n_dikembalikan, 0) as n_dikembalikan, COALESCE(st.n_disetujui, 0) as n_disetujui');

        if ($this->filters['opd_id'] !== null) {
            $query->where('opds.id', $this->filters['opd_id']);
        } elseif ($this->narrowed()) {
            $query->whereNotNull('agg.opd_id');
        } else {
            $query->where(fn ($q) => $q->where('opds.status', 'Aktif')->orWhereNotNull('st.opd_id'));
        }

        if ($search !== null && trim($search) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search)).'%';
            $query->where(fn ($q) => $q->where('opds.nama', 'like', $like)
                ->orWhere('opds.kode', 'like', $like)
                ->orWhere('opds.singkatan', 'like', $like));
        }

        $sortable = ['kode' => 'opds.kode', 'nama' => 'opds.nama', 'jumlah_program' => 'jumlah_program', 'jumlah_kegiatan' => 'jumlah_kegiatan', 'jumlah_subkegiatan' => 'jumlah_subkegiatan', 'jumlah_usulan' => 'jumlah_usulan', 'kua_ppas' => 'kua_ppas', 'rapbd_perubahan' => 'rapbd_perubahan'];
        $query->orderBy($sortable[$sort] ?? 'opds.kode', $direction === 'desc' ? 'desc' : 'asc')->orderBy('opds.id');

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentOpd(object $row): array
    {
        $counts = [
            'Draft' => (int) $row->n_draft,
            'Diajukan' => (int) $row->n_diajukan,
            'Dikembalikan' => (int) $row->n_dikembalikan,
            'Disetujui' => (int) $row->n_disetujui,
        ];
        $parts = collect($counts)->filter()->map(fn (int $n, string $s) => "{$n} ".self::displayStatus($s))->values();
        $kua = (int) $row->kua_ppas;
        $rapbd = (int) $row->rapbd_perubahan;

        return [
            'id' => (int) $row->id,
            'kode' => $row->kode,
            'nama' => $row->nama,
            'singkatan' => $row->singkatan,
            'jumlah_usulan' => (int) $row->jumlah_usulan,
            'jumlah_program' => (int) $row->jumlah_program,
            'jumlah_kegiatan' => (int) $row->jumlah_kegiatan,
            'jumlah_subkegiatan' => (int) $row->jumlah_subkegiatan,
            'kua_ppas' => $kua,
            'rapbd_perubahan' => $rapbd,
            ...self::diff($kua, (int) $row->jumlah_usulan > 0 ? $rapbd : null),
            'status_counts' => $counts,
            'status_pengajuan' => $parts->isEmpty() ? 'Belum ada usulan' : $parts->implode(', '),
        ];
    }

    /**
     * Recap per Prioritas Nasional/Provinsi/Kabupaten with distribution share.
     */
    public function prioritasRows(string $tingkat): Collection
    {
        [$model, $column] = self::PRIORITAS[$tingkat];
        $sums = $this->entries()->toBase()
            ->selectRaw("{$column} as ref_id, COUNT(*) as n, COUNT(DISTINCT budget_entries.opd_id) as jo, COUNT(DISTINCT program_id) as jp, COUNT(DISTINCT kegiatan_id) as jk, COUNT(DISTINCT subkegiatan_id) as js, COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd")
            ->groupBy($column)
            ->get()
            ->keyBy('ref_id');

        $basis = (int) $sums->sum('rapbd');

        return $this->masters($model, $sums->keys(), $this->filters[$column] ?? null)
            ->map(function ($master) use ($sums, $basis) {
                $s = $sums->get($master->id);
                $kua = (int) ($s->kua ?? 0);
                $rapbd = (int) ($s->rapbd ?? 0);
                $n = (int) ($s->n ?? 0);

                return [
                    'id' => $master->id,
                    'kode' => $master->kode,
                    'nama' => $master->nama,
                    'jumlah_usulan' => $n,
                    'jumlah_opd' => (int) ($s->jo ?? 0),
                    'jumlah_program' => (int) ($s->jp ?? 0),
                    'jumlah_kegiatan' => (int) ($s->jk ?? 0),
                    'jumlah_subkegiatan' => (int) ($s->js ?? 0),
                    'kua_ppas' => $kua,
                    'rapbd_perubahan' => $rapbd,
                    ...self::diff($kua, $n > 0 ? $rapbd : null),
                    'distribusi_pct' => $basis > 0 ? round($rapbd / $basis * 100, 2) : null,
                ];
            })
            ->values();
    }

    /**
     * Matrix recap prioritas: baris = SKPD, kolom = prioritas (nilai = RAPBD Subkegiatan).
     *
     * @return array{priorities: Collection<int, array{id:int,kode:string,nama:string,label:string}>, rows: Collection<int, array<string,mixed>>, totals: array<string,int|float>}
     */
    public function prioritasMatrix(string $tingkat): array
    {
        [$model, $column] = self::PRIORITAS[$tingkat];

        $priorities = $this->masters($model, collect(), $this->filters[$column] ?? null)
            ->map(fn ($m) => [
                'id' => (int) $m->id,
                'kode' => (string) $m->kode,
                'nama' => (string) $m->nama,
                'label' => trim((string) $m->kode.' '.(string) $m->nama),
            ])->values();

        $sums = $this->entries()->toBase()
            ->selectRaw("budget_entries.opd_id as opd_id, {$column} as ref_id, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd")
            ->groupBy('budget_entries.opd_id', $column)
            ->get();

        $byOpd = [];
        foreach ($sums as $row) {
            $opdId = (int) $row->opd_id;
            $refId = (int) $row->ref_id;
            $byOpd[$opdId][$refId] = (int) $row->rapbd;
        }

        $opdIds = array_keys($byOpd);
        $opds = empty($opdIds)
            ? collect()
            : Opd::withTrashed()->whereIn('id', $opdIds)->orderBy('kode')->get(['id', 'kode', 'nama']);

        $totals = [];
        foreach ($priorities as $p) {
            $totals['p_'.$p['id']] = 0;
        }
        $totals['jumlah'] = 0;

        $rows = $opds->values()->map(function ($opd, $idx) use ($byOpd, $priorities, &$totals) {
            $row = [
                'no' => $idx + 1,
                'nama_skpd' => (string) $opd->nama,
            ];
            $sum = 0;
            foreach ($priorities as $p) {
                $val = (int) ($byOpd[(int) $opd->id][$p['id']] ?? 0);
                $key = 'p_'.$p['id'];
                $row[$key] = $val > 0 ? $val : null;
                $totals[$key] += $val;
                $sum += $val;
            }
            $row['jumlah'] = $sum > 0 ? $sum : null;
            $totals['jumlah'] += $sum;

            return $row;
        });

        return ['priorities' => $priorities, 'rows' => $rows, 'totals' => $totals];
    }

    /**
     * Program or Kegiatan pagu, counted once per master (MAX) and flagged when entries disagree.
     */
    public function tierRows(string $level): Collection
    {
        [$model, $column, $kuaCol, $rapbdCol, $parent] = match ($level) {
            'program' => [Program::class, 'program_id', 'kua_ppas_program', 'rapbd_program', 'opd'],
            'kegiatan' => [Kegiatan::class, 'kegiatan_id', 'kua_ppas_kegiatan', 'rapbd_kegiatan', 'program'],
        };

        $values = $this->entries()->toBase()
            ->selectRaw("{$column} as ref_id, COUNT(*) as n, COUNT(DISTINCT subkegiatan_id) as js, MAX({$kuaCol}) as kua, MIN({$kuaCol}) as kua_min, MAX({$rapbdCol}) as rapbd, MIN({$rapbdCol}) as rapbd_min, COUNT({$rapbdCol}) as rapbd_n")
            ->groupBy($column)
            ->get()
            ->keyBy('ref_id');

        return $this->masters($model, $values->keys(), $this->filters[$column] ?? null)
            ->load($parent === 'opd' ? 'opd:id,kode,singkatan,nama' : 'program:id,kode,nama')
            ->map(function ($master) use ($values, $parent) {
                $v = $values->get($master->id);
                $n = (int) ($v->n ?? 0);
                $kua = (int) ($v->kua ?? 0);
                $rapbd = $v && $v->rapbd !== null ? (int) $v->rapbd : null;
                $consistent = ! $v || ((int) $v->kua === (int) $v->kua_min && $v->rapbd === $v->rapbd_min && (int) $v->rapbd_n === $n);
                $parentModel = $master->{$parent};

                return [
                    'id' => $master->id,
                    'kode' => $master->kode,
                    'nama' => $master->nama,
                    'induk' => $parentModel ? ($parent === 'program' ? $parentModel->kode.' '.$parentModel->nama : $parentModel->nama) : '-',
                    'jumlah_usulan' => $n,
                    'jumlah_subkegiatan' => (int) ($v->js ?? 0),
                    'kua_ppas' => $kua,
                    'rapbd_perubahan' => $rapbd ?? 0,
                    ...self::diff($kua, $n > 0 ? $rapbd : null),
                    'konsisten' => $consistent,
                    'catatan' => $consistent ? '' : 'Pagu berbeda antar-usulan; dipakai nilai tertinggi. Periksa data.',
                ];
            })
            ->values();
    }

    /**
     * Pagu Subkegiatan summed per Subkegiatan.
     */
    public function subkegiatanRows(): Collection
    {
        $sums = $this->entries()->toBase()
            ->selectRaw('subkegiatan_id as ref_id, COUNT(*) as n, COUNT(DISTINCT budget_entries.opd_id) as jo, COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd, SUM(CASE WHEN rapbd_subkegiatan IS NULL THEN 1 ELSE 0 END) as kosong')
            ->groupBy('subkegiatan_id')
            ->get()
            ->keyBy('ref_id');

        return $this->masters(Subkegiatan::class, $sums->keys(), $this->filters['subkegiatan_id'])
            ->load('kegiatan:id,kode,nama')
            ->map(function ($master) use ($sums) {
                $s = $sums->get($master->id);
                $n = (int) ($s->n ?? 0);
                $kua = (int) ($s->kua ?? 0);
                $rapbd = (int) ($s->rapbd ?? 0);

                return [
                    'id' => $master->id,
                    'kode' => $master->kode,
                    'nama' => $master->nama,
                    'induk' => $master->kegiatan ? "{$master->kegiatan->kode} {$master->kegiatan->nama}" : '-',
                    'jumlah_usulan' => $n,
                    'jumlah_opd' => (int) ($s->jo ?? 0),
                    'kua_ppas' => $kua,
                    'rapbd_perubahan' => $rapbd,
                    ...self::diff($kua, $n > 0 ? $rapbd : null),
                    'rapbd_belum_diisi' => (int) ($s->kosong ?? 0),
                ];
            })
            ->values();
    }

    /**
     * Comparison KUA-PPAS vs RAPBD per SKPD / Program / Kegiatan / Subkegiatan / usulan.
     */
    public function perbandinganRows(string $tingkat): Collection
    {
        return match ($tingkat) {
            'opd' => $this->opdQuery(sort: 'kode')->toBase()->get()->map(fn ($r) => self::presentOpd($r))
                ->filter(fn (array $r) => $r['jumlah_usulan'] > 0)
                ->map(fn (array $r) => [...$r, 'nama' => $r['nama'], 'kode' => $r['kode']])->values(),
            'program', 'kegiatan' => $this->tierRows($tingkat)->filter(fn (array $r) => $r['jumlah_usulan'] > 0)->values(),
            'subkegiatan' => $this->subkegiatanRows()->filter(fn (array $r) => $r['jumlah_usulan'] > 0)->values(),
            'usulan' => $this->usulanRows(),
        };
    }

    /**
     * One row per usulan (entry) with status dates; used by the status and comparison reports.
     */
    public function usulanRows(): Collection
    {
        return $this->entries()
            ->with(['opd:id,kode,singkatan,nama', 'subkegiatan:id,kode,nama', 'verifiedBy:id,name'])
            ->orderBy('budget_entries.opd_id')
            ->orderBy('budget_entries.nomor_urut')
            ->get(['id', 'nomor_urut', 'opd_id', 'subkegiatan_id', 'status', 'kua_ppas_subkegiatan', 'rapbd_subkegiatan', 'submitted_at', 'verified_at', 'verified_by'])
            ->map(function (BudgetEntry $e) {
                $kua = (int) $e->kua_ppas_subkegiatan;
                $rapbd = $e->rapbd_subkegiatan === null ? null : (int) $e->rapbd_subkegiatan;

                return [
                    'id' => $e->id,
                    'nomor_urut' => $e->nomor_urut,
                    'kode' => $e->subkegiatan?->kode ?? '-',
                    'nama' => $e->subkegiatan?->nama ?? '-',
                    'opd' => $e->opd?->nama ?? '-',
                    'status' => self::displayStatus($e->status),
                    'submitted_at' => $e->submitted_at?->toIso8601String(),
                    'verified_at' => $e->verified_at?->toIso8601String(),
                    'verifikator' => $e->verifiedBy?->name,
                    'kua_ppas' => $kua,
                    'rapbd_perubahan' => $rapbd ?? 0,
                    ...self::diff($kua, $rapbd),
                ];
            });
    }

    /**
     * Sinkronisasi / Daftar Tindak Lanjut rows (one row per usulan), ordered by OPD then hierarchy.
     *
     * @return Collection<int, array<string,mixed>>
     */
    public function sinkronisasiRows(): Collection
    {
        $rows = $this->entries()
            ->with([
                'prioritasNasional:id,kode,nama',
                'prioritasProvinsi:id,kode,nama',
                'prioritasKabupaten:id,kode,nama',
                'program:id,kode,nama',
                'kegiatan:id,kode,nama',
                'subkegiatan:id,kode,nama',
                'opd:id,kode,nama',
            ])
            ->leftJoin('indikators as ip', 'ip.id', '=', 'budget_entries.indikator_program_id')
            ->leftJoin('indikators as ik', 'ik.id', '=', 'budget_entries.indikator_kegiatan_id')
            ->leftJoin('indikators as isub', 'isub.id', '=', 'budget_entries.indikator_subkegiatan_id')
            ->leftJoin('opds as o', 'o.id', '=', 'budget_entries.opd_id')
            ->leftJoin('programs as p', 'p.id', '=', 'budget_entries.program_id')
            ->leftJoin('kegiatans as k', 'k.id', '=', 'budget_entries.kegiatan_id')
            ->leftJoin('subkegiatans as s', 's.id', '=', 'budget_entries.subkegiatan_id')
            ->orderBy('o.kode')
            ->orderBy('p.kode')
            ->orderBy('k.kode')
            ->orderBy('s.kode')
            ->orderBy('budget_entries.nomor_urut')
            ->select('budget_entries.*', 'ip.nama as indikator_program_nama', 'ik.nama as indikator_kegiatan_nama', 'isub.nama as indikator_subkegiatan_nama')
            ->get();

        $no = 0;

        return $rows->map(function (BudgetEntry $e) use (&$no) {
            $no++;
            $prog = $e->program;
            $keg = $e->kegiatan;
            $sub = $e->subkegiatan;

            $progLabel = $prog ? (string) $prog->nama : '-';
            $kegLabel = $keg ? (string) $keg->nama : '-';
            $subLabel = $sub ? (string) $sub->nama : '-';

            $indikator = collect([
                $e->indikator_program_nama,
                $e->indikator_kegiatan_nama,
                $e->indikator_subkegiatan_nama,
            ])->map(fn ($v) => trim((string) ($v ?? '')))->filter()->implode(' / ');

            return [
                'no' => $no,
                'prioritas_nasional' => $e->prioritasNasional?->nama ?? '-',
                'program_kegiatan_sub' => $progLabel.' / '.$kegLabel.' / '.$subLabel,
                'indikator' => $indikator !== '' ? $indikator : '-',
                'pagu' => (int) ($e->kua_ppas_subkegiatan ?? 0),
                'keterangan' => trim((string) ($e->catatan_operator ?? '')) !== '' ? (string) $e->catatan_operator : '',
                'skpd_pelaksana' => trim((string) ($e->pelaksana_opd ?? '')) !== '' ? (string) $e->pelaksana_opd : ($e->opd?->nama ?? '-'),
            ];
        })->values();
    }

    /**
     * Rincian rows joined to the scoped entries (streamed with a cursor for exports).
     */
    public function rincianQuery(): QueryBuilder
    {
        return DB::table('budget_entry_details as d')
            ->joinSub($this->entries()->toBase()->select('budget_entries.id', 'budget_entries.nomor_urut', 'budget_entries.opd_id', 'budget_entries.program_id', 'budget_entries.kegiatan_id', 'budget_entries.subkegiatan_id', 'budget_entries.status'), 'e', 'e.id', '=', 'd.budget_entry_id')
            ->leftJoin('opds as o', 'o.id', '=', 'e.opd_id')
            ->leftJoin('programs as p', 'p.id', '=', 'e.program_id')
            ->leftJoin('kegiatans as k', 'k.id', '=', 'e.kegiatan_id')
            ->leftJoin('subkegiatans as s', 's.id', '=', 'e.subkegiatan_id')
            ->select('d.id', 'd.uraian', 'd.volume', 'd.satuan', 'd.harga_satuan', 'd.jumlah', 'd.keterangan', 'e.id as entry_id', 'e.nomor_urut', 'e.status', 'o.singkatan as opd_singkatan', 'o.nama as opd_nama', 'p.kode as prog_kode', 'p.nama as prog_nama', 'k.kode as keg_kode', 'k.nama as keg_nama', 's.kode as sub_kode', 's.nama as sub_nama')
            ->orderBy('o.kode')->orderBy('p.kode')->orderBy('k.kode')->orderBy('s.kode')->orderBy('e.nomor_urut')->orderBy('d.id');
    }

    /**
     * Program -> Kegiatan -> Subkegiatan -> usulan tree. Program/Kegiatan show their own pagu
     * (once); Subkegiatan shows the sum of its usulan. Parents never add up their children.
     *
     * @return array<int, array<string, mixed>>
     */
    public function hierarchy(): array
    {
        $entries = $this->entries()
            ->with(['opd:id,singkatan,nama'])
            ->withCount('details')
            ->get(['id', 'nomor_urut', 'opd_id', 'program_id', 'kegiatan_id', 'subkegiatan_id', 'indikator_program_id', 'indikator_kegiatan_id', 'indikator_subkegiatan_id', 'status', 'kua_ppas_program', 'rapbd_program', 'kua_ppas_kegiatan', 'rapbd_kegiatan', 'kua_ppas_subkegiatan', 'rapbd_subkegiatan']);

        if ($entries->isEmpty()) {
            return [];
        }

        $programs = Program::withTrashed()->whereIn('id', $entries->pluck('program_id')->unique())->get(['id', 'kode', 'nama'])->keyBy('id');
        $kegiatans = Kegiatan::withTrashed()->whereIn('id', $entries->pluck('kegiatan_id')->unique())->get(['id', 'kode', 'nama'])->keyBy('id');
        $subs = Subkegiatan::withTrashed()->whereIn('id', $entries->pluck('subkegiatan_id')->unique())->get(['id', 'kode', 'nama'])->keyBy('id');
        $indikatorIds = $entries->flatMap(fn ($e) => [$e->indikator_program_id, $e->indikator_kegiatan_id, $e->indikator_subkegiatan_id])->filter()->unique();
        $indikator = Indikator::withTrashed()->whereIn('id', $indikatorIds)->get(['id', 'nama', 'target', 'satuan'])->keyBy('id');
        $indNames = fn (Collection $group, string $col) => $group->pluck($col)->unique()->filter()
            ->map(fn ($id) => $indikator->get($id) ? trim($indikator->get($id)->nama.' (Target: '.$indikator->get($id)->target.' '.$indikator->get($id)->satuan.')') : null)
            ->filter()->values()->all();

        $tier = function (Collection $group, string $kuaCol, string $rapbdCol): array {
            $kua = (int) $group->max($kuaCol);
            $rapbdValues = $group->pluck($rapbdCol);
            $rapbd = $rapbdValues->filter(fn ($v) => $v !== null)->isEmpty() ? null : (int) $rapbdValues->max();
            $consistent = $group->pluck($kuaCol)->unique()->count() === 1 && $rapbdValues->unique()->count() === 1;

            return ['kua_ppas' => $kua, 'rapbd_perubahan' => $rapbd ?? 0, ...self::diff($kua, $rapbd), 'konsisten' => $consistent];
        };

        return $entries->groupBy('program_id')->sortBy(fn ($g, $id) => $programs->get($id)?->kode)->map(function (Collection $pGroup, $programId) use ($programs, $kegiatans, $subs, $tier, $indNames) {
            return [
                'id' => (int) $programId,
                'tingkat' => 'Program',
                'kode' => $programs->get($programId)?->kode ?? '-',
                'nama' => $programs->get($programId)?->nama ?? '-',
                'indikator' => $indNames($pGroup, 'indikator_program_id'),
                'jumlah_usulan' => $pGroup->count(),
                ...$tier($pGroup, 'kua_ppas_program', 'rapbd_program'),
                'children' => $pGroup->groupBy('kegiatan_id')->sortBy(fn ($g, $id) => $kegiatans->get($id)?->kode)->map(function (Collection $kGroup, $kegiatanId) use ($kegiatans, $subs, $tier, $indNames) {
                    return [
                        'id' => (int) $kegiatanId,
                        'tingkat' => 'Kegiatan',
                        'kode' => $kegiatans->get($kegiatanId)?->kode ?? '-',
                        'nama' => $kegiatans->get($kegiatanId)?->nama ?? '-',
                        'indikator' => $indNames($kGroup, 'indikator_kegiatan_id'),
                        'jumlah_usulan' => $kGroup->count(),
                        ...$tier($kGroup, 'kua_ppas_kegiatan', 'rapbd_kegiatan'),
                        'children' => $kGroup->groupBy('subkegiatan_id')->sortBy(fn ($g, $id) => $subs->get($id)?->kode)->map(function (Collection $sGroup, $subId) use ($subs, $indNames) {
                            $kua = (int) $sGroup->sum('kua_ppas_subkegiatan');
                            $rapbd = (int) $sGroup->sum('rapbd_subkegiatan');

                            return [
                                'id' => (int) $subId,
                                'tingkat' => 'Subkegiatan',
                                'kode' => $subs->get($subId)?->kode ?? '-',
                                'nama' => $subs->get($subId)?->nama ?? '-',
                                'indikator' => $indNames($sGroup, 'indikator_subkegiatan_id'),
                                'jumlah_usulan' => $sGroup->count(),
                                'kua_ppas' => $kua,
                                'rapbd_perubahan' => $rapbd,
                                ...self::diff($kua, $rapbd),
                                'konsisten' => true,
                                'usulan' => $sGroup->sortBy('nomor_urut')->map(fn (BudgetEntry $e) => [
                                    'id' => $e->id,
                                    'nomor_urut' => $e->nomor_urut,
                                    'opd' => $e->opd?->nama ?? '-',
                                    'status' => $e->status,
                                    'jumlah_rincian' => (int) $e->details_count,
                                    'kua_ppas' => (int) $e->kua_ppas_subkegiatan,
                                    'rapbd_perubahan' => (int) $e->rapbd_subkegiatan,
                                    ...self::diff((int) $e->kua_ppas_subkegiatan, $e->rapbd_subkegiatan === null ? null : (int) $e->rapbd_subkegiatan),
                                ])->values()->all(),
                            ];
                        })->values()->all(),
                    ];
                })->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * Master records to list: the requested one when filtered by it; otherwise only referenced
     * records when other filters narrow the data, or every record of the year plus referenced ones.
     *
     * @param  class-string  $model
     */
    protected function masters(string $model, Collection $referencedIds, ?int $onlyId): Collection
    {
        $query = $model::withTrashed();
        if ($onlyId !== null) {
            $query->whereKey($onlyId);
        } elseif ($this->narrowed() || $this->user->role_id === 'OPERATOR') {
            $query->whereIn('id', $referencedIds->all());
        } else {
            $query->where(fn ($q) => $q->where(fn ($y) => $y->where('tahun', $this->filters['tahun'])->whereNull('deleted_at'))
                ->orWhereIn('id', $referencedIds->all()));
        }

        return $query->orderBy('kode')->get();
    }

    /**
     * Selisih = RAPBD - KUA-PPAS; Persentase = Selisih / KUA-PPAS x 100.
     * No RAPBD value, or KUA-PPAS = 0, means the percentage cannot be computed (null).
     *
     * @return array{selisih: int|null, pct: float|null, keterangan: string}
     */
    public static function diff(int $kua, ?int $rapbd): array
    {
        if ($rapbd === null) {
            return ['selisih' => null, 'pct' => null, 'keterangan' => 'RAPBD Perubahan belum diisi'];
        }

        $selisih = $rapbd - $kua;
        $arah = $selisih > 0 ? 'Naik' : ($selisih < 0 ? 'Turun' : 'Tetap');

        if ($kua === 0) {
            return ['selisih' => $selisih, 'pct' => null, 'keterangan' => $arah.'; KUA-PPAS 0, persentase tidak dapat dihitung'];
        }

        return ['selisih' => $selisih, 'pct' => round($selisih / $kua * 100, 2), 'keterangan' => $arah];
    }
}
