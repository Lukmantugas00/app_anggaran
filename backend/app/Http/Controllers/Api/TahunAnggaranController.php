<?php

namespace App\Http\Controllers\Api;

use App\Models\TahunAnggaran;
use Illuminate\Database\Eloquent\Model;

class TahunAnggaranController extends MasterDataController
{
    protected string $modelClass = TahunAnggaran::class;

    protected string $label = 'Tahun Anggaran';

    protected string $searchableField = 'tahun';

    protected function storeRules(): array
    {
        return [
            'tahun' => 'required|string|max:4|unique:tahun_anggaran,tahun',
            'keterangan' => 'nullable|string|max:255',
            'status' => 'required|in:Aktif,Arsip',
        ];
    }

    protected function updateRules(int $id): array
    {
        return [
            ...$this->storeRules(),
            'tahun' => 'required|string|max:4|unique:tahun_anggaran,tahun,'.$id,
        ];
    }

    protected function dependents(): array
    {
        return [
            ['budget_entries', 'tahun', 'data anggaran'],
        ];
    }

    protected function referenceValue(Model $item): mixed
    {
        return $item->getAttribute('tahun');
    }
}
