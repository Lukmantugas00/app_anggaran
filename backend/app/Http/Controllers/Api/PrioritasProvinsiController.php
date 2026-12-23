<?php

namespace App\Http\Controllers\Api;

use App\Models\PrioritasProvinsi;

class PrioritasProvinsiController extends MasterDataController
{
    protected string $modelClass = PrioritasProvinsi::class;

    protected string $label = 'Prioritas Provinsi';

    protected function storeRules(): array
    {
        return [
            'kode' => 'required|string|max:50',
            'nama' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'tahun' => 'required|string|max:4',
            'prioritas_nasional_id' => 'nullable|exists:prioritas_nasional,id',
            'status' => 'required|in:Aktif,Nonaktif',
        ];
    }

    protected function dependents(): array
    {
        return [
            ['prioritas_kabupaten', 'prioritas_provinsi_id', 'Prioritas Kabupaten'],
            ['budget_entries', 'prioritas_provinsi_id', 'data anggaran'],
        ];
    }
}
