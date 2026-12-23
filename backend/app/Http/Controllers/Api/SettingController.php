<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    /**
     * Allowed setting keys and their validation rules.
     *
     * @var array<string, string>
     */
    protected const RULES = [
        'app_name' => 'sometimes|string|max:255',
        'app_subtitle' => 'sometimes|string|max:255',
        'instansi_name' => 'sometimes|string|max:255',
        'fiscal_year' => 'sometimes|string|size:4',
        'opd_enabled' => 'sometimes|boolean',
        'budget_aggregation_rule' => 'sometimes|in:terpisah_konfirmasi,subkegiatan_saja',
        'require_change_note_on_diff' => 'sometimes|boolean',
        'auto_save_draft' => 'sometimes|boolean',
    ];

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->allSettings()]);
    }

    /**
     * Identity shown on the login page, before anyone is signed in.
     */
    public function identity(): JsonResponse
    {
        return response()->json(['data' => array_intersect_key(
            $this->allSettings(),
            array_flip(['app_name', 'app_subtitle', 'instansi_name', 'fiscal_year']),
        )]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate(self::RULES);

        foreach ($validated as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        $user = $request->user();
        ActivityLog::create([
            'timestamp' => now(),
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role_id,
            'action' => 'Perubahan Konfigurasi',
            'module' => 'Pengaturan',
            'detail' => 'Memperbarui: '.implode(', ', array_keys($validated)),
            'severity' => 'info',
            'category' => 'modifikasi',
            'record_label' => 'Konfigurasi Sistem',
            'target_route' => 'pengaturan-konfigurasi',
        ]);

        return response()->json(['data' => $this->allSettings()]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function allSettings(): array
    {
        return Setting::whereIn('key', array_keys(self::RULES))
            ->get()
            ->mapWithKeys(fn (Setting $setting) => [$setting->key => $setting->value])
            ->all();
    }
}
