<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BudgetEntry;
use App\Models\Kegiatan;
use App\Models\Opd;
use App\Models\PrioritasNasional;
use App\Models\Program;
use App\Models\Subkegiatan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Status counts, master counts and pagu totals for the requested fiscal year, scoped to
     * the operator's SKPD when the caller is an operator.
     *
     * Nominal values follow the `status` filter (default Disetujui) so statuses are never mixed
     * into one unlabelled number; `nominal_per_status` always lists every status separately.
     */
    public function summary(Request $request): JsonResponse
    {
        $request->validate([
            'tahun' => 'nullable|string|size:4',
            'status' => 'nullable|in:'.implode(',', RecapQuery::STATUS_FILTERS),
        ]);

        $user = $request->user();
        $tahun = $request->query('tahun');
        $status = $request->query('status', 'Disetujui');
        $isOperator = $user->role_id === 'OPERATOR';
        $operatorOpd = $isOperator ? ($user->opd_id ?: -1) : null;

        $all = BudgetEntry::query();
        if ($tahun) {
            $all->where('tahun', $tahun);
        }
        if ($isOperator) {
            $all->where('opd_id', $operatorOpd);
        }

        $headline = clone $all;
        match ($status) {
            'semua' => null,
            'non_draft' => $headline->where('status', '!=', 'Draft'),
            default => $headline->where('status', $status),
        };

        $byStatus = (clone $all)
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        // Subkegiatan pagu is per entry, so it is summed row by row.
        $subTotals = (clone $headline)->selectRaw(
            'COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd'
        )->toBase()->first();

        // Program/Kegiatan pagu repeats on every entry of the same Program/Kegiatan, so each
        // Program/Kegiatan is counted once (aturan "terpisah per tingkat", tidak digabung).
        $tierTotal = function (string $idColumn, string $kuaColumn, string $rapbdColumn) use ($headline): array {
            $rows = (clone $headline)
                ->selectRaw("{$idColumn}, MAX({$kuaColumn}) as kua, MAX({$rapbdColumn}) as rapbd")
                ->groupBy($idColumn)
                ->get();

            return [(int) $rows->sum('kua'), (int) $rows->sum('rapbd')];
        };

        [$programKua, $programRapbd] = $tierTotal('program_id', 'kua_ppas_program', 'rapbd_program');
        [$kegiatanKua, $kegiatanRapbd] = $tierTotal('kegiatan_id', 'kua_ppas_kegiatan', 'rapbd_kegiatan');

        $perPrioritasNasional = (clone $headline)
            ->selectRaw('prioritas_nasional_id, COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd')
            ->groupBy('prioritas_nasional_id')
            ->get();
        $pnNames = PrioritasNasional::withTrashed()->whereIn('id', $perPrioritasNasional->pluck('prioritas_nasional_id'))->get(['id', 'kode', 'nama'])->keyBy('id');

        $perOpd = (clone $headline)
            ->selectRaw('opd_id, COUNT(*) as n, COALESCE(SUM(kua_ppas_subkegiatan), 0) as kua, COALESCE(SUM(rapbd_subkegiatan), 0) as rapbd')
            ->groupBy('opd_id')
            ->get();
        $opdNames = Opd::withTrashed()->whereIn('id', $perOpd->pluck('opd_id'))->get(['id', 'kode', 'singkatan', 'nama'])->keyBy('id');

        $lengkap = (clone $all)
            ->whereNotNull('rapbd_program')
            ->whereNotNull('rapbd_kegiatan')
            ->whereNotNull('rapbd_subkegiatan')
            ->count();

        // Master counts of the year (operators: masters of their own SKPD).
        $programs = Program::query()->where('status', 'Aktif')->when($tahun, fn ($q) => $q->where('tahun', $tahun))->when($isOperator, fn ($q) => $q->where('opd_id', $operatorOpd));
        $programIds = (clone $programs)->pluck('id');
        $kegiatans = Kegiatan::query()->where('status', 'Aktif')->when($tahun, fn ($q) => $q->where('tahun', $tahun))->when($isOperator, fn ($q) => $q->whereIn('program_id', $programIds));
        $kegiatanIds = (clone $kegiatans)->pluck('id');
        $subkegiatans = Subkegiatan::query()->where('status', 'Aktif')->when($tahun, fn ($q) => $q->where('tahun', $tahun))->when($isOperator, fn ($q) => $q->whereIn('kegiatan_id', $kegiatanIds));

        $statusCount = fn (string $s): int => (int) ($byStatus[$s]->total ?? 0);
        $kua = (int) $subTotals->kua;
        $rapbd = (int) $subTotals->rapbd;

        return response()->json([
            'data' => [
                'tahun' => $tahun,
                'status_scope' => $status,
                'total_opd' => $isOperator ? 1 : Opd::where('status', 'Aktif')->count(),
                'total_program' => $programIds->count(),
                'total_kegiatan' => $kegiatanIds->count(),
                'total_subkegiatan' => $subkegiatans->count(),
                'opd_pengusul' => (clone $all)->distinct('opd_id')->count('opd_id'),
                'total_entries' => array_sum(array_map(fn ($r) => (int) $r->total, $byStatus->all())),
                'total_pengajuan' => $statusCount('Diajukan') + $statusCount('Dikembalikan') + $statusCount('Disetujui'),
                'draft' => $statusCount('Draft'),
                'menunggu_verifikasi' => $statusCount('Diajukan'),
                'disetujui' => $statusCount('Disetujui'),
                'dikembalikan' => $statusCount('Dikembalikan'),
                'lengkap' => $lengkap,
                'nominal' => [
                    'kua_ppas_program' => $programKua,
                    'kua_ppas_kegiatan' => $kegiatanKua,
                    'kua_ppas_subkegiatan' => $kua,
                    'rapbd_program' => $programRapbd,
                    'rapbd_kegiatan' => $kegiatanRapbd,
                    'rapbd_subkegiatan' => $rapbd,
                    ...RecapQuery::diff($kua, $rapbd),
                ],
                'nominal_per_status' => collect(RecapQuery::STATUSES)->mapWithKeys(fn (string $s) => [$s => [
                    'jumlah' => $statusCount($s),
                    'kua_ppas_subkegiatan' => (int) ($byStatus[$s]->kua ?? 0),
                    'rapbd_subkegiatan' => (int) ($byStatus[$s]->rapbd ?? 0),
                ]]),
                'per_prioritas_nasional' => $perPrioritasNasional->map(fn ($row) => [
                    'prioritas_nasional_id' => (int) $row->prioritas_nasional_id,
                    'kode' => $pnNames->get($row->prioritas_nasional_id)?->kode,
                    'nama' => $pnNames->get($row->prioritas_nasional_id)?->nama,
                    'kua_ppas_subkegiatan' => (int) $row->kua,
                    'rapbd_subkegiatan' => (int) $row->rapbd,
                ])->sortBy('kode')->values(),
                'per_opd' => $perOpd->map(fn ($row) => [
                    'opd_id' => (int) $row->opd_id,
                    'kode' => $opdNames->get($row->opd_id)?->kode,
                    'singkatan' => $opdNames->get($row->opd_id)?->singkatan,
                    'nama' => $opdNames->get($row->opd_id)?->nama,
                    'jumlah' => (int) $row->n,
                    'kua_ppas_subkegiatan' => (int) $row->kua,
                    'rapbd_subkegiatan' => (int) $row->rapbd,
                ])->sortByDesc('rapbd_subkegiatan')->values(),
            ],
        ]);
    }
}
