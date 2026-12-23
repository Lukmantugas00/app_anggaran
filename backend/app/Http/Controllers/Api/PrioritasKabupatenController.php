<?php

namespace App\Http\Controllers\Api;

use App\Models\PrioritasKabupaten;

class PrioritasKabupatenController extends MasterDataController
{
    protected string $modelClass = PrioritasKabupaten::class;

    protected string $label = 'Prioritas Kabupaten';

    protected function storeRules(): array
    {
        return [
            'kode' => 'required|string|max:50',
            'nama' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'tahun' => 'required|string|max:4',
            'prioritas_provinsi_id' => 'nullable|exists:prioritas_provinsi,id',
            'status' => 'required|in:Aktif,Nonaktif',
        ];
    }

    protected function dependents(): array
    {
        return [
            ['budget_entries', 'prioritas_kabupaten_id', 'data anggaran'],
        ];
    }
}
