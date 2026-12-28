<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'app_name', 'value' => '[ NAMA APLIKASI ]'],
            ['key' => 'app_subtitle', 'value' => 'Sistem Informasi Prioritas Pembangunan dan Perubahan Anggaran Daerah'],
            ['key' => 'instansi_name', 'value' => 'Pemerintah Daerah Kabupaten, Bappeda & BPKAD'],
            ['key' => 'fiscal_year', 'value' => '2026'],
            ['key' => 'opd_enabled', 'value' => true],
            ['key' => 'budget_aggregation_rule', 'value' => 'terpisah_konfirmasi'],
            ['key' => 'require_change_note_on_diff', 'value' => true],
            ['key' => 'auto_save_draft', 'value' => true],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
