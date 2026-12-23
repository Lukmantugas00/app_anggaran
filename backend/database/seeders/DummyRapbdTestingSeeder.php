<?php

namespace Database\Seeders;

use App\Models\BudgetEntry;
use App\Models\Indikator;
use App\Models\Kegiatan;
use App\Models\Opd;
use App\Models\PrioritasKabupaten;
use App\Models\PrioritasNasional;
use App\Models\PrioritasProvinsi;
use App\Models\Program;
use App\Models\Subkegiatan;
use App\Models\User;
use App\Models\VerificationHistory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Exactly 5 fictitious usulan for testing, every one marked "DUMMY_TEST".
 *
 * - Never runs in production and is NOT called from DatabaseSeeder.
 * - Only inserts: existing data is never changed or deleted.
 * - Idempotent: an usulan whose code (DUMMY_TEST-0N) already exists is skipped.
 * - Remove everything again with DummyRapbdTestingCleanupSeeder.
 *
 * Run: php artisan db:seed --class=DummyRapbdTestingSeeder
 */
class DummyRapbdTestingSeeder extends Seeder
{
    public const MARKER = 'DUMMY_TEST';

    public const TAHUN = '2026';

    /**
     * [code, OPD singkatan, subkegiatan kode, PN/PP/PK kode, status, KUA subkegiatan, rincian [uraian, volume, satuan, harga]].
     * Rincian totals: 10, 15, 20, 25, 30 juta = Rp100.000.000.
     *
     * @var array<int, array<string, mixed>>
     */
    public const DATA = [
        ['kode' => 'DUMMY_TEST-01', 'opd' => 'DISDIK', 'sub' => '1.01.02.2.01.0006', 'pn' => 'PN-01', 'pp' => 'PP-01', 'pk' => 'PK-01', 'status' => 'Draft', 'kua' => 9_500_000,
            'rincian' => [['Paket ATK uji coba', 4, 'Paket', 1_500_000], ['Honor narasumber fiktif', 2, 'OK', 2_000_000]]],
        ['kode' => 'DUMMY_TEST-02', 'opd' => 'DINKES', 'sub' => '1.02.02.2.01.0009', 'pn' => 'PN-01', 'pp' => 'PP-01', 'pk' => 'PK-02', 'status' => 'Diajukan', 'kua' => 15_000_000,
            'rincian' => [['Bahan kegiatan uji', 3, 'Paket', 3_000_000], ['Sewa tempat fiktif', 1, 'Kali', 6_000_000]]],
        ['kode' => 'DUMMY_TEST-03', 'opd' => 'DPUPR', 'sub' => '1.03.10.2.01.0003', 'pn' => 'PN-02', 'pp' => 'PP-02', 'pk' => 'PK-03', 'status' => 'Dikembalikan', 'kua' => 18_000_000,
            'rincian' => [['Material uji coba', 2, 'Paket', 7_500_000], ['Pengawasan fiktif', 1, 'Paket', 5_000_000]]],
        ['kode' => 'DUMMY_TEST-04', 'opd' => 'DISKOMINFO', 'sub' => '2.16.03.2.02.0005', 'pn' => 'PN-03', 'pp' => 'PP-03', 'pk' => 'PK-04', 'status' => 'Disetujui', 'kua' => 25_000_000,
            'rincian' => [['Lisensi perangkat lunak uji', 5, 'Unit', 4_000_000], ['Pelatihan fiktif', 1, 'Paket', 5_000_000]]],
        ['kode' => 'DUMMY_TEST-05', 'opd' => 'DKP', 'sub' => '2.09.02.2.01.0002', 'pn' => 'PN-04', 'pp' => 'PP-04', 'pk' => 'PK-05', 'status' => 'Diperiksa', 'kua' => 32_000_000,
            'rincian' => [['Bibit tanaman uji', 6, 'Paket', 4_000_000], ['Distribusi fiktif', 2, 'Kali', 3_000_000]]],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DummyRapbdTestingSeeder tidak boleh dijalankan di production.');
        }

        DB::transaction(function () {
            $verifier = $this->dummyUser('dummy_test_verifikator', 'DUMMY_TEST Verifikator Fiktif', 'VERIFIKATOR', null);
            $created = 0;

            foreach (self::DATA as $row) {
                if (BudgetEntry::withTrashed()->where('catatan_operator', 'like', $row['kode'].' %')->exists()) {
                    $this->command?->line("Lewati {$row['kode']}: sudah ada.");

                    continue;
                }
                $this->createEntry($row, $verifier);
                $created++;
            }

            $this->command?->info("DUMMY_TEST: {$created} usulan ditambahkan.");
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function createEntry(array $row, User $verifier): void
    {
        $opd = Opd::where('singkatan', $row['opd'])->firstOrFail();
        $sub = Subkegiatan::where('kode', $row['sub'])->where('tahun', self::TAHUN)->firstOrFail();
        $kegiatan = Kegiatan::findOrFail($sub->kegiatan_id);
        $program = Program::findOrFail($kegiatan->program_id);
        if ((int) $program->opd_id !== (int) $opd->id) {
            throw new RuntimeException("{$row['kode']}: Program {$program->kode} bukan milik OPD {$opd->singkatan}.");
        }
        $pn = PrioritasNasional::where('kode', $row['pn'])->firstOrFail();
        $pp = PrioritasProvinsi::where('kode', $row['pp'])->where('prioritas_nasional_id', $pn->id)->firstOrFail();
        $pk = PrioritasKabupaten::where('kode', $row['pk'])->where('prioritas_provinsi_id', $pp->id)->firstOrFail();
        $indikator = fn (string $tingkat, int $ref) => Indikator::where('tingkat', $tingkat)->where('referensi_id', $ref)->value('id')
            ?? throw new RuntimeException("{$row['kode']}: indikator {$tingkat} #{$ref} tidak ada.");

        // Duplicate rule Tahun + OPD + Subkegiatan (also enforced by the app).
        if (BudgetEntry::where('tahun', self::TAHUN)->where('opd_id', $opd->id)->where('subkegiatan_id', $sub->id)->exists()) {
            throw new RuntimeException("{$row['kode']}: Subkegiatan {$sub->kode} sudah dipakai usulan lain di OPD {$opd->singkatan}.");
        }

        // Program/Kegiatan pagu must match any existing usulan of the same Program/Kegiatan.
        $tier = fn (string $column, int $id, string $kua, string $rapbd, int $default) => BudgetEntry::where($column, $id)->where('tahun', self::TAHUN)
            ->first([$kua, $rapbd])?->only([$kua, $rapbd]) ?? [$kua => $default, $rapbd => $default];

        // Only the creator may edit a Draft (business rule FASE 4), so the usulan is owned by the
        // OPD's real active operator when there is one; otherwise by an inactive dummy operator.
        $operator = $this->realOperator($opd->id)
            ?? $this->dummyUser('dummy_test_op_'.strtolower($opd->singkatan), "DUMMY_TEST Operator {$opd->singkatan}", 'OPERATOR', $opd->id);
        $total = collect($row['rincian'])->sum(fn ($r) => $r[1] * $r[3]);
        $status = $row['status'] === 'Diperiksa' ? 'Diajukan' : $row['status'];
        $submitted = $status !== 'Draft' ? now()->subDays(2) : null;
        $decided = in_array($status, ['Dikembalikan', 'Disetujui'], true);

        $entry = BudgetEntry::create([
            'nomor_urut' => (int) BudgetEntry::withTrashed()->where('tahun', self::TAHUN)->where('opd_id', $opd->id)->max('nomor_urut') + 1,
            'tahun' => self::TAHUN,
            'opd_id' => $opd->id,
            'prioritas_nasional_id' => $pn->id,
            'prioritas_provinsi_id' => $pp->id,
            'prioritas_kabupaten_id' => $pk->id,
            'program_id' => $program->id,
            'indikator_program_id' => $indikator('Program', $program->id),
            'kegiatan_id' => $kegiatan->id,
            'indikator_kegiatan_id' => $indikator('Kegiatan', $kegiatan->id),
            'subkegiatan_id' => $sub->id,
            'indikator_subkegiatan_id' => $indikator('Subkegiatan', $sub->id),
            ...$tier('program_id', $program->id, 'kua_ppas_program', 'rapbd_program', 100_000_000),
            ...$tier('kegiatan_id', $kegiatan->id, 'kua_ppas_kegiatan', 'rapbd_kegiatan', 60_000_000),
            'kua_ppas_subkegiatan' => $row['kua'],
            'rapbd_subkegiatan' => $total,
            'catatan_operator' => "{$row['kode']} Data uji fiktif, jangan dipakai untuk laporan resmi.",
            'catatan_verifikator' => match ($status) {
                'Dikembalikan' => 'DUMMY_TEST: mohon lengkapi rincian (catatan uji).',
                'Disetujui' => 'DUMMY_TEST: disetujui untuk pengujian.',
                default => null,
            },
            'sumber_dana' => self::MARKER,
            'pelaksana_opd' => self::MARKER.' Bidang Fiktif',
            'status' => $status,
            'submitted_at' => $submitted,
            'review_started_by' => $row['status'] === 'Diperiksa' ? $verifier->id : null,
            'review_started_at' => $row['status'] === 'Diperiksa' ? now()->subDay() : null,
            'created_by' => $operator->id,
            'verified_by' => $decided ? $verifier->id : null,
            'verified_at' => $decided ? now()->subDay() : null,
        ]);

        foreach ($row['rincian'] as $i => [$uraian, $volume, $satuan, $harga]) {
            $entry->details()->create([
                'urutan' => $i + 1,
                'uraian' => self::MARKER.' '.$uraian,
                'volume' => $volume,
                'satuan' => $satuan,
                'harga_satuan' => $harga,
                'jumlah' => $volume * $harga,
                'keterangan' => self::MARKER,
            ]);
        }

        if ($decided) {
            VerificationHistory::create(['budget_entry_id' => $entry->id, 'verifier_id' => $verifier->id, 'decision' => $status, 'notes' => $entry->catatan_verifikator]);
        }

        $this->command?->line("Tambah {$row['kode']}: {$opd->singkatan} · {$sub->kode} · {$row['status']} · Rp ".number_format($total, 0, ',', '.'));
    }

    /**
     * The OPD's first active, non-dummy operator (so the test data can be edited from the UI).
     */
    protected function realOperator(int $opdId): ?User
    {
        return User::where('role_id', 'OPERATOR')->where('opd_id', $opdId)->where('status', 'Aktif')
            ->where('email', 'not like', '%@dummy.test')->orderBy('id')->first();
    }

    /**
     * Fictitious account used as creator/verifier. Inactive with a random password: it can never log in.
     */
    protected function dummyUser(string $username, string $name, string $role, ?int $opdId): User
    {
        return User::firstOrCreate(['username' => $username], [
            'name' => $name,
            'email' => $username.'@dummy.test',
            'nip' => null,
            'password' => Hash::make(Str::random(40)),
            'role_id' => $role,
            'opd_id' => $opdId,
            'status' => 'Nonaktif',
        ]);
    }
}
