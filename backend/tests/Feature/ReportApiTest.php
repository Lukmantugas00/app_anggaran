<?php

namespace Tests\Feature;

use App\Models\BudgetEntry;
use App\Models\Opd;
use App\Models\Program;
use App\Models\Subkegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    protected function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeEntry(array $overrides = []): BudgetEntry
    {
        $operator = $this->user('operator');

        return BudgetEntry::create([
            'tahun' => '2026',
            'opd_id' => $operator->opd_id,
            'prioritas_nasional_id' => 1,
            'prioritas_provinsi_id' => 1,
            'prioritas_kabupaten_id' => 1,
            'program_id' => 1,
            'kegiatan_id' => 1,
            'subkegiatan_id' => 1,
            'indikator_program_id' => 15,
            'indikator_kegiatan_id' => 20,
            'indikator_subkegiatan_id' => 26,
            'kua_ppas_program' => 1000000,
            'kua_ppas_kegiatan' => 500000,
            'kua_ppas_subkegiatan' => 200000,
            'rapbd_program' => 1200000,
            'rapbd_kegiatan' => 600000,
            'rapbd_subkegiatan' => 250000,
            'nomor_urut' => (int) BudgetEntry::max('nomor_urut') + 1,
            'status' => 'Disetujui',
            'created_by' => $operator->id,
            ...$overrides,
        ]);
    }

    public function test_priority_rekap_sums_subkegiatan_pagu_per_entry(): void
    {
        $this->makeEntry();
        $this->makeEntry(['subkegiatan_id' => 2, 'kua_ppas_subkegiatan' => 300000, 'rapbd_subkegiatan' => 300000]);
        $this->makeEntry(['status' => 'Draft', 'kua_ppas_subkegiatan' => 999999]);

        Sanctum::actingAs($this->user('kepala.badan'));

        $response = $this->getJson('/api/v1/reports/rekap?level=nasional&tahun=2026')->assertOk();
        $pn1 = collect($response->json('data'))->firstWhere('id', 1);

        $this->assertSame(2, $pn1['jumlah_entri']);
        $this->assertSame(500000, $pn1['kua_ppas']);
        $this->assertSame(550000, $pn1['rapbd_perubahan']);
        $this->assertSame(50000, $pn1['selisih']);
        $this->assertEquals(10.0, $pn1['pct']);
        $response->assertJsonPath('totals.kua_ppas', 500000);
    }

    public function test_program_rekap_counts_program_pagu_once(): void
    {
        $this->makeEntry();
        $this->makeEntry(['subkegiatan_id' => 2]);

        Sanctum::actingAs($this->user('kepala.badan'));

        $program = collect($this->getJson('/api/v1/reports/rekap?level=program&tahun=2026')->assertOk()->json('data'))
            ->firstWhere('id', 1);

        $this->assertSame(2, $program['jumlah_entri']);
        $this->assertSame(1000000, $program['kua_ppas']);
        $this->assertSame(1200000, $program['rapbd_perubahan']);
        $this->assertSame(Program::where('tahun', '2026')->count(), count($this->getJson('/api/v1/reports/rekap?level=program&tahun=2026')->json('data')));
    }

    public function test_status_scope_controls_which_entries_count(): void
    {
        $this->makeEntry();
        $this->makeEntry(['status' => 'Diajukan']);
        $this->makeEntry(['status' => 'Draft']);

        Sanctum::actingAs($this->user('kepala.badan'));

        $count = fn (string $scope) => collect($this->getJson("/api/v1/reports/rekap?level=perbandingan&tahun=2026&status_scope={$scope}")->json('data'))->count();

        $this->assertSame(1, $count('disetujui'));
        $this->assertSame(2, $count('non_draft'));
        $this->assertSame(3, $count('semua'));
    }

    public function test_operator_rekap_is_limited_to_own_opd(): void
    {
        $otherOpd = Opd::where('id', '!=', $this->user('operator')->opd_id)->firstOrFail();
        $this->makeEntry();
        $this->makeEntry(['opd_id' => $otherOpd->id, 'nomor_urut' => 1]);

        Sanctum::actingAs($this->user('operator'));

        $this->getJson("/api/v1/reports/rekap?level=perbandingan&tahun=2026&opd_id={$otherOpd->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.opd_id', $this->user('operator')->opd_id);
    }

    public function test_validation_report_includes_auto_check_result(): void
    {
        $this->makeEntry();
        $this->makeEntry(['rapbd_subkegiatan' => null, 'status' => 'Diajukan']);

        Sanctum::actingAs($this->user('verifikator'));

        $rows = collect($this->getJson('/api/v1/reports/rekap?level=validasi&tahun=2026&status_scope=semua')->assertOk()->json('data'));

        $this->assertTrue($rows->firstWhere('status', 'Disetujui')['auto_check_passed']);
        $incomplete = $rows->firstWhere('status', 'Diajukan');
        $this->assertFalse($incomplete['auto_check_passed']);
        $this->assertNull($incomplete['selisih']);
    }

    public function test_rekap_validates_level_with_indonesian_message(): void
    {
        Sanctum::actingAs($this->user('admin'));

        $this->getJson('/api/v1/reports/rekap?level=salah&tahun=2026')
            ->assertStatus(422)
            ->assertJsonValidationErrors('level');
    }

    public function test_budget_entries_search_and_filters_run_on_server(): void
    {
        $this->makeEntry(['status' => 'Draft']);
        $this->makeEntry(['subkegiatan_id' => 4, 'status' => 'Diajukan']);

        Sanctum::actingAs($this->user('kepala.badan'));

        $subNama = Subkegiatan::findOrFail(4)->nama;

        $this->getJson('/api/v1/budget-entries?search='.urlencode($subNama))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.subkegiatan_id', 4);

        $this->getJson('/api/v1/budget-entries?exclude_status=Draft')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/budget-entries?prioritas_nasional_id=2')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/v1/budget-entries?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('current_page', 2)
            ->assertJsonCount(1, 'data');
    }
}
