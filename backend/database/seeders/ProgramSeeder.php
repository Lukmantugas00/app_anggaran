<?php

namespace Database\Seeders;

use App\Models\Opd;
use App\Models\Program;
use Illuminate\Database\Seeder;

class ProgramSeeder extends Seeder
{
    public function run(): void
    {
        $opdSd = Opd::where('kode', '1.01.0.00.0.00.01.0000')->first()->id;
        $opdKesehatan = Opd::where('kode', '1.02.0.00.0.00.01.0000')->first()->id;
        $opdPekerjaanUmum = Opd::where('kode', '1.03.0.00.0.00.01.0000')->first()->id;
        $opdKominfo = Opd::where('kode', '2.16.2.20.2.21.01.0000')->first()->id;
        $opdPangan = Opd::where('kode', '2.09.0.00.0.00.01.0000')->first()->id;

        $programs = [
            ['kode' => '1.01.02', 'nama' => 'Program Pengelolaan Pendidikan', 'urusan' => 'Urusan Wajib Pelayanan Dasar (Pendidikan)', 'opd_id' => $opdSd, 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.02.02', 'nama' => 'Program Pemenuhan Upaya Kesehatan Perorangan dan Masyarakat', 'urusan' => 'Urusan Wajib Pelayanan Dasar (Kesehatan)', 'opd_id' => $opdKesehatan, 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.03.10', 'nama' => 'Program Penyelenggaraan Jalan', 'urusan' => 'Urusan Wajib Pelayanan Dasar (Pekerjaan Umum)', 'opd_id' => $opdPekerjaanUmum, 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '2.16.03', 'nama' => 'Program Pengelolaan Aplikasi Informatika', 'urusan' => 'Urusan Wajib Non-Pelayanan Dasar (Kominfo)', 'opd_id' => $opdKominfo, 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '2.09.02', 'nama' => 'Program Peningkatan Diversifikasi dan Ketahanan Pangan Masyarakat', 'urusan' => 'Urusan Wajib Non-Pelayanan Dasar (Pangan)', 'opd_id' => $opdPangan, 'tahun' => '2026', 'status' => 'Aktif'],
        ];

        foreach ($programs as $program) {
            Program::updateOrCreate(['kode' => $program['kode'], 'tahun' => $program['tahun']], $program);
        }
    }
}
