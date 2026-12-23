<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class MasterDataController extends Controller
{
    protected string $modelClass;

    protected string $searchableField = 'nama';

    /**
     * Prefix of the automatic code (e.g. "KGT" gives KGT-0001) used when no code is sent.
     */
    protected ?string $codePrefix = null;

    protected array $fillableFields = [];

    /**
     * Human-readable entity label used in the activity log.
     */
    protected string $label = 'Master Data';

    /**
     * Whether the underlying table has a `tahun` column to filter on.
     */
    protected bool $filterableByTahun = true;

    public function index(Request $request): JsonResponse
    {
        $query = $this->modelClass::query();

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where($this->searchableField, 'like', "%{$search}%")
                    ->orWhere('kode', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($this->filterableByTahun && ($tahun = $request->query('tahun'))) {
            $query->where('tahun', $tahun);
        }

        $perPage = (int) $request->query('per_page', 15);
        $perPage = min($perPage, 100);

        $items = $query->latest('id')->paginate($perPage);

        return response()->json($items);
    }

    public function store(Request $request): JsonResponse
    {
        if ($this->codePrefix !== null && ! $request->filled('kode')) {
            $request->merge(['kode' => $this->nextCode((string) $request->input('tahun'))]);
        }

        $validated = $request->validate($this->storeRules());
        $item = $this->modelClass::create($validated);

        $this->logActivity($request, "Tambah {$this->label}", $item, 'success');

        return response()->json(['data' => $item], 201);
    }

    public function show(int $id): JsonResponse
    {
        $item = $this->modelClass::findOrFail($id);

        return response()->json(['data' => $item]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = $this->modelClass::findOrFail($id);
        $validated = $request->validate($this->updateRules($id));
        $item->update($validated);

        $this->logActivity($request, "Ubah {$this->label}", $item, 'info');

        return response()->json(['data' => $item->fresh()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $item = $this->modelClass::findOrFail($id);

        if ($usedBy = $this->usedBy($item)) {
            return response()->json([
                'message' => "{$this->label} tidak dapat dihapus karena masih digunakan oleh {$usedBy}.",
            ], 422);
        }

        $item->delete();

        $this->logActivity($request, "Hapus {$this->label}", $item, 'warning');

        return response()->json(['message' => 'Data berhasil dihapus.']);
    }

    private function nextCode(string $tahun): string
    {
        $last = $this->modelClass::withTrashed()->where('tahun', $tahun)->where('kode', 'like', "{$this->codePrefix}-%")->pluck('kode')
            ->map(fn (string $kode): int => (int) substr($kode, strlen($this->codePrefix) + 1))
            ->max() ?? 0;

        return sprintf('%s-%04d', $this->codePrefix, $last + 1);
    }

    /**
     * Tables that reference this entity: [table, column, label]. A record still
     * referenced by a non-deleted row cannot be deleted.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    protected function dependents(): array
    {
        return [];
    }

    /**
     * Value of this record that dependents reference (the primary key by default).
     */
    protected function referenceValue(Model $item): mixed
    {
        return $item->getKey();
    }

    protected function usedBy(Model $item): ?string
    {
        $value = $this->referenceValue($item);

        foreach ($this->dependents() as [$table, $column, $label]) {
            $query = DB::table($table)->where($column, $value);
            if (Schema::hasColumn($table, 'deleted_at')) {
                $query->whereNull('deleted_at');
            }
            if ($query->exists()) {
                return $label;
            }
        }

        return null;
    }

    protected function storeRules(): array
    {
        return [];
    }

    protected function updateRules(int $id): array
    {
        return $this->storeRules();
    }

    protected function logActivity(Request $request, string $action, Model $item, string $severity): void
    {
        $user = $request->user();
        $name = $item->getAttribute('nama') ?? $item->getAttribute('tahun') ?? "ID {$item->getKey()}";
        $kode = $item->getAttribute('kode');

        ActivityLog::create([
            'timestamp' => now(),
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role_id,
            'action' => $action,
            'module' => 'Master Data',
            'detail' => trim(($kode ? "{$kode} · " : '').$name),
            'severity' => $severity,
            'category' => 'modifikasi',
            'record_id' => (string) $item->getKey(),
            'record_label' => (string) $name,
        ]);
    }
}
