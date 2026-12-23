<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\RecapQuery;
use App\Http\Controllers\Api\RecapReport;
use App\Models\ActivityLog;
use App\Models\BudgetEntry;
use App\Models\BudgetEntryDetail;
use App\Models\Opd;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * FASE 6: dashboard, recapitulation and reports, checked against a hand-computed dataset.
 *
 * Dataset (tahun 2026):
 *  E1 OPD1 P1 K1 S1 PN1 PP1 PK1  sub 200.000 -> 250.000  Disetujui (rincian 150.000 + 100.000)
 *  E2 OPD1 P1 K1 S2 PN1 PP1 PK2  sub 300.000 -> 270.000  Disetujui (rincian 270.000)
 *  E3 OPD1 P1 K2 S3 PN2 PP2 PK3  sub 100.000 -> 100.000  Diajukan
 *  E4 OPD2 P2 K3 S4 PN1 PP1 PK1  sub       0 ->  50.000  Disetujui (KUA 0)
 *  E5 OPD2 P2 K3 S5 PN2 PP2 PK3  sub 700.000 -> (kosong) Draft
 *  E6 OPD1 tahun 2025                                     Disetujui (must never appear)
 *  Program pagu: P1 1.000.000 -> 1.200.000 (sama di E1-E3), P2 2.000.000 -> 2.500.000.
 */
class RecapReportingTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, BudgetEntry> */
    protected array $e = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->dataset();
    }

    protected function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $o
     */
    protected function entry(array $o): BudgetEntry
    {
        static $no = 0;

        return BudgetEntry::create([
            'tahun' => '2026', 'opd_id' => 1,
            'prioritas_nasional_id' => 1, 'prioritas_provinsi_id' => 1, 'prioritas_kabupaten_id' => 1,
            'program_id' => 1, 'kegiatan_id' => 1, 'subkegiatan_id' => 1,
            'indikator_program_id' => 15, 'indikator_kegiatan_id' => 20, 'indikator_subkegiatan_id' => 26,
            'kua_ppas_program' => 1000000, 'rapbd_program' => 1200000,
            'kua_ppas_kegiatan' => 500000, 'rapbd_kegiatan' => 600000,
            'kua_ppas_subkegiatan' => 200000, 'rapbd_subkegiatan' => 250000,
            'nomor_urut' => ++$no, 'status' => 'Disetujui', 'created_by' => $this->user('operator')->id,
            ...$o,
        ]);
    }

    protected function dataset(): void
    {
        $this->e['E1'] = $this->entry([]);
        $this->e['E2'] = $this->entry(['subkegiatan_id' => 2, 'indikator_subkegiatan_id' => 27, 'prioritas_kabupaten_id' => 2, 'kua_ppas_subkegiatan' => 300000, 'rapbd_subkegiatan' => 270000]);
        $this->e['E3'] = $this->entry(['kegiatan_id' => 2, 'subkegiatan_id' => 3, 'indikator_kegiatan_id' => 21, 'indikator_subkegiatan_id' => 28, 'prioritas_nasional_id' => 2, 'prioritas_provinsi_id' => 2, 'prioritas_kabupaten_id' => 3, 'kua_ppas_kegiatan' => 400000, 'rapbd_kegiatan' => 400000, 'kua_ppas_subkegiatan' => 100000, 'rapbd_subkegiatan' => 100000, 'status' => 'Diajukan']);
        $p2 = ['opd_id' => 2, 'program_id' => 2, 'kegiatan_id' => 3, 'indikator_program_id' => 16, 'indikator_kegiatan_id' => 22, 'kua_ppas_program' => 2000000, 'rapbd_program' => 2500000, 'kua_ppas_kegiatan' => 900000, 'rapbd_kegiatan' => 1000000];
        $this->e['E4'] = $this->entry([...$p2, 'subkegiatan_id' => 4, 'indikator_subkegiatan_id' => 29, 'kua_ppas_subkegiatan' => 0, 'rapbd_subkegiatan' => 50000]);
        $this->e['E5'] = $this->entry([...$p2, 'subkegiatan_id' => 5, 'indikator_subkegiatan_id' => 30, 'prioritas_nasional_id' => 2, 'prioritas_provinsi_id' => 2, 'prioritas_kabupaten_id' => 3, 'kua_ppas_subkegiatan' => 700000, 'rapbd_subkegiatan' => null, 'status' => 'Draft']);
        $this->e['E6'] = $this->entry(['tahun' => '2025', 'kua_ppas_subkegiatan' => 999999, 'rapbd_subkegiatan' => 999999]);

        foreach ([['E1', 'Rehab ruang', 2, 75000, 1], ['E1', 'Meja', 1, 100000, 2], ['E2', 'Paket', 1, 270000, 1]] as [$key, $uraian, $vol, $harga, $urutan]) {
            BudgetEntryDetail::create(['budget_entry_id' => $this->e[$key]->id, 'urutan' => $urutan, 'uraian' => $uraian, 'volume' => $vol, 'satuan' => 'Unit', 'harga_satuan' => $harga, 'jumlah' => $vol * $harga]);
        }
    }

    // ------------------------------------------------------------------ dashboard

    public function test_dashboard_separates_statuses_and_counts_masters(): void
    {
        Sanctum::actingAs($this->user('kepala.badan'));

        $data = $this->getJson('/api/v1/dashboard/summary?tahun=2026')->assertOk()->json('data');

        $this->assertSame('Disetujui', $data['status_scope']);
        $this->assertSame(500000, $data['nominal']['kua_ppas_subkegiatan']);
        $this->assertSame(570000, $data['nominal']['rapbd_subkegiatan']);
        $this->assertSame(70000, $data['nominal']['selisih']);
        $this->assertEquals(14.0, $data['nominal']['pct']);
        // Program pagu counted once per Program: 1.200.000 + 2.500.000, not per entry.
        $this->assertSame(3700000, $data['nominal']['rapbd_program']);
        $this->assertSame(['jumlah' => 1, 'kua_ppas_subkegiatan' => 700000, 'rapbd_subkegiatan' => 0], $data['nominal_per_status']['Draft']);
        $this->assertSame(['jumlah' => 3, 'kua_ppas_subkegiatan' => 500000, 'rapbd_subkegiatan' => 570000], $data['nominal_per_status']['Disetujui']);
        $this->assertSame(Program::where('tahun', '2026')->where('status', 'Aktif')->count(), $data['total_program']);
        $this->assertSame([520000, 50000], array_column($data['per_opd'], 'rapbd_subkegiatan'));
        $this->assertSame(570000, collect($data['per_prioritas_nasional'])->firstWhere('prioritas_nasional_id', 1)['rapbd_subkegiatan']);

        $this->getJson('/api/v1/dashboard/summary?tahun=2026&status=semua')
            ->assertOk()
            ->assertJsonPath('data.nominal.rapbd_subkegiatan', 670000)
            ->assertJsonPath('data.nominal.kua_ppas_subkegiatan', 1300000);
    }

    // ------------------------------------------------------------------ SKPD recap

    public function test_opd_recap_totals_counts_and_status(): void
    {
        Sanctum::actingAs($this->user('kepala.badan'));

        $res = $this->getJson('/api/v1/recap/opd?tahun=2026&per_page=50')->assertOk();
        $rows = collect($res->json('data'))->keyBy('id');

        $this->assertSame(Opd::where('status', 'Aktif')->count(), $res->json('total'));
        $this->assertEquals(['jumlah_program' => 1, 'jumlah_kegiatan' => 1, 'jumlah_subkegiatan' => 2, 'jumlah_usulan' => 2, 'kua_ppas' => 500000, 'rapbd_perubahan' => 520000],
            collect($rows[1])->only(['jumlah_program', 'jumlah_kegiatan', 'jumlah_subkegiatan', 'jumlah_usulan', 'kua_ppas', 'rapbd_perubahan'])->all());
        $this->assertSame('1 Diajukan, 2 Disetujui', $rows[1]['status_pengajuan']);
        $this->assertNull($rows[2]['pct']); // KUA-PPAS 0
        $this->assertStringContainsString('KUA-PPAS 0', $rows[2]['keterangan']);
        $this->assertSame('Belum ada usulan', $rows[3]['status_pengajuan']);
        $res->assertJsonPath('totals.rapbd_perubahan', 570000)
            ->assertJsonPath('totals.kua_ppas', 500000)
            ->assertJsonPath('status_summary.Diajukan.rapbd_perubahan', 100000)
            ->assertJsonPath('status_summary.Draft.rapbd_belum_diisi', 1);
    }

    public function test_opd_recap_search_sort_and_pagination(): void
    {
        Sanctum::actingAs($this->user('admin'));

        $this->getJson('/api/v1/recap/opd?tahun=2026&sort=rapbd_perubahan&direction=desc&per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', 1)
            ->assertJsonPath('data.1.id', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('last_page', (int) ceil(Opd::where('status', 'Aktif')->count() / 2));

        $this->getJson('/api/v1/recap/opd?tahun=2026&per_page=2&page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('current_page', 2);

        $this->getJson('/api/v1/recap/opd?tahun=2026&search=DINKES')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.rapbd_perubahan', 50000)
            // The footer total follows the search (DINKES only), not the whole scope.
            ->assertJsonPath('totals.rapbd_perubahan', 50000)
            ->assertJsonPath('totals.jumlah_usulan', 1);
    }

    public function test_combined_filters_narrow_every_number(): void
    {
        Sanctum::actingAs($this->user('kepala.badan'));

        // Only E2 matches SKPD 1 + PK 2 + Disetujui.
        $res = $this->getJson('/api/v1/recap/opd?tahun=2026&opd_id=1&prioritas_kabupaten_id=2&program_id=1&kegiatan_id=1')->assertOk();
        $res->assertJsonPath('total', 1)
            ->assertJsonPath('totals.jumlah_usulan', 1)
            ->assertJsonPath('totals.kua_ppas', 300000)
            ->assertJsonPath('totals.rapbd_perubahan', 270000)
            ->assertJsonPath('totals.selisih', -30000)
            ->assertJsonPath('totals.pct', -10);

        $this->getJson('/api/v1/recap/opd?tahun=2026&status=Diajukan&subkegiatan_id=3')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('totals.rapbd_perubahan', 100000);

        $this->getJson('/api/v1/recap/opd?tahun=2026&status=salah')->assertStatus(422)->assertJsonValidationErrors('status');
    }

    // ------------------------------------------------------------------ prioritas

    public function test_prioritas_recap_has_no_double_counting_and_distribution(): void
    {
        Sanctum::actingAs($this->user('kepala.badan'));

        $rows = collect($this->getJson('/api/v1/reports/preview?type=prioritas&tingkat=nasional&tahun=2026&status=semua')->assertOk()->json('data'))->keyBy('id');

        // Every entry has exactly one PN: the PN totals add up to the scope total (670.000).
        $this->assertSame(570000, $rows[1]['rapbd_perubahan']);
        $this->assertSame(100000, $rows[2]['rapbd_perubahan']);
        $this->assertSame(670000, $rows->sum('rapbd_perubahan'));
        $this->assertSame(2, $rows[1]['jumlah_opd']);
        $this->assertSame(3, $rows[1]['jumlah_subkegiatan']);
        $this->assertEquals(85.07, $rows[1]['distribusi_pct']);
        $this->assertEquals(14.93, $rows[2]['distribusi_pct']);

        $kab = collect($this->getJson('/api/v1/reports/preview?type=prioritas&tingkat=kabupaten&tahun=2026')->json('data'))->keyBy('id');
        $this->assertSame(300000, $kab[1]['rapbd_perubahan']); // E1 + E4
        $this->assertSame(270000, $kab[2]['rapbd_perubahan']); // E2
    }

    // ------------------------------------------------------------------ hierarchy

    public function test_hierarchy_keeps_parent_pagu_separate_from_children(): void
    {
        Sanctum::actingAs($this->user('kepala.badan'));

        $tree = $this->getJson('/api/v1/recap/hierarki?tahun=2026&opd_id=1')->assertOk()->json('data');

        $this->assertCount(1, $tree);
        $program = $tree[0];
        $this->assertSame(1000000, $program['kua_ppas']);
        $this->assertSame(1200000, $program['rapbd_perubahan']); // once, not 2 x 1.200.000
        $this->assertSame(2, $program['jumlah_usulan']);
        $this->assertCount(1, $program['children']);
        $kegiatan = $program['children'][0];
        $this->assertSame(600000, $kegiatan['rapbd_perubahan']);
        $this->assertSame([250000, 270000], array_column($kegiatan['children'], 'rapbd_perubahan'));
        $this->assertSame(2, $kegiatan['children'][0]['usulan'][0]['jumlah_rincian']);
        $this->assertNotEmpty($kegiatan['children'][0]['indikator']);
    }

    public function test_tier_recap_counts_program_once_and_flags_inconsistent_pagu(): void
    {
        Sanctum::actingAs($this->user('kepala.badan'));

        $rows = collect($this->getJson('/api/v1/reports/preview?type=program&tahun=2026&status=semua')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(1200000, $rows[1]['rapbd_perubahan']);
        $this->assertSame(3, $rows[1]['jumlah_usulan']);
        $this->assertTrue($rows[1]['konsisten']);
        // E5 (Draft) has no rapbd_subkegiatan, but program pagu is complete: P2 stays consistent.
        $this->assertSame(2500000, $rows[2]['rapbd_perubahan']);

        $this->e['E3']->update(['rapbd_program' => 1300000]);
        $row = collect($this->getJson('/api/v1/reports/preview?type=program&tahun=2026&status=semua')->json('data'))->firstWhere('id', 1);
        $this->assertFalse($row['konsisten']);
        $this->assertSame(1300000, $row['rapbd_perubahan']);
        $this->assertNotSame('', $row['catatan']);
    }

    // ------------------------------------------------------------------ comparison

    public function test_comparison_formula_and_division_by_zero(): void
    {
        Sanctum::actingAs($this->user('verifikator'));

        $rows = collect($this->getJson('/api/v1/reports/preview?type=perbandingan&tingkat=usulan&tahun=2026&status=semua')->assertOk()->json('data'))->keyBy('nomor_urut');

        $this->assertSame(50000, $rows[$this->e['E1']->nomor_urut]['selisih']);
        $this->assertEquals(25.0, $rows[$this->e['E1']->nomor_urut]['pct']);
        $this->assertEquals(-10.0, $rows[$this->e['E2']->nomor_urut]['pct']);
        $this->assertSame('Tetap', $rows[$this->e['E3']->nomor_urut]['keterangan']);
        $this->assertNull($rows[$this->e['E4']->nomor_urut]['pct']);
        $this->assertSame(50000, $rows[$this->e['E4']->nomor_urut]['selisih']);
        $this->assertNull($rows[$this->e['E5']->nomor_urut]['selisih']);
        $this->assertSame('RAPBD Perubahan belum diisi', $rows[$this->e['E5']->nomor_urut]['keterangan']);
        $this->assertCount(5, $rows); // 2025 entry excluded
    }

    // ------------------------------------------------------------------ access

    public function test_operator_only_sees_own_opd_everywhere(): void
    {
        Sanctum::actingAs($this->user('operator')); // SKPD 1

        $this->getJson('/api/v1/recap/opd?tahun=2026&opd_id=2')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', 1)
            ->assertJsonPath('totals.rapbd_perubahan', 520000);

        $this->getJson('/api/v1/dashboard/summary?tahun=2026')->assertOk()->assertJsonPath('data.nominal.rapbd_subkegiatan', 520000);
        $this->getJson('/api/v1/reports/preview?type=perbandingan&tingkat=usulan&tahun=2026&status=semua')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/api/v1/recap/hierarki?tahun=2026&opd_id=2')->assertOk()->assertJsonPath('data.0.id', 1);
    }

    public function test_reports_require_authentication_and_known_type(): void
    {
        $this->getJson('/api/v1/recap/opd?tahun=2026')->assertStatus(401);

        Sanctum::actingAs($this->user('kepala.badan'));
        $this->getJson('/api/v1/reports/preview?type=rahasia&tahun=2026')->assertStatus(422)->assertJsonValidationErrors('type');
        $this->getJson('/api/v1/reports/preview?type=opd_detail&tahun=2026')->assertStatus(422)->assertJsonValidationErrors('opd_id');
    }

    // ------------------------------------------------------------------ reports & export

    public function test_rincian_and_status_reports(): void
    {
        Sanctum::actingAs($this->user('admin'));

        $res = $this->getJson('/api/v1/reports/preview?type=rincian&tahun=2026')->assertOk();
        $res->assertJsonPath('total', 3)->assertJsonPath('meta.totals.jumlah', 520000);

        // Status report defaults to every status.
        $status = $this->getJson('/api/v1/reports/preview?type=status&tahun=2026')->assertOk();
        $status->assertJsonPath('total', 5)->assertJsonPath('meta.filters.Status', 'Semua status (Draft, Diajukan, Dikembalikan, Disetujui)');

        $this->getJson('/api/v1/reports/preview?type=opd_semua&tahun=2026&per_page=2&page=3')
            ->assertOk()->assertJsonPath('current_page', 3)->assertJsonCount(2, 'data');
    }

    public function test_excel_export_matches_preview(): void
    {
        Sanctum::actingAs($this->user('kepala.badan'));

        $preview = $this->getJson('/api/v1/reports/preview?type=opd_semua&tahun=2026')->assertOk()->json();
        $response = $this->get('/api/v1/reports/export?type=opd_semua&tahun=2026&format=xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));

        $path = tempnam(sys_get_temp_dir(), 'rx').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();

        // Locate header & total rows.
        $headerRow = null;
        $totalRow = null;
        foreach ($sheet->getRowIterator() as $row) {
            $a = (string) $sheet->getCell('A'.$row->getRowIndex())->getValue();
            if ($a === 'No' && $headerRow === null) {
                $headerRow = $row->getRowIndex();
            }
            if ($a === 'TOTAL') {
                $totalRow = $row->getRowIndex();
                break;
            }
        }
        $this->assertNotNull($headerRow);
        $this->assertNotNull($totalRow);
        $this->assertSame($preview['total'], $totalRow - $headerRow - 1);
        $this->assertSame('Total Anggaran (RAPBD Subkegiatan)', $sheet->getCell('I'.$headerRow)->getValue());
        $this->assertSame($preview['meta']['totals']['rapbd_perubahan'], (int) $sheet->getCell('I'.$totalRow)->getValue());
        $this->assertSame(570000, (int) $sheet->getCell('I'.$totalRow)->getValue());
        $this->assertSame('A'.($headerRow + 1), $sheet->getFreezePane());
        $this->assertNotSame('', $sheet->getAutoFilter()->getRange());
        $this->assertStringContainsString('Rp', $sheet->getStyle('I'.$totalRow)->getNumberFormat()->getFormatCode());
        @unlink($path);

        $this->assertTrue(ActivityLog::where('action', 'Ekspor Laporan XLSX')->exists());
    }

    public function test_pdf_export_is_a_pdf_with_matching_totals(): void
    {
        Sanctum::actingAs($this->user('kepala.badan'));

        $response = $this->get('/api/v1/reports/export?type=perbandingan&tingkat=opd&tahun=2026&format=pdf')->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));

        // Same builder as the preview: the HTML rendered into the PDF carries the preview total.
        $preview = $this->getJson('/api/v1/reports/preview?type=perbandingan&tingkat=opd&tahun=2026')->json('meta.totals');
        $this->assertSame(570000, $preview['rapbd_perubahan']);
        $html = view('reports.pdf', [
            'report' => RecapReport::build('perbandingan', new RecapQuery($this->user('kepala.badan'), ['tahun' => '2026', 'status' => 'Disetujui', 'opd_id' => null, 'prioritas_nasional_id' => null, 'prioritas_provinsi_id' => null, 'prioritas_kabupaten_id' => null, 'program_id' => null, 'kegiatan_id' => null, 'subkegiatan_id' => null]), ['tingkat' => 'opd']),
            'rows' => [], 'identity' => ['instansi' => 'X', 'aplikasi' => 'Y', 'subjudul' => ''], 'userName' => 'U', 'generatedAt' => now(), 'orientation' => 'landscape',
        ])->render();
        $this->assertStringContainsString('Rp 570.000', $html);
        $this->assertStringContainsString('display: table-header-group', $html);
        $this->assertTrue(ActivityLog::where('action', 'Ekspor Laporan PDF')->exists());
    }

    public function test_export_validates_format_and_renders_hierarchy_pdf(): void
    {
        Sanctum::actingAs($this->user('kepala.badan'));

        $this->getJson('/api/v1/reports/export?type=status&tahun=2026&format=doc')->assertStatus(422)->assertJsonValidationErrors('format');

        $pdf = $this->get('/api/v1/reports/export?type=opd_detail&opd_id=1&tahun=2026&format=pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $detail = $this->getJson('/api/v1/reports/preview?type=opd_detail&opd_id=1&tahun=2026')->assertOk();
        // Only Subkegiatan rows are summed (250.000 + 270.000), never Program/Kegiatan rows.
        $detail->assertJsonPath('meta.totals.rapbd_perubahan', 520000)
            ->assertJsonPath('meta.totals_label', 'TOTAL PAGU SUBKEGIATAN')
            ->assertJsonPath('data.0.tingkat', 'Program');
    }
}
