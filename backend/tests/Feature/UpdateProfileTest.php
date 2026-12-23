<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function operator(): User
    {
        $user = User::where('username', 'op.dinkes')->firstOrFail();
        $user->forceFill(['password' => 'rahasia-lama-1'])->save();

        return $user;
    }

    public function test_user_updates_own_profile_but_not_role_or_skpd(): void
    {
        $user = $this->operator();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/me/profile', [
            'name' => 'Nama Baru', 'username' => 'dinkes.baru', 'email' => 'baru@contoh.test', 'nip' => null,
            'current_password' => 'rahasia-lama-1', 'role_id' => 'ADMIN', 'opd_id' => null,
        ])->assertOk()->assertJsonPath('user.name', 'Nama Baru');

        $fresh = $user->fresh();
        $this->assertSame('dinkes.baru', $fresh->username);
        $this->assertSame('OPERATOR', $fresh->role_id);
        $this->assertSame($user->opd_id, $fresh->opd_id);
    }

    public function test_wrong_password_and_taken_username_are_rejected(): void
    {

        $operator = $this->operator();
        Sanctum::actingAs($operator);
        $takenUsername = User::whereKeyNot($operator->id)->value('username');

        $this->putJson('/api/v1/me/profile', [
            'name' => 'X', 'username' => $takenUsername, 'email' => 'x@contoh.test', 'current_password' => 'salah',
        ])->assertUnprocessable()->assertJsonValidationErrors(['username', 'current_password']);
    }
}
