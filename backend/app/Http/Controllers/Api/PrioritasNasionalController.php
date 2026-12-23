<?php

namespace App\Http\Controllers\Api;

use App\Models\PrioritasNasional;

class PrioritasNasionalController extends MasterDataController
{
    protected string $modelClass = PrioritasNasional::class;

    protected string $label = 'Prioritas Nasional';

    protected function storeRules(): array
    {
        return [
            'kode' => 'required|string|max:50',
            'nama' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'tahun' => 'required|string|max:4',
            'status' => 'required|in:Aktif,Nonaktif',
        ];
    }

    protected function dependents(): array
    {
        return [
            ['prioritas_provinsi', 'prioritas_nasional_id', 'Prioritas Provinsi'],
            ['budget_entries', 'prioritas_nasional_id', 'data anggaran'],
        ];
    }
}
