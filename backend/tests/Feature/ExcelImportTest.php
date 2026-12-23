<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BudgetImportWorkbook;
use App\Models\ActivityLog;
use App\Models\BudgetEntry;
use App\Models\BudgetEntryDetail;
use App\Models\ImportHistory;
use App\Models\ImportRow;
use App\Models\Subkegiatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use ZipArchive;

/**
 * FASE 5 — Import Excel (template, validasi berkas & baris, pratinjau, konfirmasi, riwayat).
 */
class ExcelImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        Sanctum::actingAs($this->operator());
    }

    protected function operator(): User
    {
        return User::where('username', 'operator')->firstOrFail();
    }

    /** One complete usulan row for Dinas Pendidikan using seeded master codes. */
    protected function usulanRow(string $no, array $overrides = []): array
    {
        return [
            'No_Usulan' => $no, 'Tahun' => '2026', 'Kode_SKPD' => 'DISDIK',
            'Kode_PN' => 'PN-01', 'Kode_PP' => 'PP-01', 'Kode_PK' => 'PK-01',
            'Kode_Program' => '1.01.02', 'Kode_Indikator_Program' => null,
            'Kode_Kegiatan' => '1.01.02.2.01', 'Kode_Indikator_Kegiatan' => null,
            'Kode_Subkegiatan' => '1.01.02.2.01.0006', 'Kode_Indikator_Subkegiatan' => null,
            'KUA_Program' => 2000000000, 'KUA_Kegiatan' => 800000000, 'KUA_Subkegiatan' => 300000000,
            'Perubahan_Program' => 2100000000, 'Perubahan_Kegiatan' => 850000000,
            'Sumber_Dana' => 'DAK Fisik', 'Pelaksana_SKPD' => 'Bidang SD', 'Catatan' => 'Import uji',
            'Uraian' => 'Rehabilitasi ruang kelas', 'Volume' => 4, 'Satuan' => 'Ruang', 'Harga_Satuan' => 75000000,
            'Jumlah' => null, 'Keterangan' => null,
            ...$overrides,
        ];
    }

    /** A follow-up rincian row of the same usulan (usulan columns left blank). */
    protected function rincianRow(string $no, array $overrides = []): array
    {
        $row = array_fill_keys(array_keys(BudgetImportWorkbook::COLUMNS), null);

        return [...$row, 'No_Usulan' => $no, 'Uraian' => 'Pengawasan teknis', 'Volume' => 2.5, 'Satuan' => 'Paket', 'Harga_Satuan' => 1000001, ...$overrides];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>|null  $headers
     */
    protected function xlsx(array $rows, ?array $headers = null, string $sheet = BudgetImportWorkbook::SHEET): UploadedFile
    {
        $headers ??= array_keys(BudgetImportWorkbook::COLUMNS);
        $book = new Spreadsheet;
        $ws = $book->getActiveSheet()->setTitle($sheet);
        $ws->fromArray([$headers], null, 'A1');
        foreach (array_values($rows) as $i => $row) {
            $ws->fromArray([array_map(fn ($h) => $row[$h] ?? null, $headers)], null, 'A'.($i + 2), true);
        }
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'usulan_disdikbud.xlsx', null, null, true);
    }

    protected function preview(UploadedFile $file)
    {
        return $this->post('/api/v1/imports/preview', ['file' => $file], ['Accept' => 'application/json']);
    }

    protected function validFile(): UploadedFile
    {
        return $this->xlsx([
            $this->usulanRow('1'),
            $this->rincianRow('1'),
            $this->usulanRow('2', ['Kode_Subkegiatan' => '1.01.02.2.01.0014', 'KUA_Subkegiatan' => 50000000, 'Uraian' => 'Alat peraga', 'Volume' => 10, 'Satuan' => 'Paket', 'Harga_Satuan' => 5000000]),
        ]);
    }

    protected function errorsOf($response, string $column): array
    {
        return collect($response->json('data.rows'))
            ->flatMap(fn ($r) => collect($r['errors'])->where('column', $column)->pluck('message'))
            ->values()->all();
    }

    // ---------------------------------------------------------- template

    public function test_template_is_built_from_live_master_data(): void
    {
        $response = $this->get('/api/v1/imports/template?tahun=2026');
        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));

        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $book = IOFactory::load($path);

        $this->assertSame(['Petunjuk', 'Data_Anggaran', 'Referensi_Master'], $book->getSheetNames());
        $data = $book->getSheetByName('Data_Anggaran');
        $this->assertSame(array_keys(BudgetImportWorkbook::COLUMNS), $data->rangeToArray('A1:Z1')[0]);
        $this->assertSame('1.01.02.2.01.0006', $data->getCell('K2')->getValue()); // real seeded code
        $refCodes = array_column($book->getSheetByName('Referensi_Master')->toArray(), 1);
        $this->assertContains('1.01.0.00.0.00.01.0000', $refCodes, 'Operator SKPD is listed.');
        $this->assertNotContains('1.02.0.00.0.00.01.0000', $refCodes, 'Other OPDs are not listed for an operator.');
        $this->assertContains('1.01.02', $refCodes);
        $this->assertNotContains('1.02.02', $refCodes, 'Program of another SKPD must not be offered to the operator.');
    }

    // ------------------------------------------------------------ upload

    public function test_valid_upload_shows_a_preview_and_stores_the_file_privately(): void
    {
        $response = $this->preview($this->validFile())->assertCreated();

        $response->assertJsonPath('data.status', 'Pratinjau')
            ->assertJsonPath('data.can_import', true)
            ->assertJsonPath('data.summary.total_rows', 3)
            ->assertJsonPath('data.summary.total_usulan', 2)
            ->assertJsonPath('data.summary.invalid_rows', 0)
            ->assertJsonPath('data.usulan.0.total_rincian', 302500003) // 4×75.000.000 + 2,5×1.000.001
            ->assertJsonPath('data.tahun', '2026');

        $history = ImportHistory::firstOrFail();
        $this->assertStringStartsWith('imports/', $history->file_path);
        Storage::disk('local')->assertExists($history->file_path);
        $this->assertArrayNotHasKey('file_path', $response->json('data'));
        $this->assertSame(3, ImportRow::count());
        $this->assertSame(0, BudgetEntry::count(), 'Preview must not store budget data.');
        $this->assertDatabaseHas('activity_logs', ['action' => 'Upload & Validasi Excel', 'module' => 'Import Excel']);
    }

    public function test_template_with_legacy_opd_headers_is_still_accepted(): void
    {
        $legacy = array_flip(BudgetImportWorkbook::LEGACY_HEADERS);
        $headers = array_map(fn (string $h): string => $legacy[$h] ?? $h, array_keys(BudgetImportWorkbook::COLUMNS));
        $rows = array_map(
            fn (array $row): array => collect($row)->mapWithKeys(fn ($v, $k) => [$legacy[$k] ?? $k => $v])->all(),
            [$this->usulanRow('1'), $this->rincianRow('1')],
        );

        $this->preview($this->xlsx($rows, $headers))->assertCreated()
            ->assertJsonPath('data.summary.total_usulan', 1)
            ->assertJsonPath('data.summary.invalid_rows', 0);
    }

    public function test_empty_file_and_file_without_data_are_rejected(): void
    {
        $empty = UploadedFile::fake()->createWithContent('kosong.xlsx', '');
        $this->preview($empty)->assertStatus(422)->assertJsonValidationErrors(['file']);

        $this->preview($this->xlsx([]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file' => 'Berkas tidak berisi data.']);
    }

    public function test_unsupported_format_is_rejected_by_extension_and_content(): void
    {
        $csv = UploadedFile::fake()->createWithContent('data.csv', "No_Usulan,Tahun\n1,2026\n");
        $this->preview($csv)->assertStatus(422)->assertJsonValidationErrors(['file' => 'Format tidak didukung. Hanya berkas Excel .xlsx.']);

        $pdfRenamed = UploadedFile::fake()->createWithContent('palsu.xlsx', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n");
        $this->preview($pdfRenamed)->assertStatus(422)->assertJsonValidationErrors(['file' => 'Isi berkas bukan Excel .xlsx']);

        $this->assertSame(0, ImportHistory::count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'Upload Excel Ditolak']);
    }

    public function test_corrupt_workbook_and_macro_file_are_rejected(): void
    {
        $zipPath = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'bukan excel');
        $zip->close();
        $this->preview(new UploadedFile($zipPath, 'rusak.xlsx', null, null, true))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file' => 'Berkas rusak atau bukan Excel .xlsx yang valid.']);

        $macroPath = $this->validFile()->getRealPath();
        $zip->open($macroPath);
        $zip->addFromString('xl/vbaProject.bin', 'macro');
        $zip->close();
        $this->preview(new UploadedFile($macroPath, 'makro.xlsx', null, null, true))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file' => 'Berkas berisi makro']);
    }

    public function test_wrong_sheet_or_header_is_rejected(): void
    {
        $this->preview($this->xlsx([$this->usulanRow('1')], null, 'Sheet1'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file' => 'Sheet "Data_Anggaran" tidak ditemukan']);

        $headers = array_values(array_diff(array_keys(BudgetImportWorkbook::COLUMNS), ['Harga_Satuan', 'Kode_PK']));
        $this->preview($this->xlsx([$this->usulanRow('1')], $headers))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file' => 'Kolom tidak ditemukan: Kode_PK, Harga_Satuan']);

        $this->assertSame('Gagal', ImportHistory::latest('id')->first()->status);
    }

    public function test_too_large_file_is_rejected(): void
    {
        $big = UploadedFile::fake()->create('besar.xlsx', BudgetImportWorkbook::MAX_FILE_KB + 1);
        $this->preview($big)->assertStatus(422)->assertJsonValidationErrors(['file' => 'Ukuran berkas maksimal 5 MB.']);
    }

    // ------------------------------------------------------- row checks

    public function test_unknown_master_codes_are_reported_per_column(): void
    {
        $response = $this->preview($this->xlsx([
            $this->usulanRow('1', ['Kode_Program' => '9.99.99', 'Kode_PN' => 'PN-XX', 'Tahun' => '2031']),
            $this->usulanRow('2', ['Kode_Subkegiatan' => '1.01.02.2.01.9999']),
        ]))->assertCreated();

        $response->assertJsonPath('data.can_import', false);
        $this->assertStringContainsString('tidak aktif atau tidak terdaftar', $this->errorsOf($response, 'Tahun')[0]);
        $this->assertSame(['Kode Subkegiatan "1.01.02.2.01.9999" tidak ditemukan di master tahun 2026.'], $this->errorsOf($response, 'Kode_Subkegiatan'));
        $this->assertSame('Lihat sheet Referensi_Master pada template.', collect($response->json('data.rows.1.errors'))->firstWhere('column', 'Kode_Subkegiatan')['suggestion']);
    }

    public function test_wrong_master_relations_and_foreign_opd_are_reported(): void
    {
        $response = $this->preview($this->xlsx([
            $this->usulanRow('1', ['Kode_Kegiatan' => '1.02.02.2.01']), // kegiatan of another program
            $this->usulanRow('2', ['Kode_PP' => 'PP-02', 'Kode_Subkegiatan' => '1.01.02.2.01.0014']), // PP not under PN-01
            $this->usulanRow('3', ['Kode_SKPD' => 'DINKES', 'Kode_Subkegiatan' => '1.01.02.2.02.0004', 'Kode_Kegiatan' => '1.01.02.2.02']),
        ]))->assertCreated();

        $this->assertContains('Kegiatan tidak termasuk dalam Program yang dipilih.', $this->errorsOf($response, 'Kode_Kegiatan'));
        $this->assertContains('Prioritas Provinsi tidak termasuk dalam Prioritas Nasional yang dipilih.', $this->errorsOf($response, 'Kode_PP'));
        $this->assertContains('SKPD "DINKES" di luar penugasan akun Anda.', $this->errorsOf($response, 'Kode_SKPD'));
        $response->assertJsonPath('data.summary.invalid_usulan', 3);
    }

    public function test_invalid_nominal_values_are_reported(): void
    {
        $response = $this->preview($this->xlsx([
            $this->usulanRow('1', ['KUA_Program' => -5, 'Volume' => 0, 'Harga_Satuan' => 12.5]),
            $this->rincianRow('1', ['Volume' => 1.234, 'Jumlah' => 999]),
            $this->rincianRow('1', ['Uraian' => 'Lain', 'Volume' => 2, 'Harga_Satuan' => 'Rp 1.500.000', 'Jumlah' => 3000000]),
        ]))->assertCreated();

        $this->assertNotEmpty($this->errorsOf($response, 'KUA_Program'));
        $this->assertSame(['Volume harus angka > 0 dengan maksimal 2 desimal.', 'Volume harus angka > 0 dengan maksimal 2 desimal.'], $this->errorsOf($response, 'Volume'));
        $this->assertNotEmpty($this->errorsOf($response, 'Harga_Satuan'));
        // "Rp 1.500.000" is accepted and its Jumlah (2 × 1.500.000) matches.
        $response->assertJsonPath('data.rows.2.status', 'invalid'); // invalid only because its usulan has errors
        $this->assertStringContainsString('usulan No 1 memiliki kesalahan', $response->json('data.rows.2.errors.0.message'));
    }

    public function test_jumlah_must_match_volume_times_harga_and_usulan_columns_must_agree(): void
    {
        $response = $this->preview($this->xlsx([
            $this->usulanRow('1', ['Jumlah' => 300000001]),
            $this->rincianRow('1', ['KUA_Program' => 1]), // differs from the first row of usulan 1
        ]))->assertCreated();

        $this->assertStringContainsString('Jumlah tidak sama dengan Volume × Harga_Satuan', $this->errorsOf($response, 'Jumlah')[0]);
        $this->assertSame(['Nilai berbeda dengan baris 2 pada usulan No 1.'], $this->errorsOf($response, 'KUA_Program'));
    }

    public function test_duplicates_in_file_and_in_database_are_rejected(): void
    {
        BudgetEntry::create([
            'nomor_urut' => 1, 'tahun' => '2026', 'opd_id' => $this->operator()->opd_id,
            'prioritas_nasional_id' => 1, 'prioritas_provinsi_id' => 1, 'prioritas_kabupaten_id' => 1,
            'program_id' => 1, 'kegiatan_id' => 1,
            'subkegiatan_id' => Subkegiatan::where('kode', '1.01.02.2.02.0004')->value('id'),
            'kua_ppas_program' => 1, 'kua_ppas_kegiatan' => 1, 'kua_ppas_subkegiatan' => 1,
            'status' => 'Draft', 'created_by' => $this->operator()->id,
        ]);

        $response = $this->preview($this->xlsx([
            $this->usulanRow('1'),
            $this->rincianRow('1'),
            $this->rincianRow('1'), // identical rincian
            $this->usulanRow('2'),  // same Subkegiatan as usulan 1
            $this->usulanRow('3', ['Kode_Kegiatan' => '1.01.02.2.02', 'Kode_Subkegiatan' => '1.01.02.2.02.0004']), // already in DB
        ]))->assertCreated();

        $subErrors = $this->errorsOf($response, 'Kode_Subkegiatan');
        $this->assertContains('Duplikat: Subkegiatan ini sudah diusulkan pada usulan No 1 di berkas ini.', $subErrors);
        $this->assertStringContainsString('Duplikat: sudah ada Usulan #1', collect($subErrors)->last());
        $this->assertSame(['Rincian duplikat dengan baris 3.'], $this->errorsOf($response, 'Uraian'));
        $response->assertJsonPath('data.can_import', false);
    }

    // ----------------------------------------------------------- confirm

    public function test_confirmed_import_stores_drafts_with_rincian_and_history(): void
    {
        $id = $this->preview($this->validFile())->assertCreated()->json('data.id');

        $this->postJson("/api/v1/imports/{$id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'Selesai')
            ->assertJsonPath('data.imported_usulan', 2);

        $entries = BudgetEntry::with('details')->orderBy('id')->get();
        $this->assertCount(2, $entries);
        $this->assertSame(['Draft', 'Draft'], $entries->pluck('status')->all());
        $this->assertSame(302500003, (int) $entries[0]->rapbd_subkegiatan);
        $this->assertSame([300000000, 2500003], $entries[0]->details->pluck('jumlah')->map(fn ($v) => (int) $v)->all());
        $this->assertNotNull($entries[0]->indikator_program_id, 'Single indicator is filled automatically.');
        $this->assertSame(3, ImportRow::whereNotNull('budget_entry_id')->count());
        $this->assertNotNull(ImportHistory::find($id)->confirmed_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Import Berhasil', 'record_id' => (string) $id]);
        $this->assertSame(2, ActivityLog::where('action', 'Buat Data Anggaran (Import)')->count());

        // A second confirmation is refused (no double import).
        $this->postJson("/api/v1/imports/{$id}/confirm")->assertStatus(409);
        $this->assertSame(2, BudgetEntry::count());
    }

    public function test_import_with_invalid_rows_cannot_be_confirmed(): void
    {
        $id = $this->preview($this->xlsx([
            $this->usulanRow('1'),
            $this->usulanRow('2', ['Kode_Subkegiatan' => 'TIDAK-ADA']),
        ]))->json('data.id');

        $this->postJson("/api/v1/imports/{$id}/confirm")
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'Gagal');

        $this->assertSame(0, BudgetEntry::count(), 'All-or-nothing: the valid usulan is not stored either.');
        $this->assertDatabaseHas('activity_logs', ['action' => 'Import Gagal', 'record_id' => (string) $id]);
    }

    public function test_confirm_revalidates_against_current_master_data(): void
    {
        $id = $this->preview($this->validFile())->json('data.id');
        Subkegiatan::where('kode', '1.01.02.2.01.0014')->update(['status' => 'Nonaktif']);

        $this->postJson("/api/v1/imports/{$id}/confirm")->assertStatus(422);
        $this->assertSame(0, BudgetEntry::count());
    }

    public function test_failure_while_saving_rolls_back_everything(): void
    {
        $id = $this->preview($this->validFile())->json('data.id');

        $created = 0;
        BudgetEntry::created(function () use (&$created) {
            if (++$created === 2) {
                throw new \RuntimeException('Simulasi kegagalan database');
            }
        });

        $this->postJson("/api/v1/imports/{$id}/confirm")
            ->assertStatus(500)
            ->assertJsonPath('message', 'Import gagal disimpan. Seluruh perubahan dibatalkan; tidak ada data yang tersimpan.');

        $this->assertSame(0, BudgetEntry::withTrashed()->count());
        $this->assertSame(0, BudgetEntryDetail::count());
        $this->assertSame('Gagal', ImportHistory::find($id)->status);
        $this->assertSame(0, ImportRow::whereNotNull('budget_entry_id')->count());
    }

    public function test_preview_can_be_cancelled(): void
    {
        $id = $this->preview($this->validFile())->json('data.id');
        $this->postJson("/api/v1/imports/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'Dibatalkan');
        $this->postJson("/api/v1/imports/{$id}/confirm")->assertStatus(409);
        $this->assertSame(0, BudgetEntry::count());
    }

    // ------------------------------------------------- history & access

    public function test_history_detail_filters_and_error_report(): void
    {
        $ok = $this->preview($this->validFile())->json('data.id');
        $bad = $this->preview($this->xlsx([$this->usulanRow('1', ['Volume' => -1])]))->json('data.id');

        $this->getJson('/api/v1/import-histories?status=Pratinjau&search=disdikbud')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/v1/import-histories?tahun=2026&date_from='.now()->toDateString())->assertOk()->assertJsonPath('total', 2);

        $detail = $this->getJson("/api/v1/import-histories/{$bad}")->assertOk();
        $detail->assertJsonPath('data.invalid_rows', 1)
            ->assertJsonPath('data.rows.0.errors.0.column', 'Volume')
            ->assertJsonPath('data.opd.singkatan', 'DISDIK')
            ->assertJsonPath('data.uploader.name', $this->operator()->name);

        $report = $this->get("/api/v1/import-histories/{$bad}/error-report")->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
        file_put_contents($path, $report->streamedContent());
        $sheet = IOFactory::load($path)->getSheetByName('Laporan_Kesalahan');
        $this->assertSame('Volume', $sheet->getCell('C2')->getValue());
        $this->assertSame(2, $sheet->getCell('A2')->getValue());
        $this->assertNotNull($ok);
    }

    public function test_only_the_uploader_can_process_or_see_an_import(): void
    {
        $id = $this->preview($this->validFile())->json('data.id');

        $colleague = User::create([
            'name' => 'Operator Rekan', 'username' => 'rekan', 'email' => 'rekan@uji.local',
            'password' => Hash::make('rahasia123'), 'role_id' => 'OPERATOR',
            'opd_id' => $this->operator()->opd_id, 'status' => 'Aktif',
        ]);
        Sanctum::actingAs($colleague);
        $this->postJson("/api/v1/imports/{$id}/confirm")->assertForbidden();
        $this->getJson("/api/v1/import-histories/{$id}")->assertNotFound();
        $this->getJson('/api/v1/import-histories')->assertOk()->assertJsonPath('total', 0);

        Sanctum::actingAs(User::where('username', 'verifikator')->firstOrFail());
        $this->post('/api/v1/imports/preview', ['file' => $this->validFile()], ['Accept' => 'application/json'])->assertForbidden();
        $this->get('/api/v1/imports/template')->assertForbidden();

        Sanctum::actingAs(User::where('username', 'admin')->firstOrFail());
        $this->getJson("/api/v1/import-histories/{$id}")->assertOk();
        $this->postJson("/api/v1/imports/{$id}/confirm")->assertForbidden();
    }
}
