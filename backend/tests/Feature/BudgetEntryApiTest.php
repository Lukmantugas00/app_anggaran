<?php

namespace Tests\Feature;

use App\Models\BudgetEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BudgetEntryApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_operator_can_create_draft(): void
    {
        $user = User::where('username', 'operator')->first();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/budget-entries', [
            'tahun' => '2026',
            'opd_id' => $user->opd_id,
            'prioritas_nasional_id' => 1,
            'prioritas_provinsi_id' => 1,
            'prioritas_kabupaten_id' => 1,
            'program_id' => 1,
            'kegiatan_id' => 1,
            'subkegiatan_id' => 1,
            'kua_ppas_program' => 1000000,
            'kua_ppas_kegiatan' => 500000,
            'kua_ppas_subkegiatan' => 250000,
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('budget_entries', [
            'tahun' => '2026',
            'status' => 'Draft',
        ]);
    }

    public function test_operator_cannot_submit_non_draft(): void
    {
        $user = User::where('username', 'operator')->first();
        Sanctum::actingAs($user);

        $entry = BudgetEntry::create([
            'nomor_urut' => 1,
            'tahun' => '2026',
            'opd_id' => $user->opd_id,
            'prioritas_nasional_id' => 1,
            'prioritas_provinsi_id' => 1,
            'prioritas_kabupaten_id' => 1,
            'program_id' => 1,
            'kegiatan_id' => 1,
            'subkegiatan_id' => 1,
            'kua_ppas_program' => 1000000,
            'kua_ppas_kegiatan' => 500000,
            'kua_ppas_subkegiatan' => 250000,
            'status' => 'Diajukan',
            'created_by' => $user->id,
        ]);

        // Already submitted: rejected as a double submission.
        $response = $this->postJson("/api/v1/budget-entries/{$entry->id}/submit");

        $response->assertStatus(409);
    }

    public function test_verifikator_can_approve_submission(): void
    {
        $operator = User::where('username', 'operator')->first();
        $verifikator = User::where('username', 'verifikator')->first();
        Sanctum::actingAs($verifikator);

        $entry = BudgetEntry::create([
            'nomor_urut' => 1,
            'tahun' => '2026',
            'opd_id' => $operator->opd_id,
            'prioritas_nasional_id' => 1,
            'prioritas_provinsi_id' => 1,
            'prioritas_kabupaten_id' => 1,
            'program_id' => 1,
            'kegiatan_id' => 1,
            'subkegiatan_id' => 1,
            'kua_ppas_program' => 1000000,
            'kua_ppas_kegiatan' => 500000,
            'kua_ppas_subkegiatan' => 250000,
            'rapbd_program' => 1000000,
            'rapbd_kegiatan' => 500000,
            'rapbd_subkegiatan' => 250000,
            'status' => 'Diajukan',
            'created_by' => $operator->id,
        ]);
        // FASE 5: approval requires consistent rincian (total = RAPBD Subkegiatan).
        $entry->details()->create(['urutan' => 1, 'uraian' => 'Rincian', 'volume' => '1', 'satuan' => 'Paket', 'harga_satuan' => 250000, 'jumlah' => 250000]);

        $response = $this->postJson("/api/v1/budget-entries/{$entry->id}/verify", [
            'decision' => 'Disetujui',
            'notes' => 'Data sesuai.',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('budget_entries', [
            'id' => $entry->id,
            'status' => 'Disetujui',
        ]);
        $this->assertDatabaseHas('verification_histories', [
            'budget_entry_id' => $entry->id,
            'decision' => 'Disetujui',
        ]);
    }
}
