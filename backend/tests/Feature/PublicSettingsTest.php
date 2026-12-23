<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_read_only_the_identity_settings(): void
    {
        Setting::create(['key' => 'instansi_name', 'value' => 'Pemerintah Kabupaten Contoh']);
        Setting::create(['key' => 'require_change_note_on_diff', 'value' => true]);

        $this->getJson('/api/v1/settings/public')
            ->assertOk()
            ->assertExactJson(['data' => ['instansi_name' => 'Pemerintah Kabupaten Contoh']]);
    }
}
