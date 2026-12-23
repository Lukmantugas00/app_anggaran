<?php

namespace Database\Seeders;

use App\Models\Opd;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $opdDikbud = Opd::where('kode', '1.01.0.00.0.00.01.0000')->first()->id;
        $opdBpkad = Opd::where('kode', '5.02.0.00.0.00.01.0000')->first()->id;

        $users = [
            [
                'name' => 'Drs. Hendra Wijaya, M.Si.',
                'username' => 'admin',
                'email' => 'admin@pemda.go.id',
                'nip' => '19780412 200312 1 004',
                'password' => Hash::make('Sipra#2026'),
                'role_id' => 'ADMIN',
                'opd_id' => null,
                'status' => 'Aktif',
            ],
            [
                'name' => 'Rina Kusumawati, S.E.',
                'username' => 'operator',
                'email' => 'operator@pemda.go.id',
                'nip' => '19890721 201503 2 007',
                'password' => Hash::make('Sipra#2026'),
                'role_id' => 'OPERATOR',
                'opd_id' => $opdDikbud,
                'status' => 'Aktif',
            ],
            [
                'name' => 'Ahmad Fauzi, S.Ak., M.M.',
                'username' => 'verifikator',
                'email' => 'verifikator@pemda.go.id',
                'nip' => '19821103 200801 1 009',
                'password' => Hash::make('Sipra#2026'),
                'role_id' => 'VERIFIKATOR',
                'opd_id' => $opdBpkad,
                'status' => 'Aktif',
            ],
            [
                'name' => 'Ir. H. Suryadi Pratama, M.T.',
                'username' => 'kepala.badan',
                'email' => 'pimpinan@pemda.go.id',
                'nip' => '19710218 199803 1 002',
                'password' => Hash::make('Sipra#2026'),
                'role_id' => 'PIMPINAN',
                'opd_id' => $opdBpkad,
                'status' => 'Aktif',
            ],
        ];

        foreach ($users as $user) {
            // Keyed by email so renaming a username updates the existing account.
            User::updateOrCreate(['email' => $user['email']], $user);
        }
    }
}
