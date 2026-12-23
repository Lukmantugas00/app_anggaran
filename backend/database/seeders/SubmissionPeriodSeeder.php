<?php

namespace Database\Seeders;

use App\Models\SubmissionPeriod;
use Illuminate\Database\Seeder;

class SubmissionPeriodSeeder extends Seeder
{
    public function run(): void
    {
        $periods = [
            ['tahap' => 'Tahap I', 'mulai' => '2026-01-01', 'selesai' => '2026-03-31', 'status' => 'Ditutup', 'keterangan' => 'Pengajuan awal'],
            ['tahap' => 'Tahap II', 'mulai' => '2026-04-01', 'selesai' => '2026-06-30', 'status' => 'Dibuka', 'keterangan' => 'Pengajuan perubahan'],
            ['tahap' => 'Tahap III', 'mulai' => '2026-07-01', 'selesai' => '2026-09-30', 'status' => 'Akan Datang', 'keterangan' => 'Pengajuan akhir'],
        ];

        foreach ($periods as $period) {
            SubmissionPeriod::updateOrCreate(['tahap' => $period['tahap']], $period);
        }
    }
}
