import { describe, expect, it } from 'vitest';
import { canAccessRouteWith } from './permissions';
import { ActiveRoute } from '../types/budget';

// Permission sets as granted by backend RolePermissionSeeder::MATRIX.
const PIMPINAN = ['dashboard.view', 'master.view', 'budget.view', 'rekap.view', 'report.view', 'notification.view', 'activity_log.view'];
const ADMIN = ['dashboard.view', 'master.view', 'master.manage', 'budget.view', 'rekap.view', 'report.view', 'notification.view', 'activity_log.view', 'user.manage', 'setting.manage'];
const SETTINGS: ActiveRoute[] = ['pengaturan-pengguna', 'pengaturan-periode', 'pengaturan-log', 'pengaturan-konfigurasi'];

describe('settings tabs per role (audit A-1)', () => {
  it('lets Pimpinan open only the activity log', () => {
    expect(SETTINGS.filter((r) => canAccessRouteWith(r, PIMPINAN))).toEqual(['pengaturan-log']);
  });

  it('lets Admin open every settings page', () => {
    expect(SETTINGS.filter((r) => canAccessRouteWith(r, ADMIN))).toEqual(SETTINGS);
  });

  it('denies unknown routes by default', () => {
    expect(canAccessRouteWith('pengaturan-role' as ActiveRoute, ADMIN)).toBe(false);
  });
});

describe('verification section temporarily hidden', () => {
  it('blocks every verification route, even for roles holding the permission', () => {
    const VERIFIKATOR = ['budget.verify', 'budget.submit', 'user.manage'];
    const routes: ActiveRoute[] = ['verif-auto', 'verif-pengajuan', 'verif-menunggu', 'verif-dikembalikan', 'verif-disetujui'];
    expect(routes.filter((r) => canAccessRouteWith(r, VERIFIKATOR))).toEqual([]);
  });
});
