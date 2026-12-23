<?php

namespace Tests\Feature;

use App\Models\Opd;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\OpdSeeder;
use Database\Seeders\SkpdOperatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Master SKPD 2026 (68 rows) and one operator account per SKPD.
 */
class SkpdMasterSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_all_skpd_with_one_active_operator_each(): void
    {
        $this->seed();

        $this->assertSame(68, Opd::count());
        $this->assertSame(68, Opd::distinct()->count('singkatan'));

        $operatorsPerSkpd = User::where('role_id', 'OPERATOR')->where('status', 'Aktif')
            ->selectRaw('opd_id, count(*) as total')->groupBy('opd_id')->pluck('total', 'opd_id');
        $this->assertCount(68, $operatorsPerSkpd);
        $this->assertSame([1], $operatorsPerSkpd->unique()->values()->all());

        // Dinas Pendidikan keeps its existing operator; no extra account is made for it.
        $disdik = Opd::where('kode', '1.01.0.00.0.00.01.0000')->firstOrFail();
        $this->assertSame('operator', User::where('opd_id', $disdik->id)->where('role_id', 'OPERATOR')->value('username'));

        $puskesmas = User::where('username', 'op.pkm.binuang')->firstOrFail();
        $this->assertSame('Puskesmas Binuang', $puskesmas->opd->nama);
        $this->assertTrue(Hash::check(SkpdOperatorSeeder::DEFAULT_PASSWORD, $puskesmas->password));
    }

    public function test_legacy_opd_codes_are_renamed_in_place_and_rerun_is_idempotent(): void
    {
        $legacy = Opd::create(['kode' => '2.16.0.00.0.00.01', 'nama' => 'Dinas Komunikasi dan Informatika', 'singkatan' => 'DISKOMINFO', 'status' => 'Aktif']);
        $program = Program::create(['kode' => '2.16.03', 'nama' => 'Program Uji', 'urusan' => 'Uji', 'opd_id' => $legacy->id, 'tahun' => '2026', 'status' => 'Aktif']);

        $this->seed(OpdSeeder::class);
        $this->seed(OpdSeeder::class);

        $this->assertSame(68, Opd::count());
        $this->assertSame('2.16.2.20.2.21.01.0000', $legacy->fresh()->kode);
        $this->assertSame($legacy->id, $program->fresh()->opd_id);
    }

    public function test_operator_seeder_rerun_does_not_create_or_reset_accounts(): void
    {
        $this->seed();
        $account = User::where('username', 'op.dinkes')->firstOrFail();
        $account->update(['password' => Hash::make('SudahDiganti#1')]);
        $usersBefore = User::count();

        $this->seed(SkpdOperatorSeeder::class);

        $this->assertSame($usersBefore, User::count());
        $this->assertTrue(Hash::check('SudahDiganti#1', $account->fresh()->password));
    }
}
