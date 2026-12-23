<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Permission catalogue, aligned with the guarded groups in routes/api.php.
     *
     * @var array<int, array{id: string, name: string, module: string}>
     */
    public const PERMISSIONS = [
        ['id' => 'dashboard.view', 'name' => 'Melihat dashboard', 'module' => 'dashboard'],
        ['id' => 'master.view', 'name' => 'Melihat data master', 'module' => 'master'],
        ['id' => 'master.manage', 'name' => 'Mengelola data master', 'module' => 'master'],
        ['id' => 'budget.view', 'name' => 'Melihat data anggaran', 'module' => 'budget'],
        ['id' => 'budget.create', 'name' => 'Membuat data anggaran', 'module' => 'budget'],
        ['id' => 'budget.update', 'name' => 'Mengubah data anggaran', 'module' => 'budget'],
        ['id' => 'budget.delete', 'name' => 'Menghapus data anggaran', 'module' => 'budget'],
        ['id' => 'budget.submit', 'name' => 'Mengajukan data anggaran', 'module' => 'budget'],
        ['id' => 'budget.import', 'name' => 'Impor data anggaran dari Excel', 'module' => 'budget'],
        ['id' => 'budget.verify', 'name' => 'Memverifikasi data anggaran', 'module' => 'verification'],
        ['id' => 'verification.history.view', 'name' => 'Melihat riwayat verifikasi', 'module' => 'verification'],
        ['id' => 'rekap.view', 'name' => 'Melihat rekapitulasi', 'module' => 'report'],
        ['id' => 'report.view', 'name' => 'Melihat dan mengunduh laporan', 'module' => 'report'],
        ['id' => 'notification.view', 'name' => 'Melihat notifikasi sendiri', 'module' => 'notification'],
        ['id' => 'activity_log.view', 'name' => 'Melihat log aktivitas', 'module' => 'setting'],
        ['id' => 'user.manage', 'name' => 'Mengelola pengguna', 'module' => 'setting'],
        ['id' => 'setting.manage', 'name' => 'Mengelola pengaturan aplikasi', 'module' => 'setting'],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::updateOrCreate(['id' => $permission['id']], $permission);
        }
    }
}
