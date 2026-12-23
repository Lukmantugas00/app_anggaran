<?php

namespace Tests\Feature;

use App\Models\BudgetEntry;
use App\Models\Indikator;
use App\Models\Notification;
use App\Models\Opd;
use App\Models\Program;
use App\Models\Subkegiatan;
use App\Models\SubmissionPeriod;
use App\Models\User;
use Database\Seeders\MasterCodeRenumberSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IntegrationApiTest extends TestCase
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
     * @return array<string, mixed>
     */
    protected function entryPayload(array $overrides = []): array
    {
        return [
            'tahun' => '2026',
            'opd_id' => $this->user('operator')->opd_id,
            'prioritas_nasional_id' => 1,
            'prioritas_provinsi_id' => 1,
            'prioritas_kabupaten_id' => 1,
            'program_id' => 1,
            'kegiatan_id' => 1,
            'subkegiatan_id' => 1,
            'kua_ppas_program' => 1000000,
            'kua_ppas_kegiatan' => 500000,
            'kua_ppas_subkegiatan' => 250000,
            'rapbd_program' => 1100000,
            'rapbd_kegiatan' => 550000,
            'rapbd_subkegiatan' => 275000,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeEntry(array $overrides = []): BudgetEntry
    {
        $operator = $this->user('operator');

        return BudgetEntry::create([
            ...$this->entryPayload(),
            'nomor_urut' => (int) BudgetEntry::max('nomor_urut') + 1,
            'status' => 'Draft',
            'created_by' => $operator->id,
            ...$overrides,
        ]);
    }

    public function test_login_returns_token_and_role_permissions(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'identifier' => 'verifikator@pemda.go.id',
            'password' => 'Sipra#2026',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.role.id', 'VERIFIKATOR')
            ->assertJsonStructure(['token', 'permissions']);

        $this->assertContains('budget.verify', $response->json('permissions'));
        $this->assertNotContains('budget.create', $response->json('permissions'));
    }

    public function test_login_rejects_wrong_password_with_validation_error(): void
    {
        $this->postJson('/api/v1/login', ['identifier' => 'admin', 'password' => 'salah'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('identifier');
    }

    public function test_me_requires_token_and_returns_permissions(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();

        Sanctum::actingAs($this->user('admin'));

        $response = $this->getJson('/api/v1/me')->assertOk();
        $this->assertContains('master.manage', $response->json('permissions'));
    }

    public function test_operator_cannot_create_entry_for_another_opd(): void
    {
        Sanctum::actingAs($this->user('operator'));
        $otherOpd = Opd::where('id', '!=', $this->user('operator')->opd_id)->firstOrFail();

        $this->postJson('/api/v1/budget-entries', $this->entryPayload(['opd_id' => $otherOpd->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['opd_id' => 'SKPD harus sesuai penugasan akun Anda.']);
    }

    public function test_operator_cannot_see_or_change_entries_of_another_opd(): void
    {
        $otherOpd = Opd::where('id', '!=', $this->user('operator')->opd_id)->firstOrFail();
        $foreign = $this->makeEntry(['opd_id' => $otherOpd->id]);
        $own = $this->makeEntry();

        Sanctum::actingAs($this->user('operator'));

        $ids = collect($this->getJson('/api/v1/budget-entries?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($own->id));
        $this->assertFalse($ids->contains($foreign->id));

        $this->getJson("/api/v1/budget-entries/{$foreign->id}")->assertNotFound();
        $this->putJson("/api/v1/budget-entries/{$foreign->id}", $this->entryPayload())->assertNotFound();
        $this->postJson("/api/v1/budget-entries/{$foreign->id}/submit")->assertNotFound();
        $this->deleteJson("/api/v1/budget-entries/{$foreign->id}")->assertNotFound();
    }

    public function test_operator_without_opd_sees_no_entries(): void
    {
        $this->makeEntry();
        $operator = $this->user('operator');
        $operator->forceFill(['opd_id' => null])->save();

        Sanctum::actingAs($operator);

        $this->getJson('/api/v1/budget-entries')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_submit_requires_rincian(): void
    {
        $entry = $this->makeEntry();
        Sanctum::actingAs($this->user('operator'));

        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors('details');
    }

    public function test_returned_entry_can_be_edited_and_resubmitted_and_verifiers_are_notified(): void
    {
        SubmissionPeriod::create([
            'tahap' => 'Uji', 'status' => 'Dibuka', 'keterangan' => null,
            'mulai' => now('Asia/Jakarta')->subDay()->toDateString(),
            'selesai' => now('Asia/Jakarta')->addMonth()->toDateString(),
        ]);
        $entry = $this->makeEntry(['status' => 'Dikembalikan']);
        Sanctum::actingAs($this->user('operator'));

        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->entryPayload([
            'catatan_operator' => 'Diperbaiki',
            'indikator_program_id' => Indikator::where('kode', '1.01.02.1')->value('id'),
            'indikator_kegiatan_id' => Indikator::where('kode', '1.01.02.2.01.1')->value('id'),
            'indikator_subkegiatan_id' => Indikator::where('kode', '1.01.02.2.01.0006.1')->value('id'),
            'details' => [['uraian' => 'Rehab ruang kelas', 'volume' => '1', 'satuan' => 'Paket', 'harga_satuan' => 275000]],
        ]))->assertOk()->assertJsonPath('data.rapbd_subkegiatan', 275000);

        $this->postJson("/api/v1/budget-entries/{$entry->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'Diajukan');

        $this->assertTrue(Notification::where('user_id', $this->user('verifikator')->id)
            ->where('record_id', (string) $entry->id)
            ->exists());
    }

    public function test_entry_under_review_cannot_be_edited(): void
    {
        $entry = $this->makeEntry(['status' => 'Diajukan']);
        Sanctum::actingAs($this->user('operator'));

        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->entryPayload())->assertStatus(422);
    }

    public function test_operator_cannot_overwrite_verifier_notes(): void
    {
        $entry = $this->makeEntry(['catatan_verifikator' => 'Catatan asli']);
        Sanctum::actingAs($this->user('operator'));

        $this->putJson("/api/v1/budget-entries/{$entry->id}", $this->entryPayload(['catatan_verifikator' => 'Diubah']))
            ->assertOk();

        $this->assertSame('Catatan asli', $entry->fresh()->catatan_verifikator);
    }

    public function test_dashboard_summary_counts_by_status_and_scopes_operator(): void
    {
        $otherOpd = Opd::where('id', '!=', $this->user('operator')->opd_id)->firstOrFail();
        $this->makeEntry(['status' => 'Draft']);
        $this->makeEntry(['status' => 'Diajukan']);
        $this->makeEntry(['status' => 'Disetujui', 'opd_id' => $otherOpd->id]);

        Sanctum::actingAs($this->user('kepala.badan'));
        // FASE 6: nominal follows the status filter (default Disetujui); "semua" sums every status.
        $this->getJson('/api/v1/dashboard/summary?tahun=2026&status=semua')
            ->assertOk()
            ->assertJsonPath('data.total_entries', 3)
            ->assertJsonPath('data.draft', 1)
            ->assertJsonPath('data.menunggu_verifikasi', 1)
            ->assertJsonPath('data.disetujui', 1)
            ->assertJsonPath('data.total_pengajuan', 2)
            ->assertJsonPath('data.nominal.kua_ppas_subkegiatan', 750000)
            // Same program on all three entries: program pagu counted once, not three times.
            ->assertJsonPath('data.nominal.kua_ppas_program', 1000000)
            ->assertJsonPath('data.lengkap', 3)
            ->assertJsonPath('data.per_prioritas_nasional.0.kua_ppas_subkegiatan', 750000);

        Sanctum::actingAs($this->user('operator'));
        $this->getJson('/api/v1/dashboard/summary?tahun=2026')
            ->assertOk()
            ->assertJsonPath('data.total_entries', 2)
            ->assertJsonPath('data.disetujui', 0);
    }

    public function test_settings_are_readable_by_all_and_writable_by_admin_only(): void
    {
        Sanctum::actingAs($this->user('operator'));
        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.fiscal_year', '2026')
            ->assertJsonPath('data.opd_enabled', true);
        $this->putJson('/api/v1/settings', ['app_name' => 'X'])->assertForbidden();

        Sanctum::actingAs($this->user('admin'));
        $this->putJson('/api/v1/settings', ['app_name' => 'SIPPAD', 'auto_save_draft' => false])
            ->assertOk()
            ->assertJsonPath('data.app_name', 'SIPPAD')
            ->assertJsonPath('data.auto_save_draft', false);
    }

    public function test_admin_can_add_skpd_without_typing_a_code(): void
    {
        Sanctum::actingAs(User::where('username', 'admin')->firstOrFail());

        $this->postJson('/api/v1/master/opds', ['nama' => 'SKPD Baru A', 'status' => 'Aktif'])
            ->assertCreated()->assertJsonPath('data.kode', 'SKPD-001');
        $second = $this->postJson('/api/v1/master/opds', ['nama' => 'SKPD Baru B', 'status' => 'Aktif'])
            ->assertCreated()->assertJsonPath('data.kode', 'SKPD-002');

        $this->putJson('/api/v1/master/opds/'.$second->json('data.id'), ['nama' => 'SKPD Baru C', 'status' => 'Aktif'])
            ->assertOk()->assertJsonPath('data.kode', 'SKPD-002');
    }

    public function test_program_code_is_generated_and_old_codes_can_be_renumbered(): void
    {
        Sanctum::actingAs(User::where('username', 'admin')->firstOrFail());

        $this->postJson('/api/v1/master/programs', ['nama' => 'Program Otomatis', 'tahun' => '2026', 'status' => 'Aktif'])
            ->assertCreated()->assertJsonPath('data.kode', 'PRG-0001');

        Storage::fake('local');
        $this->seed(MasterCodeRenumberSeeder::class);
        $this->seed(MasterCodeRenumberSeeder::class);

        $this->assertSame(0, Program::where('kode', 'not like', 'PRG-%')->count());
        $this->assertSame(Program::count(), Program::distinct()->count('kode'));
        $this->assertSame(0, Subkegiatan::where('kode', 'not like', 'SUB-%')->count());
    }

    public function test_admin_can_update_opd_without_changing_its_code(): void
    {
        Sanctum::actingAs($this->user('admin'));
        $opd = Opd::firstOrFail();

        $this->putJson("/api/v1/master/opds/{$opd->id}", [
            'kode' => $opd->kode,
            'nama' => 'Nama Baru',
            'status' => 'Aktif',
        ])->assertOk()->assertJsonPath('data.nama', 'Nama Baru');

        $this->assertDatabaseHas('activity_logs', ['module' => 'Master Data', 'action' => 'Ubah SKPD']);
    }

    public function test_master_data_in_use_cannot_be_deleted_and_delete_is_soft(): void
    {
        Sanctum::actingAs($this->user('admin'));

        $usedProgram = Program::has('kegiatans')->firstOrFail();
        $this->deleteJson("/api/v1/master/programs/{$usedProgram->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Program tidak dapat dihapus karena masih digunakan oleh Kegiatan.');

        $unusedOpd = Opd::create(['kode' => '9.99.TEST', 'nama' => 'SKPD Uji', 'status' => 'Aktif']);
        $this->deleteJson("/api/v1/master/opds/{$unusedOpd->id}")->assertOk();
        $this->assertSoftDeleted('opds', ['id' => $unusedOpd->id]);
    }

    public function test_admin_cannot_delete_own_account_and_operator_needs_opd(): void
    {
        $admin = $this->user('admin');
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/v1/users/{$admin->id}")->assertStatus(422);

        $this->postJson('/api/v1/users', [
            'name' => 'Operator Tanpa SKPD',
            'username' => 'op.tanpa.opd',
            'email' => 'op@tanpa.opd',
            'password' => 'rahasia123',
            'role_id' => 'OPERATOR',
            'status' => 'Aktif',
        ])->assertStatus(422)->assertJsonValidationErrors('opd_id');
    }

    public function test_validation_messages_are_in_indonesian(): void
    {
        Sanctum::actingAs($this->user('admin'));

        $this->postJson('/api/v1/users', ['email' => 'bukan-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'name' => 'Nama lengkap wajib diisi.',
                'email' => 'Email harus berupa alamat email yang valid.',
                'password' => 'Kata sandi wajib diisi.',
            ]);
    }

    public function test_roles_endpoint_is_admin_only(): void
    {
        Sanctum::actingAs($this->user('operator'));
        $this->getJson('/api/v1/roles')->assertForbidden();

        Sanctum::actingAs($this->user('admin'));
        $response = $this->getJson('/api/v1/roles')->assertOk();
        $operator = collect($response->json('data'))->firstWhere('id', 'OPERATOR');
        $this->assertContains('budget.create', $operator['permissions']);
    }
}
