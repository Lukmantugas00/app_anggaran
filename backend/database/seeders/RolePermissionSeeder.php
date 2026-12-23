<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Role → permission matrix. Mirrors the role middleware groups in
     * routes/api.php, which remain the authoritative enforcement.
     *
     * @var array<string, array<int, string>>
     */
    public const MATRIX = [
        'ADMIN' => [
            'dashboard.view',
            'master.view',
            'master.manage',
            'budget.view',
            'rekap.view',
            'report.view',
            'notification.view',
            'activity_log.view',
            'user.manage',
            'setting.manage',
        ],
        'OPERATOR' => [
            'dashboard.view',
            'master.view',
            'budget.view',
            'budget.create',
            'budget.update',
            'budget.delete',
            'budget.submit',
            'budget.import',
            'rekap.view',
            'report.view',
            'notification.view',
        ],
        'VERIFIKATOR' => [
            'dashboard.view',
            'master.view',
            'budget.view',
            'budget.verify',
            'verification.history.view',
            'rekap.view',
            'report.view',
            'notification.view',
        ],
        'PIMPINAN' => [
            'dashboard.view',
            'master.view',
            'budget.view',
            'rekap.view',
            'report.view',
            'notification.view',
            'activity_log.view',
        ],
    ];

    public function run(): void
    {
        foreach (self::MATRIX as $roleId => $permissionIds) {
            Role::findOrFail($roleId)->permissions()->sync($permissionIds);
        }
    }
}
