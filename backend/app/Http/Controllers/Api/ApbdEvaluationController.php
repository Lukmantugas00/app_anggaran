<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ApbdEvaluation;
use App\Models\BudgetEntry;
use App\Models\PrioritasKabupaten;
use App\Models\PrioritasNasional;
use App\Models\PrioritasProvinsi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * APBD evaluation: pagu per priority against total belanja daerah, program
 * conformity (RKPD / KUA-PPAS / R.APBD) and the schedule of preparation stages.
 */
class ApbdEvaluationController extends Controller
{
    /** Priority level => [model, budget_entries column]. */
    private const LEVELS = [
        'nasional' => [PrioritasNasional::class, 'prioritas_nasional_id'],
        'provinsi' => [PrioritasProvinsi::class, 'prioritas_provinsi_id'],
        'kabupaten' => [PrioritasKabupaten::class, 'prioritas_kabupaten_id'],
    ];

    public function show(Request $request): JsonResponse
    {
        $tahun = $request->validate(['tahun' => 'required|digits:4'])['tahun'];

        return response()->json(['data' => $this->present($tahun)]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tahun' => 'required|digits:4',
            'daerah' => 'nullable|string|max:255',
            'total_belanja' => 'nullable|integer|min:0',
            'pagu_prioritas' => 'present|array',
            'pagu_prioritas.*' => 'nullable|integer|min:0',
            'kesesuaian' => 'present|array',
            'kesesuaian.*' => 'nullable|integer|min:0',
            'tahapan' => 'present|array|max:30',
            'tahapan.*.uraian' => 'required|string|max:1000',
            'tahapan.*.batas' => 'nullable|string|max:500',
            'tahapan.*.nomor' => 'nullable|string|max:255',
            'tahapan.*.tanggal' => 'nullable|date_format:Y-m-d',
            'tahapan.*.status' => 'nullable|string|max:100',
        ]);

        ApbdEvaluation::updateOrCreate(['tahun' => $validated['tahun']], $validated);

        $user = $request->user();
        ActivityLog::create([
            'timestamp' => now(),
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role_id,
            'action' => 'Ubah Evaluasi APBD',
            'module' => 'Laporan',
            'detail' => "Evaluasi APBD tahun {$validated['tahun']}",
            'severity' => 'info',
            'category' => 'sistem',
        ]);

        return response()->json(['data' => $this->present($validated['tahun'])]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(string $tahun): array
    {
        $evaluation = ApbdEvaluation::where('tahun', $tahun)->first();
        $manual = $evaluation?->pagu_prioritas ?? [];

        $prioritas = [];
        foreach (self::LEVELS as $level => [$model, $column]) {
            $sums = BudgetEntry::query()->where('tahun', $tahun)->where('status', 'Disetujui')
                ->groupBy($column)->selectRaw("{$column} as id, sum(rapbd_subkegiatan) as total")->pluck('total', 'id');

            $prioritas[$level] = $model::query()->where('tahun', $tahun)->where('status', 'Aktif')->orderBy('kode')->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'kode' => $p->kode,
                    'nama' => $p->nama,
                    'pagu_aplikasi' => (int) ($sums[$p->id] ?? 0),
                    'pagu_isian' => $manual["{$level}:{$p->id}"] ?? null,
                ])->all();
        }

        $entries = BudgetEntry::query()->where('tahun', $tahun)->where('status', 'Disetujui');
        $kesesuaianData = [
            'kua_program' => (clone $entries)->whereNotNull('program_id')->distinct('program_id')->count('program_id'),
            'kua_kegiatan' => (clone $entries)->whereNotNull('kegiatan_id')->distinct('kegiatan_id')->count('kegiatan_id'),
            'kua_subkegiatan' => (clone $entries)->whereNotNull('subkegiatan_id')->distinct('subkegiatan_id')->count('subkegiatan_id'),
            'kua_pagu' => (int) (clone $entries)->sum('kua_ppas_subkegiatan'),
            'rapbd_program' => (clone $entries)->whereNotNull('program_id')->distinct('program_id')->count('program_id'),
            'rapbd_kegiatan' => (clone $entries)->whereNotNull('kegiatan_id')->distinct('kegiatan_id')->count('kegiatan_id'),
            'rapbd_subkegiatan' => (clone $entries)->whereNotNull('subkegiatan_id')->distinct('subkegiatan_id')->count('subkegiatan_id'),
            'rapbd_pagu' => (int) (clone $entries)->sum('rapbd_subkegiatan'),
        ];

        $stored = $evaluation?->kesesuaian ?? [];
        // RKPD stays manual (no RKPD source in system); KUA/RAPBD follow real data.
        $kesesuaian = array_merge($kesesuaianData, array_intersect_key($stored, array_flip(['rkpd_program', 'rkpd_kegiatan', 'rkpd_subkegiatan', 'rkpd_pagu'])));

        $totalBelanja = $evaluation?->total_belanja;
        if ($totalBelanja === null) {
            $totalBelanja = (int) BudgetEntry::query()->where('tahun', $tahun)->where('status', 'Disetujui')->sum('rapbd_subkegiatan');
        }

        return [
            'tahun' => $tahun,
            'daerah' => $evaluation?->daerah,
            'total_belanja' => $totalBelanja,
            'prioritas' => $prioritas,
            'kesesuaian' => (object) $kesesuaian,
            'tahapan' => $evaluation?->tahapan ?? [],
        ];
    }
}
