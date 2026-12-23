<?php

namespace Database\Seeders;

use App\Models\Opd;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Creates one Operator account per active SKPD that has no active operator yet.
 *
 * Username: "op." + singkatan (e.g. op.dinkes, op.pkm.binuang). Existing accounts are never
 * modified, so re-running does not reset passwords. Dummy test accounts do not count.
 * Outside local/testing the initial password must come from SKPD_OPERATOR_PASSWORD.
 */
class SkpdOperatorSeeder extends Seeder
{
    public const DEFAULT_PASSWORD = 'Sipra#2026';

    public function run(): void
    {
        $passwordHash = Hash::make($this->initialPassword());

        $skpdWithOperator = User::query()
            ->where('role_id', 'OPERATOR')
            ->where('status', 'Aktif')
            ->whereNotNull('opd_id')
            ->where('email', 'not like', '%@dummy.test')
            ->pluck('opd_id')
            ->all();

        $created = 0;

        Opd::query()
            ->where('status', 'Aktif')
            ->whereNotIn('id', $skpdWithOperator)
            ->orderBy('kode')
            ->each(function (Opd $skpd) use ($passwordHash, &$created): void {
                $username = $this->usernameFor($skpd);

                $user = User::query()->firstOrCreate(
                    ['username' => $username],
                    [
                        'name' => 'Operator '.$skpd->nama,
                        'email' => $username.'@pemda.go.id',
                        'password' => $passwordHash,
                        'role_id' => 'OPERATOR',
                        'opd_id' => $skpd->id,
                        'status' => 'Aktif',
                    ],
                );

                if ($user->wasRecentlyCreated) {
                    $created++;
                }
            });

        $this->command?->info("Akun operator SKPD baru: {$created}.");
    }

    public function usernameFor(Opd $skpd): string
    {
        $base = $skpd->singkatan ?: $skpd->kode;

        return 'op.'.Str::of($base)->lower()->replaceMatches('/[^a-z0-9]+/', '.')->trim('.');
    }

    private function initialPassword(): string
    {
        $password = env('SKPD_OPERATOR_PASSWORD');

        if (is_string($password) && $password !== '') {
            return $password;
        }

        if (app()->environment('local', 'testing')) {
            return self::DEFAULT_PASSWORD;
        }

        throw new RuntimeException('Set SKPD_OPERATOR_PASSWORD sebelum membuat akun operator SKPD di luar local/testing.');
    }
}
