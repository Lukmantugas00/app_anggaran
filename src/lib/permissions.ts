import { ActiveRoute, UserRole } from '../types/budget';

/**
 * Menu/route access derived from the permission codes the backend returns on
 * login and `/me` (see backend RolePermissionSeeder). A route is visible when
 * the user holds at least one of the listed permissions. The backend remains
 * the authority: hiding a menu is only a UX hint.
 */
const ROUTE_PERMISSIONS: Array<[(route: ActiveRoute) => boolean, string[]]> = [
  [(r) => r === 'dashboard', ['dashboard.view']],
  [(r) => r.startsWith('master-'), ['master.manage']],
  [(r) => r === 'data-input' || r === 'data-draft', ['budget.create']],
  [(r) => r === 'data-list', ['budget.view']],
  [(r) => r === 'data-import', ['budget.import']],
  [(r) => r === 'data-import-history', ['budget.import', 'user.manage']],
  [(r) => r === 'verif-auto' || r === 'verif-menunggu', ['budget.verify']],
  [
    (r) => r === 'verif-pengajuan' || r === 'verif-dikembalikan' || r === 'verif-disetujui',
    ['budget.verify', 'budget.submit', 'user.manage'],
  ],
  [(r) => r.startsWith('rekap-'), ['rekap.view']],
  // Lintas SKPD: hanya Admin dan Pimpinan.
  [(r) => r === 'laporan-evaluasi', ['activity_log.view']],
  [(r) => r.startsWith('laporan-'), ['report.view']],
  [(r) => r === 'pengaturan-pengguna', ['user.manage']],
  [(r) => r === 'pengaturan-periode' || r === 'pengaturan-konfigurasi', ['setting.manage']],
  [(r) => r === 'pengaturan-log', ['activity_log.view']],
];

/**
 * Verifikasi dimatikan sementara: menu, halaman, tautan, dan status di Dashboard
 * disembunyikan. Untuk mengaktifkan lagi, ubah menjadi `true` dan set
 * VERIFICATION_REQUIRED=true di backend/.env.
 */
export const VERIFICATION_MENU_ENABLED = false;

export function routePermissions(route: ActiveRoute): string[] {
  const match = ROUTE_PERMISSIONS.find(([test]) => test(route));
  return match ? match[1] : [];
}

export function canAccessRouteWith(route: ActiveRoute, permissions: string[]): boolean {
  if (!VERIFICATION_MENU_ENABLED && route.startsWith('verif-')) return false;
  // Every signed-in user may change their own password.
  if (route === 'pengaturan-sandi') return permissions.length > 0;
  const required = routePermissions(route);
  if (required.length === 0) return false;
  return required.some((p) => permissions.includes(p));
}

/** Landing page per role after login (each role sees its own dashboard view). */
export const ROLE_LANDING_ROUTE: Record<UserRole, ActiveRoute> = {
  ADMIN: 'dashboard',
  OPERATOR: 'dashboard',
  VERIFIKATOR: 'dashboard',
  PIMPINAN: 'dashboard',
};
