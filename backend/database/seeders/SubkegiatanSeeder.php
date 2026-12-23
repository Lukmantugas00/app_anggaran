<?php

namespace Database\Seeders;

use App\Models\Kegiatan;
use App\Models\Subkegiatan;
use Illuminate\Database\Seeder;

class SubkegiatanSeeder extends Seeder
{
    public function run(): void
    {
        $keg1 = Kegiatan::where('kode', '1.01.02.2.01')->first()->id;
        $keg2 = Kegiatan::where('kode', '1.01.02.2.02')->first()->id;
        $keg3 = Kegiatan::where('kode', '1.02.02.2.01')->first()->id;
        $keg4 = Kegiatan::where('kode', '1.03.10.2.01')->first()->id;
        $keg5 = Kegiatan::where('kode', '2.16.03.2.02')->first()->id;
        $keg6 = Kegiatan::where('kode', '2.09.02.2.01')->first()->id;

        $subkegiatans = [
            ['kode' => '1.01.02.2.01.0006', 'nama' => 'Rehabilitasi Sedang/Berat Ruang Kelas Sekolah Dasar', 'kegiatan_id' => $keg1, 'satuan_default' => 'Ruang Kelas', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.01.02.2.01.0014', 'nama' => 'Pengadaan Alat Praktik dan Peraga Siswa SD', 'kegiatan_id' => $keg1, 'satuan_default' => 'Paket', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.01.02.2.02.0004', 'nama' => 'Pembangunan Ruang Laboratorium Komputer SMP', 'kegiatan_id' => $keg2, 'satuan_default' => 'Unit', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.02.02.2.01.0009', 'nama' => 'Pengadaan Alat Kesehatan/Alat Penunjang Medik Fasilitas Pelayanan Kesehatan', 'kegiatan_id' => $keg3, 'satuan_default' => 'Unit', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.02.02.2.01.0022', 'nama' => 'Pengelolaan Pelayanan Kesehatan Gizi Masyarakat dan Penanganan Stunting', 'kegiatan_id' => $keg3, 'satuan_default' => 'Balita/Ibu', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '1.03.10.2.01.0003', 'nama' => 'Rehabilitasi Jalan Kabupaten Ruas Strategis', 'kegiatan_id' => $keg4, 'satuan_default' => 'Kilometer', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '2.16.03.2.02.0005', 'nama' => 'Pengembangan Aplikasi dan Integrasi Layanan Publik SPBE', 'kegiatan_id' => $keg5, 'satuan_default' => 'Sistem', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => '2.09.02.2.01.0002', 'nama' => 'Pengadaan Cadangan Pangan Pemerintah Daerah dan Bantuan Benih', 'kegiatan_id' => $keg6, 'satuan_default' => 'Ton', 'tahun' => '2026', 'status' => 'Aktif'],
        ];

        foreach ($subkegiatans as $subkegiatan) {
            Subkegiatan::updateOrCreate(['kode' => $subkegiatan['kode'], 'tahun' => $subkegiatan['tahun']], $subkegiatan);
        }
    }
}
