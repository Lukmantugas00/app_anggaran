<?php

namespace Database\Seeders;

use App\Models\TahunAnggaran;
use Illuminate\Database\Seeder;

class TahunAnggaranSeeder extends Seeder
{
    public function run(): void
    {
        $years = [
            ['tahun' => '2024', 'keterangan' => 'Tahun Anggaran Sebelumnya', 'status' => 'Arsip'],
            ['tahun' => '2025', 'keterangan' => 'Tahun Anggaran Berjalan', 'status' => 'Arsip'],
            ['tahun' => '2026', 'keterangan' => 'Tahun Anggaran Berjalan, RAPBD/RKA Perubahan 2026', 'status' => 'Aktif'],
        ];

        foreach ($years as $year) {
            TahunAnggaran::updateOrCreate(['tahun' => $year['tahun']], $year);
        }
    }
}
