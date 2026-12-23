<?php

namespace Tests\Feature;

use App\Models\BudgetEntry;
use App\Models\User;
use App\Models\VerificationHistory;
use Database\Seeders\DummyRapbdTestingCleanupSeeder;
use Database\Seeders\DummyRapbdTestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The DUMMY_TEST seeder: exactly 5 valid usulan (Rp100.000.000), idempotent, cleanly removable.
 */
class DummyRapbdTestingSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    protected function dummies()
    {
        return BudgetEntry::where('sumber_dana', 'DUMMY_TEST')->where('catatan_operator', 'like', 'DUMMY_TEST-%')->orderBy('catatan_operator');
    }

    public function test_seeds_exactly_five_valid_entries_worth_100_million(): void
    {
        $this->seed(DummyRapbdTestingSeeder::class);

        $rows = $this->dummies()->with('details')->get();
        $this->assertCount(5, $rows);
        $this->assertSame(['Draft', 'Diajukan', 'Dikembalikan', 'Disetujui', 'Diajukan'], $rows->pluck('status')->all());
        $this->assertSame([10_000_000, 15_000_000, 20_000_000, 25_000_000, 30_000_000], $rows->map(fn ($e) => (int) $e->rapbd_subkegiatan)->all());
        $this->assertSame(100_000_000, (int) $rows->sum('rapbd_subkegiatan'));
        $this->assertCount(5, $rows->pluck('opd_id')->unique());
        foreach ($rows as $e) {
            $this->assertSame((int) $e->rapbd_subkegiatan, (int) $e->details->sum('jumlah'), 'Pagu = Σ rincian');
            $this->assertSame('2026', $e->tahun);
            $this->assertSame('DUMMY_TEST', $e->sumber_dana);
        }
        $this->assertNotNull($rows[4]->review_started_at); // DUMMY_TEST-05: sedang diperiksa
        // The Draft belongs to the SKPD's real operator, so it can be edited from the UI (creator-only rule).
        $operator = User::where('username', 'operator')->firstOrFail();
        $this->assertSame($operator->id, (int) $rows[0]->created_by);
        Sanctum::actingAs($operator);
        $this->getJson("/api/v1/budget-entries/{$rows[0]->id}/submission-check")->assertOk();
        $this->assertSame(2, VerificationHistory::whereIn('budget_entry_id', $rows->pluck('id'))->count());
        $this->assertSame(0, User::where('email', 'like', '%@dummy.test')->where('status', 'Aktif')->count());

        // The app's own integrity check finds no hierarchy/rincian problem on any dummy entry.
        Sanctum::actingAs(User::where('username', 'verifikator')->firstOrFail());
        foreach ($rows as $e) {
            $this->assertEmpty($this->getJson("/api/v1/budget-entries/{$e->id}/verification-check")->assertOk()->json('data.blocking'), $e->catatan_operator);
        }

        // Visible through filters, search and recap.
        // SQLite ignores the backslash escape for "_", so the test searches a marker word without it
        // ("DUMMY_TEST Bidang Fiktif"); on MySQL "DUMMY_TEST" itself is searchable.
        $this->getJson('/api/v1/budget-entries?search=Fiktif')->assertOk()->assertJsonPath('total', 5);
        $this->getJson('/api/v1/budget-entries?status=Dikembalikan')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/budget-entries?opd_id='.$rows[3]->opd_id)->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/recap/opd?tahun=2026&status=semua')->assertOk()->assertJsonPath('totals.rapbd_perubahan', 100_000_000);
        $this->getJson('/api/v1/dashboard/summary?tahun=2026')->assertOk()->assertJsonPath('data.nominal.rapbd_subkegiatan', 25_000_000);
    }

    public function test_rerun_adds_nothing_and_cleanup_removes_only_dummy_data(): void
    {
        $other = BudgetEntry::create([
            'tahun' => '2026', 'opd_id' => 1, 'prioritas_nasional_id' => 1, 'prioritas_provinsi_id' => 1, 'prioritas_kabupaten_id' => 1,
            'program_id' => 1, 'kegiatan_id' => 2, 'subkegiatan_id' => 3, 'indikator_program_id' => 15, 'indikator_kegiatan_id' => 21, 'indikator_subkegiatan_id' => 28,
            'kua_ppas_program' => 1, 'kua_ppas_kegiatan' => 1, 'kua_ppas_subkegiatan' => 1, 'rapbd_subkegiatan' => 1,
            'nomor_urut' => 1, 'status' => 'Disetujui', 'created_by' => User::where('username', 'operator')->value('id'), 'catatan_operator' => 'Data resmi',
        ]);

        $this->seed(DummyRapbdTestingSeeder::class);
        $this->seed(DummyRapbdTestingSeeder::class);
        $this->assertSame(5, $this->dummies()->count());
        // Every SKPD has a real operator (SkpdOperatorSeeder), so only the dummy verifier is created.
        $this->assertSame(1, User::where('email', 'like', '%@dummy.test')->count());

        $this->seed(DummyRapbdTestingCleanupSeeder::class);
        $this->assertSame(0, $this->dummies()->withTrashed()->count());
        $this->assertSame(0, User::where('email', 'like', '%@dummy.test')->count());
        $this->assertNotNull($other->fresh(), 'Non-dummy data must stay.');
        $this->assertNotNull(User::where('username', 'operator')->first(), 'Real accounts must stay.');
        $this->assertSame(1, BudgetEntry::count());
    }
}
