<?php

namespace Database\Seeders;

use App\Models\Kegiatan;
use App\Models\Program;
use App\Models\Subkegiatan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Renames Program/Kegiatan/Subkegiatan codes to PRG-0001 / KGT-0001 / SUB-0001, numbered per
 * year. Only codes change (relations use ids). Old codes are written to storage/app so the
 * change can be traced or reverted. Safe to run again.
 */
class MasterCodeRenumberSeeder extends Seeder
{
    public function run(): void
    {
        $changes = DB::transaction(function (): array {
            $changes = [];

            foreach ([Program::class => 'PRG', Kegiatan::class => 'KGT', Subkegiatan::class => 'SUB'] as $model => $prefix) {
                $rows = $model::withTrashed()->orderBy('tahun')->orderBy('id')->get();
                $last = [];

                foreach ($rows as $row) {
                    if (preg_match("/^{$prefix}-(\d+)$/", $row->kode, $match)) {
                        $last[$row->tahun] = max($last[$row->tahun] ?? 0, (int) $match[1]);
                    }
                }

                foreach ($rows as $row) {
                    if (str_starts_with($row->kode, "{$prefix}-")) {
                        continue;
                    }

                    $last[$row->tahun] = ($last[$row->tahun] ?? 0) + 1;
                    $code = sprintf('%s-%04d', $prefix, $last[$row->tahun]);
                    $changes[] = ['tabel' => $row->getTable(), 'id' => $row->id, 'kode_lama' => $row->kode, 'kode_baru' => $code];
                    $row->update(['kode' => $code]);
                }
            }

            return $changes;
        });

        if ($changes !== []) {
            Storage::disk('local')->put('kode-lama-'.now()->format('Ymd-His').'.json', json_encode($changes, JSON_PRETTY_PRINT));
        }

        $this->command?->info('Kode master diubah: '.count($changes).'.');
    }
}
