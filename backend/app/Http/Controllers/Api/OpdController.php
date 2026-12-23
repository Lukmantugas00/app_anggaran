<?php

namespace App\Http\Controllers\Api;

use App\Models\Opd;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OpdController extends MasterDataController
{
    protected string $modelClass = Opd::class;

    protected string $label = 'SKPD';

    protected bool $filterableByTahun = false;

    protected string $searchableField = 'nama';

    /** Admin tidak perlu mengetik kode: bila kosong, dibuat otomatis (SKPD-001, SKPD-002, ...). */
    public function store(Request $request): JsonResponse
    {
        if (! $request->filled('kode')) {
            $request->merge(['kode' => $this->nextCode()]);
        }

        return parent::store($request);
    }

    private function nextCode(): string
    {
        $last = Opd::withTrashed()->where('kode', 'like', 'SKPD-%')->pluck('kode')
            ->map(fn (string $kode): int => (int) substr($kode, 5))
            ->max() ?? 0;

        return sprintf('SKPD-%03d', $last + 1);
    }

    protected function storeRules(): array
    {
        return [
            'kode' => 'required|string|max:50|unique:opds,kode',
            'nama' => 'required|string|max:255',
            'singkatan' => 'nullable|string|max:50',
            'kepala_opd' => 'nullable|string|max:255',
            'status' => 'required|in:Aktif,Nonaktif',
        ];
    }

    protected function updateRules(int $id): array
    {
        return [
            ...$this->storeRules(),
            'kode' => 'sometimes|required|string|max:50|unique:opds,kode,'.$id,
        ];
    }

    protected function dependents(): array
    {
        return [
            ['budget_entries', 'opd_id', 'data anggaran'],
            ['programs', 'opd_id', 'Program'],
            ['users', 'opd_id', 'akun pengguna'],
        ];
    }
}
