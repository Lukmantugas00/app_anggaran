<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SubmissionPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubmissionPeriodController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SubmissionPeriod::query();

        // Audit A-2: the search is grouped so it can never bypass the status filter below.
        if ($search = trim((string) $request->query('search'))) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(fn ($q) => $q->where('tahap', 'like', $like)->orWhere('keterangan', 'like', $like));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = (int) $request->query('per_page', 15);
        $perPage = min($perPage, 100);

        $items = $query->latest('mulai')->paginate($perPage);

        return response()->json($items);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tahap' => 'required|string|max:255',
            'mulai' => 'required|date',
            'selesai' => 'required|date|after_or_equal:mulai',
            'status' => 'required|in:Dibuka,Akan Datang,Ditutup',
            'keterangan' => 'nullable|string',
        ]);

        $item = SubmissionPeriod::create($validated);
        $new = $this->snapshot($item);
        $this->log($request, 'Tambah Periode Pengisian', $item->id, $new, null, $new, 'info');

        return response()->json(['data' => $item], 201);
    }

    public function show(int $id): JsonResponse
    {
        $item = SubmissionPeriod::findOrFail($id);

        return response()->json(['data' => $item]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = SubmissionPeriod::findOrFail($id);

        $validated = $request->validate([
            'tahap' => 'sometimes|string|max:255',
            'mulai' => 'sometimes|date',
            'selesai' => 'sometimes|date|after_or_equal:mulai',
            'status' => 'sometimes|in:Dibuka,Akan Datang,Ditutup',
            'keterangan' => 'nullable|string',
        ]);

        $old = $this->snapshot($item);
        $item->update($validated);
        $new = $this->snapshot($item->fresh());

        // Audit A-3: schedule and status changes are traceable (only fields that changed).
        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));
        if ($changed !== []) {
            $action = $changed === ['status'] ? ($new['status'] === 'Dibuka' ? 'Buka Periode Pengisian' : 'Tutup Periode Pengisian') : 'Ubah Periode Pengisian';
            $this->log($request, $action, $item->id, $new, array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), 'info');
        }

        return response()->json(['data' => $item->fresh()]);
    }

    /**
     * Permanently deletes a period. An open (Dibuka) period must be closed first so running
     * submissions are never cut off by accident; every deletion is written to the audit log.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $item = SubmissionPeriod::findOrFail($id);

        if ($item->status === 'Dibuka') {
            return response()->json([
                'message' => "Periode {$item->tahap} masih Dibuka. Tutup periode terlebih dahulu sebelum menghapus.",
            ], 422);
        }

        $snapshot = $this->snapshot($item);
        $item->delete();
        $this->log($request, 'Hapus Periode Pengisian', $id, $snapshot, $snapshot, null, 'warning');

        return response()->json(['message' => 'Periode pengajuan berhasil dihapus.']);
    }

    /**
     * @return array{tahap: string, mulai: string|null, selesai: string|null, status: string, keterangan: string|null}
     */
    protected function snapshot(SubmissionPeriod $item): array
    {
        return [
            'tahap' => $item->tahap,
            'mulai' => $item->mulai?->toDateString(),
            'selesai' => $item->selesai?->toDateString(),
            'status' => $item->status,
            'keterangan' => $item->keterangan,
        ];
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    protected function log(Request $request, string $action, int $id, array $period, ?array $oldValues, ?array $newValues, string $severity): void
    {
        $user = $request->user();
        ActivityLog::create([
            'timestamp' => now(),
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role_id,
            'action' => $action,
            'module' => 'Pengaturan',
            'detail' => "{$period['tahap']} ({$period['mulai']} s.d. {$period['selesai']}, {$period['status']})",
            'severity' => $severity,
            'category' => 'modifikasi',
            'record_id' => (string) $id,
            'record_label' => (string) $period['tahap'],
            'target_route' => 'pengaturan-periode',
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }
}
