<?php

namespace Database\Seeders;

use App\Models\PrioritasKabupaten;
use App\Models\PrioritasNasional;
use App\Models\PrioritasProvinsi;
use Illuminate\Database\Seeder;

class PrioritasSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $nasional = [
            ['kode' => 'PN-01', 'nama' => 'Penguatan Sumber Daya Manusia Berkualitas dan Berdaya Saing', 'deskripsi' => 'Peningkatan akses pendidikan, kesehatan ibu dan anak, serta penurunan stunting.', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => 'PN-02', 'nama' => 'Pengembangan Infrastruktur Konektivitas dan Ekonomi Daerah', 'deskripsi' => 'Pembangunan jalan strategis, irigasi, dan infrastruktur pelayanan dasar.', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => 'PN-03', 'nama' => 'Transformasi Digital Pelayanan Publik dan Tata Kelola Pemerintahan', 'deskripsi' => 'Digitalisasi SPBE, integrasi data daerah, dan keterbukaan informasi.', 'tahun' => '2026', 'status' => 'Aktif'],
            ['kode' => 'PN-04', 'nama' => 'Ketahanan Pangan Berkelanjutan dan Penguatan Ekonomi Kerakyatan', 'deskripsi' => 'Peningkatan produktivitas pertanian, cadangan pangan, dan dukungan UMKM.', 'tahun' => '2026', 'status' => 'Aktif'],
        ];

        foreach ($nasional as $item) {
            PrioritasNasional::updateOrCreate(
                ['kode' => $item['kode'], 'tahun' => $item['tahun']],
                $item
            );
        }

        $provinsi = [
            ['kode' => 'PP-01', 'nama' => 'Akselerasi Layanan Pendidikan Vokasi dan Kesehatan Primer Provinsi', 'deskripsi' => 'Sinkronisasi peningkatan sarana pendidikan menengah dan puskesmas.', 'tahun' => '2026', 'prioritas_nasional_id' => 'PN-01', 'status' => 'Aktif'],
            ['kode' => 'PP-02', 'nama' => 'Konektivitas Jalan Penghubung Sentra Produksi Antar Kabupaten', 'deskripsi' => 'Pemantapan jalan penghubung sentra pertanian dan pelabuhan regional.', 'tahun' => '2026', 'prioritas_nasional_id' => 'PN-02', 'status' => 'Aktif'],
            ['kode' => 'PP-03', 'nama' => 'Jaringan Infrastruktur Digital dan Satu Data Provinsi', 'deskripsi' => 'Perluasan jaringan serat optik kecamatan dan integrasi portal layanan.', 'tahun' => '2026', 'prioritas_nasional_id' => 'PN-03', 'status' => 'Aktif'],
            ['kode' => 'PP-04', 'nama' => 'Pengembangan Lumbung Pangan Regional dan Hilirisasi Komoditas', 'deskripsi' => 'Optimalisasi lahan sawah berkelanjutan dan sarana pascapanen.', 'tahun' => '2026', 'prioritas_nasional_id' => 'PN-04', 'status' => 'Aktif'],
        ];

        foreach ($provinsi as $item) {
            $nasional = PrioritasNasional::where('kode', $item['prioritas_nasional_id'])->first();
            if (! $nasional) {
                continue;
            }
            $item['prioritas_nasional_id'] = $nasional->id;
            PrioritasProvinsi::updateOrCreate(
                ['kode' => $item['kode'], 'tahun' => $item['tahun']],
                $item
            );
        }

        $kabupaten = [
            ['kode' => 'PK-01', 'nama' => 'Peningkatan Mutu Pendidikan Dasar dan Penuntasan Anak Putus Sekolah', 'deskripsi' => 'Rehabilitasi ruang kelas SD/SMP serta beasiswa siswa kurang mampu.', 'tahun' => '2026', 'prioritas_provinsi_id' => 'PP-01', 'status' => 'Aktif'],
            ['kode' => 'PK-02', 'nama' => 'Percepatan Penurunan Stunting dan Penguatan Puskesmas Pembantu', 'deskripsi' => 'Intervensi gizi spesifik, alat kesehatan puskesmas, dan posyandu aktif.', 'tahun' => '2026', 'prioritas_provinsi_id' => 'PP-01', 'status' => 'Aktif'],
            ['kode' => 'PK-03', 'nama' => 'Pemeliharaan Jalan Kabupaten dan Jembatan Desa Strategis', 'deskripsi' => 'Rehabilitasi berkala jalan penghubung kecamatan dan jembatan perdesaan.', 'tahun' => '2026', 'prioritas_provinsi_id' => 'PP-02', 'status' => 'Aktif'],
            ['kode' => 'PK-04', 'nama' => 'Digitalisasi Layanan Publik Kecamatan dan Keamanan Informasi', 'deskripsi' => 'Integrasi aplikasi perizinan dan infrastruktur jaringan OPD.', 'tahun' => '2026', 'prioritas_provinsi_id' => 'PP-03', 'status' => 'Aktif'],
            ['kode' => 'PK-05', 'nama' => 'Stabilisasi Pasokan Pangan dan Bantuan Sarana Produksi Tani', 'deskripsi' => 'Pengadaan benih unggul, pupuk organik, dan penguatan kelompok tani.', 'tahun' => '2026', 'prioritas_provinsi_id' => 'PP-04', 'status' => 'Aktif'],
        ];

        foreach ($kabupaten as $item) {
            $provinsi = PrioritasProvinsi::where('kode', $item['prioritas_provinsi_id'])->first();
            if (! $provinsi) {
                continue;
            }
            $item['prioritas_provinsi_id'] = $provinsi->id;
            PrioritasKabupaten::updateOrCreate(
                ['kode' => $item['kode'], 'tahun' => $item['tahun']],
                $item
            );
        }
    }
}
