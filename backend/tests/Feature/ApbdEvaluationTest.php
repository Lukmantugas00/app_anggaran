<?php

namespace Tests\Feature;

use App\Models\PrioritasKabupaten;
use App\Models\PrioritasNasional;
use App\Models\User;
use Database\Seeders\Apbd2027Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApbdEvaluationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(Apbd2027Seeder::class);
        $this->seed(Apbd2027Seeder::class);
    }

    private function as(string $username): void
    {
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    public function test_2027_priorities_are_added_without_touching_2026(): void
    {
        $this->assertSame(8, PrioritasNasional::where('tahun', '2027')->count());
        $this->assertSame(7, PrioritasKabupaten::where('tahun', '2027')->whereNull('prioritas_provinsi_id')->count());
        $this->assertSame(4, PrioritasNasional::where('tahun', '2026')->count());
    }

    public function test_admin_reads_and_saves_the_evaluation(): void
    {
        $this->as('admin');

        $data = $this->getJson('/api/v1/evaluation?tahun=2027')->assertOk()
            ->assertJsonPath('data.total_belanja', 1825110735708)
            ->assertJsonCount(8, 'data.prioritas.nasional')
            ->assertJsonCount(10, 'data.tahapan')
            ->json('data');
        $first = $data['prioritas']['nasional'][0];

        $this->putJson('/api/v1/evaluation', [
            'tahun' => '2027',
            'total_belanja' => 1000,
            'pagu_prioritas' => ["nasional:{$first['id']}" => 250],
            'kesesuaian' => ['rkpd_program' => 5],
            'tahapan' => [['uraian' => 'Tahap A', 'tanggal' => '2026-07-01', 'nomor' => '12/2026', 'status' => 'Sesuai']],
        ])->assertOk()
            ->assertJsonPath('data.prioritas.nasional.0.pagu_isian', 250)
            ->assertJsonPath('data.tahapan.0.status', 'Sesuai');
    }

    public function test_operator_cannot_open_and_pimpinan_cannot_change(): void
    {
        $this->as('operator');
        $this->getJson('/api/v1/evaluation?tahun=2027')->assertForbidden();

        $this->as('kepala.badan');
        $this->getJson('/api/v1/evaluation?tahun=2027')->assertOk();
        $this->putJson('/api/v1/evaluation', ['tahun' => '2027', 'pagu_prioritas' => [], 'kesesuaian' => [], 'tahapan' => []])->assertForbidden();
    }
}
