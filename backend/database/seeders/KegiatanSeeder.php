<?php

namespace Database\Seeders;

use App\Models\Kegiatan;
use App\Models\Program;
use Illuminate\Database\Seeder;

class KegiatanSeeder extends Seeder
{
    public function run(): void
    {
        $progPendidikan = Program::where('kode', '1.01.02')->first()->id;
        $progKesehatan = Program::where('kode', '1.02.02')->first()->id;
        $progJalan = Program::where('kode', '1.03.10')->first()->id;
        $progKominfo = Program::where('kode', '2.16.03')->first()->id;
        $progPangan = Program::where('kode', '2.09.02')->first()->id;

        $kegiatans = [
            ['kode' => '1.01.02.2.01', 'nama' => 'Pengelolaan Pendidikan Sekolah Dasar', 'program_id' => $progPendidikan, 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.01.02.2.02', 'nama' => 'Pengelolaan Pendidikan Sekolah Menengah Pertama', 'program_id' => $progPendidikan, 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.02.02.2.01', 'nama' => 'Penyediaan Fasilitas Pelayanan Kesehatan untuk UKM dan UKP Kewenangan Daerah', 'program_id' => $progKesehatan, 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.03.10.2.01', 'nama' => 'Penyelenggaraan Jalan Kabupaten/Kota', 'program_id' => $progJalan, 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '2.16.03.2.02', 'nama' => 'Pengelolaan e-Government di Lingkup Pemerintah Daerah Kabupaten/Kota', 'program_id' => $progKominfo, 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '2.09.02.2.01', 'nama' => 'Penyediaan dan Penyaluran Pangan Pokok atau Pangan Lainnya', 'program_id' => $progPangan, 'tahun' => '2026', 'status' => 'Aktif'],
        ];

        foreach ($kegiatans as $kegiatan) {
            Kegiatan::updateOrCreate(['kode' => $kegiatan['kode'], 'tahun' => $kegiatan['tahun']], $kegiatan);
        }
    }
}
