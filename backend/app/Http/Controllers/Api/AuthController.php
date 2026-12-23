<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'identifier' => 'required|string|max:255',
            'password' => 'required|string|max:255',
        ]);

        $clean = Str::lower(trim((string) $request->identifier));
        $throttleKey = 'login:'.sha1($clean.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'identifier' => ["Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik."],
            ])->status(429);
        }

        $user = User::where(function ($query) use ($clean) {
            $query->whereRaw('LOWER(email) = ?', [$clean])
                ->orWhereRaw('LOWER(username) = ?', [$clean]);
        })->first();

        if (! $user || ! Hash::check((string) $request->password, $user->password)) {
            RateLimiter::hit($throttleKey, 300);

            if ($user) {
                $this->logAuth($user, 'Login Gagal', "Percobaan masuk gagal untuk {$user->role_id}", 'warning');
            }

            throw ValidationException::withMessages([
                'identifier' => ['Email/username atau kata sandi salah.'],
            ]);
        }

        if ($user->status !== 'Aktif') {
            RateLimiter::hit($throttleKey, 300);
            $this->logAuth($user, 'Login Ditolak', 'Akun nonaktif mencoba masuk', 'warning');

            throw ValidationException::withMessages([
                'identifier' => ['Akun berstatus nonaktif. Hubungi Administrator sistem.'],
            ]);
        }

        RateLimiter::clear($throttleKey);

        $user->last_login_at = now();
        $user->save();

        $token = $user->createToken('auth-token')->plainTextToken;

        $this->logAuth($user, 'Login Sistem', "Pengguna masuk sebagai {$user->role_id}");

        return response()->json([
            'user' => $user->load(['role', 'opd']),
            'permissions' => $this->permissionsFor($user),
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token) {
            $token->delete();
        }

        $this->logAuth($user, 'Logout Sistem', "{$user->name} keluar dari sistem");

        return response()->json(['message' => 'Logout berhasil.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $user->load(['role', 'opd']),
            'permissions' => $this->permissionsFor($user),
        ]);
    }

    /**
     * The signed-in user edits their own identity. Role and SKPD stay with the Administrator.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'nip' => 'nullable|string|max:50',
            'current_password' => 'required|string|current_password:sanctum',
        ], [
            'name.required' => 'Nama wajib diisi.',
            'username.required' => 'Username wajib diisi.',
            'username.regex' => 'Username hanya boleh huruf, angka, titik, garis bawah, dan tanda hubung.',
            'username.unique' => 'Username sudah dipakai akun lain.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak benar.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini salah.',
        ]);

        unset($validated['current_password']);
        $user->fill($validated)->save();

        $changed = implode(', ', array_keys(array_diff_key($user->getChanges(), ['updated_at' => true])));
        $this->logAuth($user, 'Ubah Profil', "{$user->name} memperbarui profil".($changed === '' ? '' : " ({$changed})"));

        return response()->json(['user' => $user->load(['role', 'opd'])]);
    }

    /** The signed-in user changes their own password; other sessions are signed out. */
    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => 'required|string|current_password:sanctum',
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'different:current_password', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini salah.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.max' => 'Kata sandi baru maksimal 72 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
            'password.different' => 'Kata sandi baru harus berbeda dari yang lama.',
            'password.regex' => 'Kata sandi baru harus mengandung huruf dan angka.',
        ]);

        $user = $request->user();
        $user->forceFill(['password' => Hash::make($validated['password'])])->save();
        $currentToken = $user->currentAccessToken();

        if ($currentToken) {
            $user->tokens()->whereKeyNot($currentToken->getKey())->delete();
        } else {
            $user->tokens()->delete();
        }

        $this->logAuth($user, 'Ganti Kata Sandi', "{$user->name} mengganti kata sandi");

        return response()->json(['message' => 'Kata sandi berhasil diganti.']);
    }

    /**
     * Permission codes granted to the user's role.
     *
     * @return array<int, string>
     */
    protected function permissionsFor(User $user): array
    {
        return $user->role?->permissions()->pluck('permissions.id')->all() ?? [];
    }

    protected function logAuth(User $user, string $action, string $detail, string $severity = 'info'): void
    {
        ActivityLog::create([
            'timestamp' => now(),
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role_id,
            'action' => $action,
            'module' => 'Autentikasi',
            'detail' => $detail,
            'severity' => $severity,
            'category' => 'sistem',
        ]);
    }
}
