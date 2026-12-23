<?php

namespace Database\Seeders;

use App\Models\Indikator;
use App\Models\Kegiatan;
use App\Models\PrioritasKabupaten;
use App\Models\PrioritasNasional;
use App\Models\PrioritasProvinsi;
use App\Models\Program;
use App\Models\Subkegiatan;
use Illuminate\Database\Seeder;

class IndikatorSeeder extends Seeder
{
    public function run(): void
    {
        $indikators = [
            ['kode' => 'PN-01.1', 'tingkat' => 'Prioritas Nasional', 'referensi_id' => null, 'nama' => 'Ketersediaan akses layanan pendidikan', 'target' => null, 'satuan' => 'Rp', 'tahun' => '2026'],
            ['kode' => 'PN-01.2', 'tingkat' => 'Prioritas Nasional', 'referensi_id' => null, 'nama' => 'Penurunan stunting', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => 'PN-02.1', 'tingkat' => 'Prioritas Nasional', 'referensi_id' => null, 'nama' => 'Pemeliharaan infrastruktur jalan', 'target' => null, 'satuan' => 'Km', 'tahun' => '2026'],
            ['kode' => 'PN-03.1', 'tingkat' => 'Prioritas Nasional', 'referensi_id' => null, 'nama' => 'Akses layanan digital primer', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => 'PN-04.1', 'tingkat' => 'Prioritas Nasional', 'referensi_id' => null, 'nama' => 'Cadangan pangan', 'target' => null, 'satuan' => 'Ton', 'tahun' => '2026'],
            ['kode' => 'PP-01.1', 'tingkat' => 'Prioritas Provinsi', 'referensi_id' => null, 'nama' => 'Mutu pendidikan vokasi dan kesehatan primer', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => 'PP-02.1', 'tingkat' => 'Prioritas Provinsi', 'referensi_id' => null, 'nama' => 'Jalan penghubung antar kabupaten', 'target' => null, 'satuan' => 'Km', 'tahun' => '2026'],
            ['kode' => 'PP-03.1', 'tingkat' => 'Prioritas Provinsi', 'referensi_id' => null, 'nama' => 'Jaringan digital satuData', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => 'PP-04.1', 'tingkat' => 'Prioritas Provinsi', 'referensi_id' => null, 'nama' => 'Lumbung pangan regional', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => 'PK-01.1', 'tingkat' => 'Prioritas Kabupaten', 'referensi_id' => null, 'nama' => 'Penutupan anak putus sekolah', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => 'PK-02.1', 'tingkat' => 'Prioritas Kabupaten', 'referensi_id' => null, 'nama' => 'Penurunan stunting', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => 'PK-03.1', 'tingkat' => 'Prioritas Kabupaten', 'referensi_id' => null, 'nama' => 'Rehabilitasi jalan komunikasi', 'target' => null, 'satuan' => 'Km', 'tahun' => '2026'],
            ['kode' => 'PK-04.1', 'tingkat' => 'Prioritas Kabupaten', 'referensi_id' => null, 'nama' => 'Aplikasi perizinan digital', 'target' => null, 'satuan' => 'Sistem', 'tahun' => '2026'],
            ['kode' => 'PK-05.1', 'tingkat' => 'Prioritas Kabupaten', 'referensi_id' => null, 'nama' => 'Stabilisasi pasokan pangan', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => '1.01.02.1', 'tingkat' => 'Program', 'referensi_id' => null, 'nama' => 'Pelayanan pendidikan bermutu', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => '1.02.02.1', 'tingkat' => 'Program', 'referensi_id' => null, 'nama' => 'Kesehatan masyarakat sehat', 'target' => null, 'satuan' => 'Persentase', 'tahun' => '2026'],
            ['kode' => '1.03.10.1', 'tingkat' => 'Program', 'referensi_id' => null, 'nama' => 'Lintasan jalan layak', 'target' => null, 'satuan' => 'Km', 'tahun' => '2026'],
            ['kode' => '2.16.03.1', 'tingkat' => 'Program', 'referensi_id' => null, 'nama' => 'Layanan digital terintegrasi', 'target' => null, 'satuan' => 'Sistem', 'tahun' => '2026'],
            ['kode' => '2.09.02.1', 'tingkat' => 'Program', 'referensi_id' => null, 'nama' => 'Ketahanan pangan', 'target' => null, 'satuan' => 'Ton', 'tahun' => '2026'],
            ['kode' => '1.01.02.2.01.1', 'tingkat' => 'Kegiatan', 'referensi_id' => null, 'nama' => 'Ketersediaan ruang kelas SD', 'target' => null, 'satuan' => 'Ruang Kelas', 'tahun' => '2026'],
            ['kode' => '1.01.02.2.02.1', 'tingkat' => 'Kegiatan', 'referensi_id' => null, 'nama' => 'Ketersediaan peralatan belajar SMP', 'target' => null, 'satuan' => 'Unit', 'tahun' => '2026'],
            ['kode' => '1.02.02.2.01.1', 'tingkat' => 'Kegiatan', 'referensi_id' => null, 'nama' => 'Fasilitas kesehatan UKM/UKP', 'target' => null, 'satuan' => 'Unit', 'tahun' => '2026'],
            ['kode' => '1.03.10.2.01.1', 'tingkat' => 'Kegiatan', 'referensi_id' => null, 'nama' => 'Jalan strategis terjaga', 'target' => null, 'satuan' => 'Km', 'tahun' => '2026'],
            ['kode' => '2.16.03.2.02.1', 'tingkat' => 'Kegiatan', 'referensi_id' => null, 'nama' => 'Aplikasi SPBE terintegrasi', 'target' => null, 'satuan' => 'Sistem', 'tahun' => '2026'],
            ['kode' => '2.09.02.2.01.1', 'tingkat' => 'Kegiatan', 'referensi_id' => null, 'nama' => 'Cadangan pangan berkualitas', 'target' => null, 'satuan' => 'Ton', 'tahun' => '2026'],
            ['kode' => '1.01.02.2.01.0006.1', 'tingkat' => 'Subkegiatan', 'referensi_id' => null, 'nama' => 'Rehabilitasi ruang kelas', 'target' => null, 'satuan' => 'Ruang Kelas', 'tahun' => '2026'],
            ['kode' => '1.01.02.2.01.0014.1', 'tingkat' => 'Subkegiatan', 'referensi_id' => null, 'nama' => 'Alat praktik siswa SD', 'target' => null, 'satuan' => 'Paket', 'tahun' => '2026'],
            ['kode' => '1.01.02.2.02.0004.1', 'tingkat' => 'Subkegiatan', 'referensi_id' => null, 'nama' => 'Ruang laboratorium komputer', 'target' => null, 'satuan' => 'Unit', 'tahun' => '2026'],
            ['kode' => '1.02.02.2.01.0009.1', 'tingkat' => 'Subkegiatan', 'referensi_id' => null, 'nama' => 'Peralatan kesehatan', 'target' => null, 'satuan' => 'Unit', 'tahun' => '2026'],
            ['kode' => '1.02.02.2.01.0022.1', 'tingkat' => 'Subkegiatan', 'referensi_id' => null, 'nama' => 'Program gizi dan stunting', 'target' => null, 'satuan' => 'Balita/Ibu', 'tahun' => '2026'],
            ['kode' => '1.03.10.2.01.0003.1', 'tingkat' => 'Subkegiatan', 'referensi_id' => null, 'nama' => 'Jalan strategis terawat', 'target' => null, 'satuan' => 'Kilometer', 'tahun' => '2026'],
            ['kode' => '2.16.03.2.02.0005.1', 'tingkat' => 'Subkegiatan', 'referensi_id' => null, 'nama' => 'Aplikasi layanan publik', 'target' => null, 'satuan' => 'Sistem', 'tahun' => '2026'],
            ['kode' => '2.09.02.2.01.0002.1', 'tingkat' => 'Subkegiatan', 'referensi_id' => null, 'nama' => 'Cadangan pangan dan benih', 'target' => null, 'satuan' => 'Ton', 'tahun' => '2026'],
        ];

        foreach ($indikators as $indikator) {
            $indikator['referensi_id'] ??= $this->resolveReferensiId($indikator);
            Indikator::updateOrCreate(['kode' => $indikator['kode'], 'tahun' => $indikator['tahun']], $indikator);
        }
    }

    /**
     * Indicator codes are "<kode induk>.<nomor>" (e.g. 1.01.02.1 → Program 1.01.02),
     * so the referenced record is found by stripping the last segment.
     *
     * @param  array{kode: string, tingkat: string, tahun: string}  $indikator
     */
    protected function resolveReferensiId(array $indikator): ?int
    {
        $parentKode = substr($indikator['kode'], 0, (int) strrpos($indikator['kode'], '.'));

        $model = match ($indikator['tingkat']) {
            'Prioritas Nasional' => PrioritasNasional::class,
            'Prioritas Provinsi' => PrioritasProvinsi::class,
            'Prioritas Kabupaten' => PrioritasKabupaten::class,
            'Program' => Program::class,
            'Kegiatan' => Kegiatan::class,
            'Subkegiatan' => Subkegiatan::class,
            default => null,
        };

        if ($model === null || $parentKode === '') {
            return null;
        }

        return $model::where('kode', $parentKode)->where('tahun', $indikator['tahun'])->value('id');
    }
}
