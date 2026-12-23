<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BudgetEntry;
use App\Models\Indikator;
use App\Models\Kegiatan;
use App\Models\Notification;
use App\Models\Opd;
use App\Models\Program;
use App\Models\Subkegiatan;
use App\Models\SubmissionPeriod;
use App\Models\User;
use App\Models\VerificationHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * FASE 5 — Workflow verifikasi (daftar, detail, pemeriksaan, pengembalian, persetujuan).
 */
class VerificationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        SubmissionPeriod::query()->update(['status' => 'Ditutup']);
        SubmissionPeriod::create([
            'tahap' => 'Tahap Uji', 'status' => 'Dibuka', 'keterangan' => null,
            'mulai' => now('Asia/Jakarta')->subDay()->toDateString(),
            'selesai' => now('Asia/Jakarta')->addMonth()->toDateString(),
        ]);
    }

    protected function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    protected function id(string $model, string $kode): int
    {
        return (int) $model::where('kode', $kode)->value('id');
    }

    /** Operator creates and submits an entry; returns it. */
    protected function submitted(string $subKode = '1.01.02.2.01.0006', string $kegKode = '1.01.02.2.01', ?User $operator = null): BudgetEntry
    {
        $operator ??= $this->user('operator');
        Sanctum::actingAs($operator);
        $sub = Subkegiatan::where('kode', $subKode)->firstOrFail();

        $id = $this->postJson('/api/v1/budget-entries', [
            'tahun' => '2026', 'opd_id' => $operator->opd_id,
            'prioritas_nasional_id' => 1, 'prioritas_provinsi_id' => 1, 'prioritas_kabupaten_id' => 1,
            'program_id' => $this->id(Program::class, '1.01.02'),
            'kegiatan_id' => $this->id(Kegiatan::class, $kegKode),
            'subkegiatan_id' => $sub->id,
            'indikator_program_id' => $this->id(Indikator::class, '1.01.02.1'),
            'indikator_kegiatan_id' => $this->id(Indikator::class, $kegKode.'.1'),
            'indikator_subkegiatan_id' => $this->id(Indikator::class, $subKode.'.1'),
            'kua_ppas_program' => 2000000000, 'kua_ppas_kegiatan' => 800000000, 'kua_ppas_subkegiatan' => 300000000,
            'rapbd_program' => 2100000000, 'rapbd_kegiatan' => 850000000,
            'catatan_operator' => 'Uji verifikasi',
            'details' => [['uraian' => 'Rehabilitasi', 'volume' => '4', 'satuan' => 'Ruang', 'harga_satuan' => 80000000]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/budget-entries/{$id}/submit")->assertOk();

        return BudgetEntry::findOrFail($id);
    }

    protected function asVerifier(): User
    {
        $verifier = $this->user('verifikator');
        Sanctum::actingAs($verifier);

        return $verifier;
    }

    public function test_verifier_lists_incoming_submissions_with_filters_and_pagination(): void
    {
        $a = $this->submitted();
        $b = $this->submitted('1.01.02.2.01.0014');

        // Entry of another SKPD (verifier authority covers all OPDs — agreed configuration).
        $dinkes = Opd::where('singkatan', 'DINKES')->firstOrFail();
        $otherOperator = User::create([
            'name' => 'Operator Dinkes', 'username' => 'op.dinkes.uji', 'email' => 'op@dinkes.local',
            'password' => Hash::make('rahasia123'), 'role_id' => 'OPERATOR', 'opd_id' => $dinkes->id, 'status' => 'Aktif',
        ]);
        $c = BudgetEntry::create([
            'nomor_urut' => 1, 'tahun' => '2026', 'opd_id' => $dinkes->id,
            'prioritas_nasional_id' => 1, 'prioritas_provinsi_id' => 1, 'prioritas_kabupaten_id' => 2,
            'program_id' => $this->id(Program::class, '1.02.02'), 'kegiatan_id' => $this->id(Kegiatan::class, '1.02.02.2.01'),
            'subkegiatan_id' => $this->id(Subkegiatan::class, '1.02.02.2.01.0009'),
            'kua_ppas_program' => 1, 'kua_ppas_kegiatan' => 1, 'kua_ppas_subkegiatan' => 1,
            'status' => 'Diajukan', 'submitted_at' => now()->subDays(10), 'created_by' => $otherOperator->id,
        ]);

        $this->asVerifier();
        $this->getJson('/api/v1/budget-entries?status=Diajukan')->assertOk()->assertJsonPath('total', 3);
        $this->getJson("/api/v1/budget-entries?status=Diajukan&opd_id={$dinkes->id}")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $c->id);
        $this->getJson('/api/v1/budget-entries?status=Diajukan&tahun=2025')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/v1/budget-entries?status=Diajukan&submitted_from='.now()->subDay()->toDateString())
            ->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/v1/budget-entries?status=Diajukan&submitted_to='.now()->subDays(5)->toDateString())
            ->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/budget-entries?status=Diajukan&search='.urlencode(Subkegiatan::find($b->subkegiatan_id)->nama))
            ->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/budget-entries?status=Diajukan&per_page=2&page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->assertNotNull($a->fresh()->submitted_at);
    }

    public function test_verifier_sees_detail_rincian_history_and_check(): void
    {
        $entry = $this->submitted();
        $this->asVerifier();

        $this->getJson("/api/v1/budget-entries/{$entry->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.details')
            ->assertJsonPath('data.details.0.jumlah', 320000000);

        $this->getJson("/api/v1/budget-entries/{$entry->id}/verification-check")
            ->assertOk()
            ->assertJsonPath('data.blocking', [])
            ->assertJsonPath('data.rincian.total', 320000000)
            ->assertJsonPath('data.rincian.pagu_rapbd_subkegiatan', 320000000)
            ->assertJsonPath('data.auto_check.passed', true);

        $actions = array_column($this->getJson("/api/v1/budget-entries/{$entry->id}/history")->assertOk()->json('data'), 'action');
        $this->assertSame(['Buat Data Anggaran', 'Ajukan Pengajuan'], $actions);
    }

    public function test_start_review_notifies_the_operator_once(): void
    {
        $entry = $this->submitted();
        $verifier = $this->asVerifier();

        $this->postJson("/api/v1/budget-entries/{$entry->id}/start-review")->assertOk()->assertJsonPath('data.review_started_by.name', $verifier->name);
        $this->postJson("/api/v1/budget-entries/{$entry->id}/start-review")->assertOk();

        $this->assertSame(1, Notification::where('user_id', $entry->created_by)->where('title', 'Pengajuan sedang diperiksa')->count());
        $this->assertSame(1, ActivityLog::where('action', 'Mulai Pemeriksaan')->where('record_id', (string) $entry->id)->count());
        $this->assertSame('Diajukan', $entry->fresh()->status, 'No new status is introduced.');
    }

    public function test_return_requires_a_note_and_notifies_the_operator(): void
    {
        $entry = $this->submitted();
        $verifier = $this->asVerifier();

        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Dikembalikan'])
            ->assertStatus(422)->assertJsonValidationErrors(['notes' => 'Catatan/alasan pengembalian wajib diisi.']);
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Dikembalikan', 'notes' => 'ok'])
            ->assertStatus(422)->assertJsonValidationErrors(['notes' => 'minimal 5 karakter']);

        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Dikembalikan', 'notes' => 'Lengkapi rincian pengawasan.'])
            ->assertOk()->assertJsonPath('data.status', 'Dikembalikan');

        $fresh = $entry->fresh();
        $this->assertSame($verifier->id, $fresh->verified_by);
        $this->assertSame('Lengkapi rincian pengawasan.', $fresh->catatan_verifikator);
        $this->assertDatabaseHas('notifications', ['user_id' => $entry->created_by, 'title' => 'Pengajuan dikembalikan', 'record_id' => (string) $entry->id]);
        $log = ActivityLog::where('action', 'Kembalikan Data')->where('record_id', (string) $entry->id)->firstOrFail();
        $this->assertSame('Lengkapi rincian pengawasan.', $log->notes);
        $this->assertSame('Dikembalikan', $log->new_values['status']);

        // The operator fixes and resubmits; the entry is back in the queue with a fresh review state.
        Sanctum::actingAs($this->user('operator'));
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertOk()->assertJsonPath('data.status', 'Diajukan');
        $this->assertNull($entry->fresh()->review_started_at);
    }

    public function test_approval_records_verifier_time_and_notifies(): void
    {
        $entry = $this->submitted();
        $verifier = $this->asVerifier();

        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Disetujui'])
            ->assertOk()->assertJsonPath('data.status', 'Disetujui');

        $fresh = $entry->fresh();
        $this->assertSame($verifier->id, $fresh->verified_by);
        $this->assertNotNull($fresh->verified_at);
        $this->assertSame(1, VerificationHistory::where('budget_entry_id', $entry->id)->where('decision', 'Disetujui')->count());
        $this->assertDatabaseHas('notifications', ['user_id' => $entry->created_by, 'title' => 'Pengajuan disetujui']);
        $this->assertSame($verifier->id, ActivityLog::where('action', 'Setujui Verifikasi')->firstOrFail()->new_values['verified_by']);
    }

    public function test_double_submission_and_double_approval_are_rejected(): void
    {
        $entry = $this->submitted();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertStatus(409);

        $this->asVerifier();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Disetujui'])->assertOk();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Disetujui'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Pengajuan ini sudah diputus (Disetujui) oleh '.rtrim($this->user('verifikator')->name, '.').'.');
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Dikembalikan', 'notes' => 'Ganti keputusan'])->assertStatus(409);

        $this->assertSame(1, VerificationHistory::where('budget_entry_id', $entry->id)->count());
    }

    public function test_only_verifiers_can_review_or_decide(): void
    {
        $entry = $this->submitted();

        foreach (['operator', 'admin', 'kepala.badan'] as $username) {
            Sanctum::actingAs($this->user($username));
            $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Disetujui'])->assertForbidden();
            $this->postJson("/api/v1/budget-entries/{$entry->id}/start-review")->assertForbidden();
            $this->getJson("/api/v1/budget-entries/{$entry->id}/verification-check")->assertForbidden();
        }

        $this->asVerifier();
        $this->putJson("/api/v1/budget-entries/{$entry->id}", ['tahun' => '2026'])->assertForbidden();
        $this->postJson('/api/v1/budget-entries', [])->assertForbidden();

        $this->assertSame('Diajukan', $entry->fresh()->status);
    }

    public function test_approved_entry_is_protected(): void
    {
        $entry = $this->submitted();
        $this->asVerifier();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Disetujui'])->assertOk();

        Sanctum::actingAs($this->user('operator'));
        $this->putJson("/api/v1/budget-entries/{$entry->id}", ['tahun' => '2026'])->assertStatus(422);
        $this->deleteJson("/api/v1/budget-entries/{$entry->id}")->assertStatus(422);
        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")->assertStatus(422);

        $this->asVerifier();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/start-review")->assertStatus(422);
        $this->assertSame('Disetujui', $entry->fresh()->status);
    }

    public function test_approval_is_blocked_when_rincian_no_longer_matches_the_pagu(): void
    {
        $entry = $this->submitted();
        BudgetEntry::whereKey($entry->id)->update(['rapbd_subkegiatan' => 1]); // tampered value

        $this->asVerifier();
        $this->getJson("/api/v1/budget-entries/{$entry->id}/verification-check")
            ->assertOk()->assertJsonPath('data.blocking.rapbd_subkegiatan.0', 'Pagu RAPBD Subkegiatan tidak sama dengan total rincian.');
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Disetujui'])
            ->assertStatus(422)->assertJsonValidationErrors(['rapbd_subkegiatan']);

        // Returning it for correction is still possible.
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Dikembalikan', 'notes' => 'Pagu tidak sesuai rincian.'])->assertOk();
    }

    public function test_notifications_and_verification_history_are_private_and_immutable(): void
    {
        $entry = $this->submitted();
        $this->asVerifier();
        $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", ['decision' => 'Dikembalikan', 'notes' => 'Perbaiki rincian.'])->assertOk();

        $operatorNotification = Notification::where('user_id', $entry->created_by)->latest('id')->firstOrFail();
        $this->getJson("/api/v1/notifications/{$operatorNotification->id}")->assertNotFound();
        $this->postJson("/api/v1/notifications/{$operatorNotification->id}/mark-read")->assertNotFound();
        $ids = collect($this->getJson('/api/v1/notifications?per_page=100')->json('data'))->pluck('user_id')->unique()->all();
        $this->assertSame([$this->user('verifikator')->id], $ids);

        $history = VerificationHistory::firstOrFail();
        $this->putJson("/api/v1/budget-entries/{$entry->id}/verification-histories", ['notes' => 'x'])->assertMethodNotAllowed();
        $this->deleteJson("/api/v1/budget-entries/{$entry->id}/verification-histories")->assertMethodNotAllowed();
        $this->assertSame('Perbaiki rincian.', $history->fresh()->notes);
    }
}
