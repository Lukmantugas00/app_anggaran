<?php

namespace App\Http\Controllers\Api;

use App\Models\Indikator;
use Illuminate\Validation\Rule;

class IndikatorController extends MasterDataController
{
    protected string $modelClass = Indikator::class;

    protected string $label = 'Indikator';

    protected function storeRules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:50', Rule::unique('indikators', 'kode')->where('tahun', request('tahun'))],
            'tingkat' => 'required|in:Prioritas Nasional,Prioritas Provinsi,Prioritas Kabupaten,Program,Kegiatan,Subkegiatan',
            'referensi_id' => 'nullable|integer',
            'nama' => 'required|string|max:255',
            'target' => 'nullable|string|max:255',
            'satuan' => 'nullable|string|max:50',
            'tahun' => 'required|string|max:4',
        ];
    }

    protected function updateRules(int $id): array
    {
        return [
            ...$this->storeRules(),
            'kode' => ['required', 'string', 'max:50', Rule::unique('indikators', 'kode')->where('tahun', request('tahun'))->ignore($id)],
        ];
    }

    protected function dependents(): array
    {
        return [
            ['budget_entries', 'indikator_program_id', 'data anggaran'],
            ['budget_entries', 'indikator_kegiatan_id', 'data anggaran'],
            ['budget_entries', 'indikator_subkegiatan_id', 'data anggaran'],
        ];
    }
}
