<?php

namespace Database\Seeders;

use App\Models\ApbdEvaluation;
use App\Models\PrioritasKabupaten;
use App\Models\PrioritasNasional;
use App\Models\PrioritasProvinsi;
use App\Models\TahunAnggaran;
use Illuminate\Database\Seeder;

/**
 * TA 2027 priorities and evaluation sheet, taken from "Tabel Evaluasi APBD TA 2027".
 * Idempotent: priorities are matched by kode, and an existing evaluation is left as is.
 */
class Apbd2027Seeder extends Seeder
{
    private const TAHUN = '2027';

    /** @var array<int, array{0: string, 1: int|null}> [nama, pagu isian] */
    private const NASIONAL = [
        ['Memperkokoh Ideologi Pancasila, Demokrasi dan Hak Azasi manusia', null],
        ['Memantapkan sistem pertahanan keamanan negara yang mendorong kemandirian bangsa melalui swasembada pangan, energi, air ekonomi syariah, ekonomi digital, ekonomi hijau dan ekonomi biru', 12531350852],
        ['Melanjutkan pegembangan infrastruktur dan meningkatkan lapangan kerja yang berkualitas, kewirausahaan, mengembangkan industri kreatif serta mengembangkan agro-maritim industri di sentra produksi melalui peran aktif koperasi', 261322057572],
        ['Memperkuat pembangunan sumber daya manusia (SDM), sains, teknologi, pendidikan, kesehatan, prestasi olahraga, kesetaraan gender, serta penguatan peran perempuan, pemuda, dan penyandang disabilitas', 500146749996],
        ['Melanjutkan hilirisasi dan mengembangkan industri berbasis sumber daya alam untuk meningkatkan nilai tambah di dalam negeri', 1533581343],
        ['Membangun dari desa dan dari bawah untuk pemerataan ekonomi dan pemberantasan kemiskinan', 145965163651],
        ['Memperkuat reformasi politik, hukum, dan birokrasi, serta memperkuat pencegahan dan pemberantasan korupsi dan narkoba', 384131421682],
        ['Memperkuat penyelarasan kehidupan yang harmonis dengan lingkungan alam dan budaya, peningkatan toleransi antar umat beragama untuk mencapai masyarakat yang adil dan makmur', 30896588624],
    ];

    private const PROVINSI = [
        ['Peningkatan Kualitas dan Daya Saing Sumber Daya Manusia', 766301207117],
        ['Peningkatan Investasi Sektor Unggulan Perekonomian dan Sumber Daya Alam yang Berkelanjutan', 7652238314],
        ['Pemerataan dan Peningkatan Kualitas Infrastruktur Dasar serta Penunjang Ekonomi', 337725495656],
        ['Pengelolaan Lingkungan Terpadu dan Penanggulangan Bencana', 99121423218],
        ['Peningkatan Kualitas Tata Kelola Pemerintahan dan Pelayanan Publik', 568629485242],
    ];

    private const KABUPATEN = [
        ['Peningkatan kualitas Sumber Daya Manusia yang cerdas, kompeten dan mampu menguasai IT', 548122090076],
        ['Pemenuhan dan pemerataan pelayanan dasar kesehatan', 333407676228],
        ['Peningkatan upaya pengentasan kemiskinan menuju masyarakat yang hidup layak dan berkecukupan', 16222314992],
        ['Peningkatan kapasitas Perusahaan Daerah dalam mendukung pengembangan UMKM, khususnya pengusaha lokal', 3052053227],
        ['Pemenuhan konektivitas, pembangunan sarana dan prasarana permukiman, serta infrastruktur pelayanan publik berbasis penataan ruang yang berkualitas', 339207681101],
        ['Pembangunan yang memperhatikan kualitas lingkungan hidup yang berkelanjutan', 26575124432],
        ['Implementasi reformasi birokrasi secara komprehensif dan berorientasi pelayanan', 508064126628],
    ];

    /** @var array<int, array{0: string, 1: string}> [uraian, batas waktu] */
    private const TAHAPAN = [
        ['Penyampaian Rancangan KUA dan Rancangan PPAS oleh Ketua TAPD kepada Bupati', 'Paling lambat minggu I bulan Juli'],
        ['Penyampaian Rancangan KUA dan Rancangan PPAS oleh Bupati kepada DPRD Kabupaten', 'Paling lambat minggu II bulan Juli'],
        ['Penyampaian Rancangan KUA dan Rancangan PPAS oleh Bupati kepada Gubernur untuk dilakukan penilaian KUA dan PPAS dengan KEM PPKF', 'Paling lambat minggu II bulan Juli'],
        ['Penerimaan dan tindak lanjut hasil penilaian KUA dan PPAS dengan KEM PPKF', 'Minggu II bulan Juli (paling lambat 2 minggu sejak rancangan diterima)'],
        ['Kesepakatan Rancangan KUA antara Bupati dan DPRD Kabupaten', 'Paling lambat minggu II bulan Agustus'],
        ['Kesepakatan Rancangan PPAS antara Bupati dan DPRD Kabupaten', 'Paling lambat minggu II bulan Agustus'],
        ['Penyampaian Rancangan Perda tentang APBD oleh Bupati kepada DPRD Kabupaten', 'Paling lambat minggu II bulan September'],
        ['Persetujuan bersama Bupati dan DPRD Kabupaten tentang Rancangan Perda APBD', 'Paling lambat 1 bulan sebelum dimulainya tahun anggaran'],
        ['Catatan aktivitas persetujuan bersama Rancangan Perda APBD dalam SIPD RI', 'Selesai dan dikunci'],
        ['Penyampaian Rancangan Perda APBD dan Rancangan Perbup Penjabaran APBD untuk dievaluasi', '3 hari sejak tanggal persetujuan Rancangan Perda APBD'],
    ];

    public function run(): void
    {
        TahunAnggaran::firstOrCreate(['tahun' => self::TAHUN], ['keterangan' => 'APBD Tahun Anggaran 2027', 'status' => 'Aktif']);

        $pagu = [];
        foreach ([
            'nasional' => [PrioritasNasional::class, 'PN', self::NASIONAL],
            'provinsi' => [PrioritasProvinsi::class, 'PP', self::PROVINSI],
            'kabupaten' => [PrioritasKabupaten::class, 'PK', self::KABUPATEN],
        ] as $level => [$model, $prefix, $rows]) {
            foreach ($rows as $i => [$nama, $nominal]) {
                $priority = $model::withTrashed()->firstOrCreate(
                    ['kode' => sprintf('%s-%02d', $prefix, $i + 1), 'tahun' => self::TAHUN],
                    ['nama' => $nama, 'status' => 'Aktif'],
                );
                if ($nominal !== null) {
                    $pagu["{$level}:{$priority->id}"] = $nominal;
                }
            }
        }

        ApbdEvaluation::firstOrCreate(['tahun' => self::TAHUN], [
            'total_belanja' => 1825110735708,
            'pagu_prioritas' => $pagu,
            'kesesuaian' => [
                'rkpd_program' => 142, 'rkpd_kegiatan' => 272, 'rkpd_subkegiatan' => 917, 'rkpd_pagu' => 2085463115956,
                'kua_program' => 142, 'kua_kegiatan' => 272, 'kua_subkegiatan' => 916, 'kua_pagu' => 1859290484483,
                'rapbd_program' => 142, 'rapbd_kegiatan' => 272, 'rapbd_subkegiatan' => 917, 'rapbd_pagu' => 1825110735708,
            ],
            'tahapan' => array_map(fn (array $t): array => ['uraian' => $t[0], 'batas' => $t[1], 'nomor' => null, 'tanggal' => null, 'status' => null], self::TAHAPAN),
        ]);
    }
}
