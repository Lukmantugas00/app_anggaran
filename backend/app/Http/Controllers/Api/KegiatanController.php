<?php

namespace App\Http\Controllers\Api;

use App\Models\Kegiatan;

class KegiatanController extends MasterDataController
{
    protected string $modelClass = Kegiatan::class;

    protected string $label = 'Kegiatan';

    protected ?string $codePrefix = 'KGT';

    protected function storeRules(): array
    {
        return [
            'kode' => 'sometimes|required|string|max:50',
            'nama' => 'required|string|max:255',
            'program_id' => 'required|exists:programs,id',
            'tahun' => 'required|string|max:4',
            'status' => 'required|in:Aktif,Nonaktif',
        ];
    }

    protected function dependents(): array
    {
        return [
            ['subkegiatans', 'kegiatan_id', 'Subkegiatan'],
            ['budget_entries', 'kegiatan_id', 'data anggaran'],
        ];
    }
}
