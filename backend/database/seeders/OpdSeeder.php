<?php

namespace Database\Seeders;

use App\Models\Opd;
use Illuminate\Database\Seeder;

/**
 * Master SKPD (Satuan Kerja Perangkat Daerah) 2026, sourced from "nama skpd 2026.xlsx".
 *
 * Idempotent: rows are matched by kode. The six pre-2026 OPD codes are renamed in place
 * to their SKPD counterpart first, so existing relations (users, programs, usulan) stay intact.
 * Nothing is deleted.
 */
class OpdSeeder extends Seeder
{
    /**
     * Old OPD kode => new SKPD kode.
     *
     * @var array<string, string>
     */
    public const LEGACY_CODES = [
        '1.01.0.00.0.00.01' => '1.01.0.00.0.00.01.0000',
        '1.02.0.00.0.00.01' => '1.02.0.00.0.00.01.0000',
        '1.03.0.00.0.00.01' => '1.03.0.00.0.00.01.0000',
        '2.16.0.00.0.00.01' => '2.16.2.20.2.21.01.0000',
        '2.09.0.00.0.00.01' => '2.09.0.00.0.00.01.0000',
        '5.02.0.00.0.00.01' => '5.02.0.00.0.00.01.0000',
    ];

    /**
     * @var list<array{0: string, 1: string, 2: string}> [kode, nama, singkatan]
     */
    public const SKPD = [
        ['1.01.0.00.0.00.01.0000', 'Dinas Pendidikan', 'DISDIK'],
        ['1.02.0.00.0.00.01.0000', 'Dinas Kesehatan', 'DINKES'],
        ['1.02.0.00.0.00.01.0001', 'Puskesmas Tapin Utara', 'PKM-TAPINUTARA'],
        ['1.02.0.00.0.00.01.0002', 'Puskesmas Bakarangan', 'PKM-BAKARANGAN'],
        ['1.02.0.00.0.00.01.0003', 'Puskesmas Banua Padang', 'PKM-BANUAPADANG'],
        ['1.02.0.00.0.00.01.0004', 'Puskesmas Tambaruntung', 'PKM-TAMBARUNTUNG'],
        ['1.02.0.00.0.00.01.0005', 'Puskesmas Pandahan', 'PKM-PANDAHAN'],
        ['1.02.0.00.0.00.01.0006', 'Puskesmas Lokpaikat', 'PKM-LOKPAIKAT'],
        ['1.02.0.00.0.00.01.0007', 'Puskesmas Tambarangan', 'PKM-TAMBARANGAN'],
        ['1.02.0.00.0.00.01.0008', 'Puskesmas Salam Babaris', 'PKM-SALAMBABARIS'],
        ['1.02.0.00.0.00.01.0009', 'Puskesmas Piani', 'PKM-PIANI'],
        ['1.02.0.00.0.00.01.0010', 'Puskesmas Binuang', 'PKM-BINUANG'],
        ['1.02.0.00.0.00.01.0011', 'Puskesmas Hatungun', 'PKM-HATUNGUN'],
        ['1.02.0.00.0.00.01.0012', 'Puskesmas Baringin', 'PKM-BARINGIN'],
        ['1.02.0.00.0.00.01.0013', 'Puskesmas Margasari', 'PKM-MARGASARI'],
        ['1.02.0.00.0.00.02.0000', 'Rumah Sakit Umum Daerah Datu Sanggul', 'RSUD'],
        ['1.03.0.00.0.00.01.0000', 'Dinas Pekerjaan Umum dan Penataan Ruang', 'DPUPR'],
        ['1.04.2.10.0.00.01.0000', 'Dinas Perumahan, Kawasan Permukiman dan Pertanahan', 'DISPERKIMTAN'],
        ['1.05.0.00.0.00.01.0000', 'Satuan Polisi Pamong Praja dan Kebakaran', 'SATPOLPP'],
        ['1.05.0.00.0.00.02.0000', 'Badan Penanggulangan Bencana Daerah', 'BPBD'],
        ['1.06.0.00.0.00.01.0000', 'Dinas Sosial', 'DINSOS'],
        ['2.07.0.00.0.00.01.0000', 'Dinas Tenaga Kerja', 'DISNAKER'],
        ['2.08.0.00.0.00.01.0000', 'Dinas Pemberdayaan Perempuan dan Perlindungan Anak', 'DPPPA'],
        ['2.09.0.00.0.00.01.0000', 'Dinas Ketahanan Pangan', 'DKP'],
        ['2.11.0.00.0.00.01.0000', 'Dinas Lingkungan Hidup', 'DLH'],
        ['2.12.0.00.0.00.01.0000', 'Dinas Kependudukan dan Pencatatan Sipil', 'DISDUKCAPIL'],
        ['2.13.0.00.0.00.01.0000', 'Dinas Pemberdayaan Masyarakat dan Desa', 'DPMD'],
        ['2.14.0.00.0.00.01.0000', 'Dinas Pengendalian Penduduk dan Keluarga Berencana', 'DPPKB'],
        ['2.15.0.00.0.00.01.0000', 'Dinas Perhubungan', 'DISHUB'],
        ['2.16.2.20.2.21.01.0000', 'Dinas Komunikasi dan Informatika', 'DISKOMINFO'],
        ['2.18.0.00.0.00.01.0000', 'Dinas Penanaman Modal dan Pelayanan Terpadu Satu Pintu', 'DPMPTSP'],
        ['2.19.0.00.0.00.01.0000', 'Dinas Pemuda dan Olahraga', 'DISPORA'],
        ['2.22.3.26.0.00.01.0000', 'Dinas Kebudayaan dan Pariwisata', 'DISBUDPAR'],
        ['2.23.2.24.0.00.01.0000', 'Dinas Perpustakaan dan Kearsipan', 'DISPERSIP'],
        ['3.25.0.00.0.00.01.0000', 'Dinas Perikanan', 'DISKAN'],
        ['3.27.0.00.0.00.01.0000', 'Dinas Pertanian', 'DISTAN'],
        ['3.30.0.00.0.00.01.0000', 'Dinas Perdagangan', 'DISDAG'],
        ['3.31.2.17.0.00.01.0000', 'Dinas Perindustrian', 'DISPERIN'],
        ['4.01.0.00.0.00.01.0000', 'Sekretariat Daerah', 'SETDA'],
        ['4.02.0.00.0.00.01.0000', 'Sekretariat DPRD', 'SETWAN'],
        ['5.01.5.05.0.00.01.0000', 'Badan Perencanaan Pembangunan, Penelitian dan Pengembangan', 'BAPPELITBANG'],
        ['5.02.0.00.0.00.01.0000', 'Badan Keuangan dan Aset Daerah', 'BKAD'],
        ['5.02.0.00.0.00.01.0001', 'Pejabat Pengelola Keuangan Daerah (PPKD)', 'PPKD'],
        ['5.02.0.00.0.00.02.0000', 'Badan Pendapatan Daerah', 'BAPENDA'],
        ['5.03.5.04.0.00.01.0000', 'Badan Kepegawaian dan Pengembangan Sumber Daya Manusia', 'BKPSDM'],
        ['6.01.0.00.0.00.01.0000', 'Inspektorat', 'INSPEKTORAT'],
        ['7.01.0.00.0.00.01.0000', 'Kecamatan Piani', 'KEC-PIANI'],
        ['7.01.0.00.0.00.02.0000', 'Kecamatan Tapin Selatan', 'KEC-TAPINSELATAN'],
        ['7.01.0.00.0.00.02.0001', 'Kelurahan Tambarangan', 'KEL-TAMBARANGAN'],
        ['7.01.0.00.0.00.03.0000', 'Kecamatan Binuang', 'KEC-BINUANG'],
        ['7.01.0.00.0.00.03.0001', 'Kelurahan Binuang', 'KEL-BINUANG'],
        ['7.01.0.00.0.00.03.0002', 'Kelurahan Raya Belanti', 'KEL-RAYABELANTI'],
        ['7.01.0.00.0.00.03.0003', 'Kelurahan Karangan Putih', 'KEL-KARANGANPUTIH'],
        ['7.01.0.00.0.00.04.0000', 'Kecamatan Bungur', 'KEC-BUNGUR'],
        ['7.01.0.00.0.00.05.0000', 'Kecamatan Tapin Utara', 'KEC-TAPINUTARA'],
        ['7.01.0.00.0.00.05.0001', 'Kelurahan Kupang', 'KEL-KUPANG'],
        ['7.01.0.00.0.00.05.0002', 'Kelurahan Rantau Kiwa', 'KEL-RANTAUKIWA'],
        ['7.01.0.00.0.00.05.0003', 'Kelurahan Rangda Malingkung', 'KEL-RANGDAMALINGKUNG'],
        ['7.01.0.00.0.00.05.0004', 'Kelurahan Rantau Kanan', 'KEL-RANTAUKANAN'],
        ['7.01.0.00.0.00.06.0000', 'Kecamatan Bakarangan', 'KEC-BAKARANGAN'],
        ['7.01.0.00.0.00.07.0000', 'Kecamatan Candi Laras Selatan', 'KEC-CANDILARASSELATAN'],
        ['7.01.0.00.0.00.08.0000', 'Kecamatan Candi Laras Utara', 'KEC-CANDILARASUTARA'],
        ['7.01.0.00.0.00.09.0000', 'Kecamatan Hatungun', 'KEC-HATUNGUN'],
        ['7.01.0.00.0.00.10.0000', 'Kecamatan Salam Babaris', 'KEC-SALAMBABARIS'],
        ['7.01.0.00.0.00.11.0000', 'Kecamatan Tapin Tengah', 'KEC-TAPINTENGAH'],
        ['7.01.0.00.0.00.12.0000', 'Kecamatan Lokpaikat', 'KEC-LOKPAIKAT'],
        ['7.01.0.00.0.00.12.0001', 'Kelurahan Bitahan', 'KEL-BITAHAN'],
        ['8.01.0.00.0.00.01.0000', 'Badan Kesatuan Bangsa dan Politik', 'KESBANGPOL'],
    ];

    public function run(): void
    {
        foreach (self::LEGACY_CODES as $oldKode => $newKode) {
            $legacy = Opd::withTrashed()->where('kode', $oldKode)->first();

            if ($legacy && ! Opd::withTrashed()->where('kode', $newKode)->exists()) {
                $legacy->update(['kode' => $newKode]);
            }
        }

        foreach (self::SKPD as [$kode, $nama, $singkatan]) {
            $skpd = Opd::withTrashed()->firstOrNew(['kode' => $kode]);
            $skpd->fill(['nama' => $nama, 'singkatan' => $singkatan]);

            if (! $skpd->exists) {
                $skpd->status = 'Aktif';
            }

            $skpd->save();
        }
    }
}
