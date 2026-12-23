<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BudgetEntry;
use App\Models\BudgetEntryDetail;
use App\Models\Indikator;
use App\Models\Kegiatan;
use App\Models\Notification;
use App\Models\Opd;
use App\Models\PrioritasProvinsi;
use App\Models\Program;
use App\Models\Subkegiatan;
use App\Models\SubmissionPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * FASE 4 — Input & pengajuan anggaran.
 */
class BudgetInputSubmissionTest extends TestCase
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

    protected function idOf(string $model, string $kode): int
    {
        return (int) $model::where('kode', $kode)->value('id');
    }

    /** Opens a submission period covering today (WIB) and closes all others. */
    protected function openPeriod(): SubmissionPeriod
    {
        SubmissionPeriod::query()->update(['status' => 'Ditutup']);

        return SubmissionPeriod::create([
            'tahap' => 'Tahap Uji',
            'mulai' => now('Asia/Jakarta')->subDay()->toDateString(),
            'selesai' => now('Asia/Jakarta')->addMonth()->toDateString(),
            'status' => 'Dibuka',
            'keterangan' => null,
        ]);
    }

    protected function makeOperator(string $username, ?int $opdId): User
    {
        return User::create([
            'name' => "Operator {$username}",
            'username' => $username,
            'email' => "{$username}@uji.local",
            'password' => Hash::make('rahasia123'),
            'role_id' => 'OPERATOR',
            'opd_id' => $opdId,
            'status' => 'Aktif',
        ]);
    }

    /**
     * A complete, consistent payload for Dinas Pendidikan (operator's SKPD).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return [
            'tahun' => '2026',
            'opd_id' => $this->user('operator')->opd_id,
            'prioritas_nasional_id' => 1,
            'prioritas_provinsi_id' => 1,
            'prioritas_kabupaten_id' => 1,
            'program_id' => $this->idOf(Program::class, '1.01.02'),
            'kegiatan_id' => $this->idOf(Kegiatan::class, '1.01.02.2.01'),
            'subkegiatan_id' => $this->idOf(Subkegiatan::class, '1.01.02.2.01.0006'),
            'indikator_program_id' => $this->idOf(Indikator::class, '1.01.02.1'),
            'indikator_kegiatan_id' => $this->idOf(Indikator::class, '1.01.02.2.01.1'),
            'indikator_subkegiatan_id' => $this->idOf(Indikator::class, '1.01.02.2.01.0006.1'),
            'kua_ppas_program' => 2_000_000_000,
            'kua_ppas_kegiatan' => 800_000_000,
            'kua_ppas_subkegiatan' => 300_000_000,
            'rapbd_program' => 2_100_000_000,
            'rapbd_kegiatan' => 850_000_000,
            'sumber_dana' => 'DAK Fisik',
            'pelaksana_opd' => 'Bidang Pembinaan SD',
            'catatan_operator' => 'Penyesuaian volume rehabilitasi.',
            'details' => [
                ['uraian' => 'Rehabilitasi ruang kelas', 'volume' => '4', 'satuan' => 'Ruang', 'harga_satuan' => 75_000_000],
                ['uraian' => 'Pengawasan teknis', 'volume' => '1', 'satuan' => 'Paket', 'harga_satuan' => 15_000_000, 'keterangan' => 'Konsultan'],
            ],
            ...$overrides,
        ];
    }

    protected function createDraft(array $overrides = []): BudgetEntry
    {
        Sanctum::actingAs($this->user('operator'));
        $id = $this->postJson('/api/v1/budget-entries', $this->payload($overrides))->assertCreated()->json('data.id');

        return BudgetEntry::findOrFail($id);
    }

    // 1 & 3. Membuat data dan menyimpan draft (permanen di database)
    public function test_operator_creates_draft_with_rincian_that_persists(): void
    {
        $operator = $this->user('operator');
        Sanctum::actingAs($operator);

        $response = $this->postJson('/api/v1/budget-entries', $this->payload())->assertCreated();

        $response->assertJsonPath('data.status', 'Draft')
            ->assertJsonPath('data.rapbd_subkegiatan', 315_000_000)
            ->assertJsonCount(2, 'data.details')
            ->assertJsonPath('data.details.0.jumlah', 300_000_000)
            ->assertJsonPath('data.details.1.urutan', 2);

        $entry = BudgetEntry::with('details')->findOrFail($response->json('data.id'));
        $this->assertSame($operator->id, $entry->created_by);
        $this->assertSame(1, $entry->nomor_urut);
        $this->assertCount(2, $entry->details);

        // Logging out does not lose the draft: it is still there for a new session.
        $this->postJson('/api/v1/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/login', ['identifier' => 'operator', 'password' => 'Sipra#2026'])->json('token');
        $this->withToken($token)->getJson("/api/v1/budget-entries/{$entry->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'Draft')
            ->assertJsonCount(2, 'data.details');
    }

    // 2. Mengedit data anggaran
    public function test_owner_edits_draft_and_rincian_are_replaced(): void
    {
        $entry = $this->createDraft();

        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->payload([
            'kua_ppas_subkegiatan' => 320_000_000,
            'details' => [['uraian' => 'Rehabilitasi ruang kelas', 'volume' => '5', 'satuan' => 'Ruang', 'harga_satuan' => 70_000_000]],
        ]))->assertOk()
            ->assertJsonPath('data.kua_ppas_subkegiatan', 320_000_000)
            ->assertJsonPath('data.rapbd_subkegiatan', 350_000_000)
            ->assertJsonCount(1, 'data.details');

        $this->assertSame(1, BudgetEntryDetail::where('budget_entry_id', $entry->id)->count());
    }

    // 4. Menghapus draft sesuai kebijakan
    public function test_only_owner_can_delete_a_draft_and_delete_is_soft_and_logged(): void
    {
        $entry = $this->createDraft();

        Sanctum::actingAs($this->makeOperator('operator.lain', $this->user('operator')->opd_id));
        $this->deleteJson("/api/v1/budget-entries/{$entry->id}")->assertForbidden();

        Sanctum::actingAs($this->user('operator'));
        $this->deleteJson("/api/v1/budget-entries/{$entry->id}")->assertOk();

        $this->assertSoftDeleted('budget_entries', ['id' => $entry->id]);
        $log = ActivityLog::where('action', 'Hapus Draft')->where('record_id', (string) $entry->id)->firstOrFail();
        $this->assertSame(315_000_000, $log->old_values['rapbd_subkegiatan']);
        $this->assertCount(2, $log->old_values['details']);
    }

    // 5. Memilih hierarki master data
    public function test_master_selections_must_follow_their_hierarchy(): void
    {
        Sanctum::actingAs($this->user('operator'));
        $otherPp = PrioritasProvinsi::where('prioritas_nasional_id', '!=', 1)->firstOrFail();

        $this->postJson('/api/v1/budget-entries', $this->payload(['prioritas_provinsi_id' => $otherPp->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['prioritas_provinsi_id' => 'Prioritas Provinsi tidak termasuk dalam Prioritas Nasional yang dipilih.']);

        $this->postJson('/api/v1/budget-entries', $this->payload(['kegiatan_id' => $this->idOf(Kegiatan::class, '1.02.02.2.01')]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['kegiatan_id']);

        $this->postJson('/api/v1/budget-entries', $this->payload(['program_id' => $this->idOf(Program::class, '1.02.02')]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['program_id' => 'Program bukan kewenangan SKPD yang dipilih.']);

        $this->postJson('/api/v1/budget-entries', $this->payload(['indikator_program_id' => $this->idOf(Indikator::class, '1.01.02.2.01.1')]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['indikator_program_id']);

        Subkegiatan::whereKey($this->payload()['subkegiatan_id'])->update(['status' => 'Nonaktif']);
        $this->postJson('/api/v1/budget-entries', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['subkegiatan_id' => 'Subkegiatan berstatus nonaktif.']);
    }

    // 6. Perhitungan nominal di server
    public function test_amounts_are_calculated_by_the_server_without_float_errors(): void
    {
        Sanctum::actingAs($this->user('operator'));

        $response = $this->postJson('/api/v1/budget-entries', $this->payload([
            'rapbd_subkegiatan' => 1, // ignored: computed from rincian
            'details' => [
                ['uraian' => 'A', 'volume' => '2.5', 'satuan' => 'm3', 'harga_satuan' => 1_000_001, 'jumlah' => 5], // 2.500.002,5 → 2.500.003
                ['uraian' => 'B', 'volume' => '0.1', 'satuan' => 'Ls', 'harga_satuan' => 3],                       // 0,3 → 0
                ['uraian' => 'C', 'volume' => '3', 'satuan' => 'Unit', 'harga_satuan' => 333_333_333_333],
            ],
        ]))->assertCreated();

        $response->assertJsonPath('data.details.0.jumlah', 2_500_003)
            ->assertJsonPath('data.details.1.jumlah', 0)
            ->assertJsonPath('data.details.2.jumlah', 999_999_999_999)
            ->assertJsonPath('data.rapbd_subkegiatan', 1_000_002_500_002);

        $this->postJson('/api/v1/budget-entries', $this->payload([
            'details' => [['uraian' => 'Terlalu besar', 'volume' => '9999999', 'satuan' => 'Unit', 'harga_satuan' => 999_999_999_999]],
        ]))->assertStatus(422)->assertJsonValidationErrors(['details.0.harga_satuan']);
    }

    // 7. Validasi input
    public function test_rincian_and_nominal_input_is_validated(): void
    {
        Sanctum::actingAs($this->user('operator'));

        $this->postJson('/api/v1/budget-entries', $this->payload([
            'kua_ppas_program' => -1,
            'details' => [
                ['uraian' => '', 'volume' => '0', 'satuan' => 'Unit', 'harga_satuan' => 1000],
                ['uraian' => 'X', 'volume' => '1.234', 'satuan' => '', 'harga_satuan' => -5],
                ['uraian' => 'Y', 'volume' => '-2', 'satuan' => 'Unit', 'harga_satuan' => 1.5],
            ],
        ]))->assertStatus(422)->assertJsonValidationErrors([
            'kua_ppas_program' => 'Pagu KUA PPAS Program tidak boleh bernilai negatif.',
            'details.0.uraian' => 'Uraian rincian wajib diisi.',
            'details.0.volume' => 'Volume harus lebih besar dari 0.',
            'details.1.volume' => 'Volume harus angka positif dengan maksimal 2 angka desimal.',
            'details.1.satuan',
            'details.1.harga_satuan',
            'details.2.volume',
            'details.2.harga_satuan',
        ]);
    }

    // 8. Pengajuan anggaran
    public function test_complete_draft_is_submitted_and_reaches_the_verifier_queue(): void
    {
        $this->openPeriod();
        $entry = $this->createDraft();

        $this->getJson("/api/v1/budget-entries/{$entry->id}/submission-check")
            ->assertOk()
            ->assertJsonPath('data.can_submit', true)
            ->assertJsonPath('data.period.tahap', 'Tahap Uji');

        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'Diajukan');

        Sanctum::actingAs($this->user('verifikator'));
        $this->getJson('/api/v1/budget-entries?status=Diajukan')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $entry->id);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->user('verifikator')->id, 'record_id' => (string) $entry->id]);
    }

    public function test_submission_is_final_when_verification_is_disabled(): void
    {
        config(['rapbd.verification_required' => false]);
        $this->openPeriod();
        Sanctum::actingAs($this->user('operator'));
        $entry = $this->createDraft();

        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'Disetujui');

        // A second submission and later edits are refused, as for any approved entry.
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertStatus(422);
        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->payload())->assertStatus(422);
        $this->assertDatabaseMissing('notifications', ['record_id' => (string) $entry->id]);
    }

    public function test_typed_program_names_are_stored_once_and_reused(): void
    {
        Sanctum::actingAs($this->user('operator'));
        $typed = [
            'program_id' => null, 'kegiatan_id' => null, 'subkegiatan_id' => null,
            'program_nama' => 'Program Uji Ketik', 'indikator_program_nama' => 'Indikator P',
            'kegiatan_nama' => 'Kegiatan Uji Ketik', 'indikator_kegiatan_nama' => 'Indikator K',
            'subkegiatan_nama' => 'Subkegiatan Uji Ketik', 'indikator_subkegiatan_nama' => 'Indikator S',
        ];

        $first = $this->postJson('/api/v1/budget-entries', $this->payload($typed))->assertCreated();
        $second = $this->postJson('/api/v1/budget-entries', $this->payload([...$typed, 'program_nama' => '  program uji   ketik ', 'subkegiatan_nama' => 'Subkegiatan Lain']))->assertCreated();

        $this->assertSame($first->json('data.program_id'), $second->json('data.program_id'));
        $this->assertSame($first->json('data.kegiatan_id'), $second->json('data.kegiatan_id'));
        $this->assertNotSame($first->json('data.subkegiatan_id'), $second->json('data.subkegiatan_id'));
        $this->assertDatabaseHas('programs', ['nama' => 'Program Uji Ketik', 'kode' => 'PRG-0001', 'opd_id' => $this->user('operator')->opd_id]);
        $this->assertNotNull($first->json('data.indikator_subkegiatan_id'));
    }

    public function test_typed_names_leave_no_master_data_when_the_entry_is_rejected(): void
    {
        Sanctum::actingAs($this->user('operator'));

        $this->postJson('/api/v1/budget-entries', $this->payload([
            'program_nama' => 'Program Gagal', 'kegiatan_nama' => 'K', 'subkegiatan_nama' => 'S', 'kua_ppas_program' => -1,
        ]))->assertStatus(422);

        $this->assertDatabaseMissing('programs', ['nama' => 'Program Gagal']);
    }

    public function test_incomplete_draft_cannot_be_submitted(): void
    {
        $this->openPeriod();
        $entry = $this->createDraft(['indikator_kegiatan_id' => null, 'rapbd_program' => null, 'details' => []]);

        $this->getJson("/api/v1/budget-entries/{$entry->id}/submission-check")
            ->assertOk()
            ->assertJsonPath('data.can_submit', false);

        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['indikator_kegiatan_id', 'rapbd_program', 'details']);

        $this->assertSame('Draft', $entry->fresh()->status);
    }

    public function test_large_subkegiatan_change_needs_an_operator_note(): void
    {
        $this->openPeriod();
        $entry = $this->createDraft([
            'kua_ppas_subkegiatan' => 100_000_000, // rincian total 315 jt → +215%
            'catatan_operator' => null,
        ]);

        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['catatan_operator']);
    }

    // 9. Pengajuan ketika periode ditutup
    public function test_submission_is_rejected_outside_an_open_period(): void
    {
        $entry = $this->createDraft();

        // Seeded "Tahap II" is Dibuka but its dates (Apr–Jun 2026) do not cover today.
        SubmissionPeriod::query()->update(['status' => 'Ditutup']);
        SubmissionPeriod::create([
            'tahap' => 'Lewat', 'status' => 'Dibuka', 'keterangan' => null,
            'mulai' => now('Asia/Jakarta')->subMonths(3)->toDateString(),
            'selesai' => now('Asia/Jakarta')->subDay()->toDateString(),
        ]);

        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['periode']);

        $this->openPeriod();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertOk();
    }

    // 10. Pengajuan ganda
    public function test_double_submission_is_rejected(): void
    {
        $this->openPeriod();
        $entry = $this->createDraft();

        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertOk();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Data ini sudah diajukan dan sedang menunggu verifikasi.');

        $this->assertSame(1, ActivityLog::where('action', 'Ajukan Pengajuan')->where('record_id', (string) $entry->id)->count());
        $this->assertSame(1, Notification::where('record_id', (string) $entry->id)->count());
    }

    // 11. Pembatasan akses SKPD & kepemilikan draft
    public function test_opd_scope_and_draft_ownership_are_enforced(): void
    {
        $this->openPeriod();
        $entry = $this->createDraft();
        $otherOpd = Opd::where('id', '!=', $this->user('operator')->opd_id)->firstOrFail();

        Sanctum::actingAs($this->makeOperator('operator.opd.lain', $otherOpd->id));
        $this->getJson("/api/v1/budget-entries/{$entry->id}")->assertNotFound();
        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->payload())->assertNotFound();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertNotFound();
        $this->getJson("/api/v1/budget-entries/{$entry->id}/history")->assertNotFound();

        // Same SKPD, not the creator: may view but not change, delete or submit.
        Sanctum::actingAs($this->makeOperator('operator.rekan', $this->user('operator')->opd_id));
        $this->getJson("/api/v1/budget-entries/{$entry->id}")->assertOk();
        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->payload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya pembuat draft yang dapat mengubah data ini.');
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertForbidden();
        $this->getJson("/api/v1/budget-entries/{$entry->id}/submission-check")
            ->assertOk()
            ->assertJsonPath('data.can_submit', false);
    }

    // 12. Proteksi data yang sudah disetujui
    public function test_approved_entry_is_protected_from_changes(): void
    {
        $this->openPeriod();
        $entry = $this->createDraft();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertOk();

        Sanctum::actingAs($this->user('verifikator'));
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Disetujui', 'notes' => 'Sesuai.'])->assertOk();

        Sanctum::actingAs($this->user('operator'));
        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->payload(['kua_ppas_program' => 1]))->assertStatus(422);
        $this->deleteJson("/api/v1/budget-entries/{$entry->id}")->assertStatus(422);
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $fresh = $entry->fresh();
        $this->assertSame('Disetujui', $fresh->status);
        $this->assertSame(2_000_000_000, (int) $fresh->kua_ppas_program);

        // A return needs a verifier note.
        Sanctum::actingAs($this->user('verifikator'));
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Dikembalikan', 'notes' => ''])
            ->assertStatus(422);
    }

    // 13. Riwayat perubahan
    public function test_change_history_records_before_and_after_values_and_is_immutable(): void
    {
        $this->openPeriod();
        $entry = $this->createDraft();
        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->payload(['kua_ppas_program' => 2_050_000_000]))->assertOk();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertOk();

        Sanctum::actingAs($this->user('verifikator'));
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Dikembalikan', 'notes' => 'Lengkapi rincian.'])->assertOk();

        Sanctum::actingAs($this->user('operator'));
        $history = $this->getJson("/api/v1/budget-entries/{$entry->id}/history")->assertOk()->json('data');

        $this->assertSame(['Buat Data Anggaran', 'Ubah Data Anggaran', 'Ajukan Pengajuan', 'Kembalikan Data'], array_column($history, 'action'));
        $this->assertSame(['kua_ppas_program' => 2_000_000_000], $history[1]['old_values']);
        $this->assertSame(['kua_ppas_program' => 2_050_000_000], $history[1]['new_values']);
        $this->assertSame(['status' => 'Diajukan'], $history[3]['old_values']);
        $this->assertSame('Lengkapi rincian.', $history[3]['notes']);
        $this->assertSame('VERIFIKATOR', $history[3]['user_role']);

        // Operators have no endpoint to alter logs, and the model refuses changes.
        $this->putJson('/api/v1/activity-logs/'.$history[0]['id'], ['action' => 'x'])->assertMethodNotAllowed();
        $this->deleteJson('/api/v1/activity-logs/'.$history[0]['id'])->assertMethodNotAllowed();
        $this->expectException(\LogicException::class);
        ActivityLog::findOrFail($history[0]['id'])->update(['action' => 'Dimanipulasi']);
    }

    public function test_returned_entry_is_resubmitted_with_its_own_log_action(): void
    {
        $this->openPeriod();
        $entry = $this->createDraft();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertOk();

        Sanctum::actingAs($this->user('verifikator'));
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Dikembalikan', 'notes' => 'Perbaiki.'])->assertOk();

        Sanctum::actingAs($this->user('operator'));
        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->payload(['catatan_operator' => 'Sudah diperbaiki']))->assertOk();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertOk()->assertJsonPath('data.status', 'Diajukan');

        $this->assertDatabaseHas('activity_logs', ['action' => 'Ajukan Ulang Pengajuan', 'record_id' => (string) $entry->id]);
    }
}
