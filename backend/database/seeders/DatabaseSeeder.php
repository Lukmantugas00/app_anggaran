<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            RolePermissionSeeder::class,
            OpdSeeder::class,
            TahunAnggaranSeeder::class,
            PrioritasSeeder::class,
            SettingSeeder::class,
            UserSeeder::class,
            SkpdOperatorSeeder::class,
            ProgramSeeder::class,
            KegiatanSeeder::class,
            SubkegiatanSeeder::class,
            IndikatorSeeder::class,
            SubmissionPeriodSeeder::class,
        ]);
    }
}
