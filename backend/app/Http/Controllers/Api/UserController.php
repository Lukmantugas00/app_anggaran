<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BudgetEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::with(['role', 'opd']);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($role = $request->query('role')) {
            $query->where('role_id', $role);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = (int) $request->query('per_page', 15);
        $perPage = min($perPage, 100);

        $items = $query->latest('id')->paginate($perPage);

        return response()->json($items);
    }

    public function show(int $id): JsonResponse
    {
        $item = User::with(['role', 'opd'])->findOrFail($id);

        return response()->json(['data' => $item]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users,username',
            'email' => 'required|email|max:255|unique:users,email',
            'nip' => 'nullable|string|max:50',
            'password' => ['required', 'string', 'min:8', 'max:72', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
            'role_id' => 'required|exists:roles,id',
            'opd_id' => 'nullable|required_if:role_id,OPERATOR|exists:opds,id',
            'status' => 'required|in:Aktif,Nonaktif',
        ], [
            'opd_id.required_if' => 'Operator wajib ditugaskan ke satu SKPD.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 72 karakter.',
            'password.regex' => 'Kata sandi harus mengandung huruf dan angka.',
        ]);

        $validated['password'] = Hash::make($validated['password']);

        $item = User::create($validated);

        $this->logActivity($request, 'Tambah Pengguna', $item, 'success');

        return response()->json(['data' => $item->load(['role', 'opd'])], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = User::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'username' => 'sometimes|string|max:255|unique:users,username,'.$id,
            'email' => 'sometimes|email|max:255|unique:users,email,'.$id,
            'nip' => 'nullable|string|max:50',
            'password' => ['nullable', 'string', 'min:8', 'max:72', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
            'role_id' => 'sometimes|exists:roles,id',
            'opd_id' => 'nullable|exists:opds,id',
            'status' => 'sometimes|in:Aktif,Nonaktif',
        ], [
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 72 karakter.',
            'password.regex' => 'Kata sandi harus mengandung huruf dan angka.',
        ]);

        $nextRole = $validated['role_id'] ?? $item->role_id;
        $nextOpd = array_key_exists('opd_id', $validated) ? $validated['opd_id'] : $item->opd_id;

        if ($nextRole === 'OPERATOR' && ! $nextOpd) {
            throw ValidationException::withMessages(['opd_id' => ['Operator wajib ditugaskan ke satu SKPD.']]);
        }

        if ($item->is($request->user()) && (($validated['status'] ?? $item->status) !== 'Aktif' || $nextRole !== $item->role_id)) {
            throw ValidationException::withMessages([
                'status' => ['Anda tidak dapat menonaktifkan atau mengubah role akun sendiri.'],
            ]);
        }

        if (empty($validated['password'])) {
            unset($validated['password']);
        } else {
            $validated['password'] = Hash::make($validated['password']);
        }

        $item->update($validated);

        if ($item->status !== 'Aktif') {
            $item->tokens()->delete();
        }

        $this->logActivity($request, 'Ubah Pengguna', $item, 'info');

        return response()->json(['data' => $item->fresh()->load(['role', 'opd'])]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $item = User::findOrFail($id);

        if ($item->is($request->user())) {
            return response()->json(['message' => 'Anda tidak dapat menghapus akun sendiri.'], 422);
        }

        if (BudgetEntry::withTrashed()->where('created_by', $item->id)->exists()) {
            return response()->json([
                'message' => 'Pengguna memiliki data anggaran dan tidak dapat dihapus. Nonaktifkan akun sebagai gantinya.',
            ], 422);
        }

        $item->tokens()->delete();
        $item->delete();

        $this->logActivity($request, 'Hapus Pengguna', $item, 'warning');

        return response()->json(['message' => 'User berhasil dihapus.']);
    }

    protected function logActivity(Request $request, string $action, User $target, string $severity): void
    {
        $actor = $request->user();

        ActivityLog::create([
            'timestamp' => now(),
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'user_role' => $actor->role_id,
            'action' => $action,
            'module' => 'Pengaturan',
            'detail' => "{$target->name} ({$target->username})",
            'severity' => $severity,
            'category' => 'modifikasi',
            'record_id' => (string) $target->id,
            'record_label' => $target->name,
            'target_route' => 'pengaturan-pengguna',
        ]);
    }
}
