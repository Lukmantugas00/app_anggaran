<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            ['id' => 'ADMIN', 'name' => 'Administrator', 'description' => 'Akses seluruh pengaturan dan data.'],
            ['id' => 'OPERATOR', 'name' => 'Operator OPD', 'description' => 'Mengelola data anggaran OPD yang ditugaskan.'],
            ['id' => 'VERIFIKATOR', 'name' => 'Verifikator TAPD', 'description' => 'Memeriksa dan memproses pengajuan sesuai kewenangan.'],
            ['id' => 'PIMPINAN', 'name' => 'Kepala Badan', 'description' => 'Akses dashboard dan laporan secara read-only.'],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['id' => $role['id']], $role);
        }
    }
}
