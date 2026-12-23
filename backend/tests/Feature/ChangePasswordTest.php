<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_skpd_operator_changes_own_password_and_other_sessions_end(): void
    {
        $user = User::where('username', 'op.dinkes')->firstOrFail();
        $user->createToken('other-device');
        $token = $user->createToken('current')->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/me/password', [
            'current_password' => 'Sipra#2026',
            'password' => 'SandiBaru#123',
            'password_confirmation' => 'SandiBaru#123',
        ])->assertOk();

        $this->assertTrue(Hash::check('SandiBaru#123', $user->fresh()->password));
        $this->assertSame(['current'], $user->tokens()->pluck('name')->all());
    }

    public function test_wrong_current_password_or_weak_new_password_is_rejected(): void
    {
        $user = User::where('username', 'op.dinkes')->firstOrFail();
        $token = $user->createToken('current')->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/me/password', [
            'current_password' => 'salah',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password', 'password']);

        $this->assertTrue(Hash::check('Sipra#2026', $user->fresh()->password));
    }
}
