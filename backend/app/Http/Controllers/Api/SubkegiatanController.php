<?php

namespace App\Http\Controllers\Api;

use App\Models\Subkegiatan;

class SubkegiatanController extends MasterDataController
{
    protected string $modelClass = Subkegiatan::class;

    protected string $label = 'Subkegiatan';

    protected ?string $codePrefix = 'SUB';

    protected function storeRules(): array
    {
        return [
            'kode' => 'sometimes|required|string|max:50',
            'nama' => 'required|string|max:255',
            'kegiatan_id' => 'required|exists:kegiatans,id',
            'satuan_default' => 'nullable|string|max:50',
            'tahun' => 'required|string|max:4',
            'status' => 'required|in:Aktif,Nonaktif',
        ];
    }

    protected function dependents(): array
    {
        return [
            ['budget_entries', 'subkegiatan_id', 'data anggaran'],
        ];
    }
}
