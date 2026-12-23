<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleRestApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_create_user(): void
    {
        $admin = User::where('username', 'admin')->first();
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'Uji Coba Operator',
            'username' => 'uji.coba.operator',
            'email' => 'uji@trial.local',
            'password' => 'salahsatu',
            'role_id' => 'OPERATOR',
            'opd_id' => $admin->newQuery()->where('username', 'operator')->value('opd_id'),
            'status' => 'Aktif',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.username', 'uji.coba.operator');

        $this->assertDatabaseHas('users', [
            'username' => 'uji.coba.operator',
            'role_id' => 'OPERATOR',
        ]);
    }

    public function test_operator_cannot_create_user(): void
    {
        $operator = User::where('username', 'operator')->first();
        Sanctum::actingAs($operator);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'Uji',
            'username' => 'uji.operator',
            'email' => 'uji@operator.local',
            'password' => 'sandang',
            'role_id' => 'OPERATOR',
            'opd_id' => null,
            'status' => 'Aktif',
        ]);

        $response->assertStatus(403);
    }

    public function test_admin_can_read_activity_logs(): void
    {
        $admin = User::where('username', 'admin')->first();
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/activity-logs')
            ->assertStatus(200)
            ->assertJsonStructure([
                'current_page',
                'data',
                'per_page',
                'total',
            ]);
    }

    public function test_operator_cannot_read_activity_logs(): void
    {
        $operator = User::where('username', 'operator')->first();
        Sanctum::actingAs($operator);

        $this->getJson('/api/v1/activity-logs')
            ->assertStatus(403);
    }

    public function test_all_roles_can_read_notifications(): void
    {
        $tokens = [
            'admin' => User::where('username', 'admin')->first(),
            'operator' => User::where('username', 'operator')->first(),
            'verifikator' => User::where('username', 'verifikator')->first(),
            'pimpinan' => User::where('username', 'kepala.badan')->first(),
        ];

        foreach ($tokens as $key => $user) {
            Sanctum::actingAs($user);

            $response = $this->getJson('/api/v1/notifications');

            $this->assertSame(200, $response->getStatusCode(), "Failed for {$key}");
        }
    }

    public function test_admin_can_mark_notification_read(): void
    {
        $admin = User::where('username', 'admin')->first();
        Sanctum::actingAs($admin);

        $notification = Notification::create([
            'user_id' => $admin->id,
            'title' => 'Uji',
            'message' => 'Pesannya',
            'timestamp' => now(),
            'status_change' => 'info',
            'type' => 'info',
        ]);

        $response = $this->postJson("/api/v1/notifications/{$notification->id}/mark-read");

        $response->assertStatus(200)
            ->assertJsonPath('data.read_at', $notification->fresh()->read_at->format('Y-m-d\TH:i:s.u\Z'));
    }

    public function test_operator_cannot_mark_other_user_notification_read(): void
    {
        $operator = User::where('username', 'operator')->first();
        Sanctum::actingAs($operator);

        $admin = User::where('username', 'admin')->first();
        $notification = Notification::create([
            'user_id' => $admin->id,
            'title' => 'Uji',
            'message' => 'Pesannya',
            'timestamp' => now(),
            'status_change' => 'info',
            'type' => 'info',
        ]);

        $response = $this->postJson("/api/v1/notifications/{$notification->id}/mark-read");

        $response->assertStatus(404);
    }
}
