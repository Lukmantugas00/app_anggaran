<?php

namespace Tests\Feature;

use App\Models\Indikator;
use App\Models\Permission;
use App\Models\Program;
use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RolePermissionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_permissions_and_role_matrix(): void
    {
        $this->seed();

        $this->assertSame(count(PermissionSeeder::PERMISSIONS), Permission::count());

        foreach (RolePermissionSeeder::MATRIX as $roleId => $permissionIds) {
            $assignedPermissionIds = Role::findOrFail($roleId)->permissions()->pluck('id')->sort()->values()->all();

            $this->assertSame(collect($permissionIds)->sort()->values()->all(), $assignedPermissionIds);
        }
    }

    public function test_only_admin_can_manage_master_data_and_users(): void
    {
        $this->seed();

        $this->assertSame(['ADMIN'], Permission::findOrFail('master.manage')->roles()->pluck('id')->all());
        $this->assertSame(['ADMIN'], Permission::findOrFail('user.manage')->roles()->pluck('id')->all());
        $this->assertSame(['VERIFIKATOR'], Permission::findOrFail('budget.verify')->roles()->pluck('id')->all());
    }

    public function test_permission_seeders_are_idempotent(): void
    {
        $this->seed();
        $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);

        $this->assertSame(count(PermissionSeeder::PERMISSIONS), Permission::count());
        $this->assertCount(count(RolePermissionSeeder::MATRIX['ADMIN']), Role::findOrFail('ADMIN')->permissions);
    }

    public function test_every_seeded_indikator_references_its_parent_record(): void
    {
        $this->seed();

        $this->assertSame(0, Indikator::whereNull('referensi_id')->count());

        $programIndikator = Indikator::where('kode', '1.01.02.1')->firstOrFail();
        $this->assertSame(
            Program::where('kode', '1.01.02')->value('id'),
            $programIndikator->referensi_id
        );
    }

    public function test_session_and_password_reset_tables_exist(): void
    {
        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
    }
}
