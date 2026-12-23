<?php

namespace App\Http\Controllers\Api;

use App\Models\Program;

class ProgramController extends MasterDataController
{
    protected string $modelClass = Program::class;

    protected string $label = 'Program';

    protected ?string $codePrefix = 'PRG';

    protected function storeRules(): array
    {
        return [
            'kode' => 'sometimes|required|string|max:50',
            'nama' => 'required|string|max:255',
            'urusan' => 'nullable|string|max:255',
            'opd_id' => 'nullable|exists:opds,id',
            'tahun' => 'required|string|max:4',
            'status' => 'required|in:Aktif,Nonaktif',
        ];
    }

    protected function dependents(): array
    {
        return [
            ['kegiatans', 'program_id', 'Kegiatan'],
            ['budget_entries', 'program_id', 'data anggaran'],
        ];
    }
}
