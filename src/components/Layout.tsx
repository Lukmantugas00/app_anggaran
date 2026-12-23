import React, { useMemo, useState } from 'react';
import {
  BarChart3,
  Calendar,
  CheckCircle2,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  Database,
  FileSpreadsheet,
  FileText,
  LayoutDashboard,
  LogOut,
  Menu,
  Settings,
  ShieldCheck,
  UserCheck,
  X,
} from 'lucide-react';
import { useApp } from '../context/AppContext';
import { ActiveRoute, UserRole } from '../types/budget';
import { NotificationCenter } from './NotificationCenter';
import { VERIFICATION_MENU_ENABLED } from '../lib/permissions';
import { AppLogo } from './ui/AppLogo';

interface NavSubItem {
  id: ActiveRoute;
  label: string;
}

interface NavGroup {
  id: string;
  label: string;
  icon: React.ComponentType<{ className?: string }>;
  route?: ActiveRoute;
  children?: NavSubItem[];
}

export function Layout({ children }: { children: React.ReactNode }) {
  const {
    config,
    setViewFiscalYear,
    currentUser,
    logout,
    activeRoute,
    setActiveRoute,
    canAccessRoute,
    tahunAnggaran,
    dashboardSummary,
  } = useApp();

  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [expandedGroups, setExpandedGroups] = useState<Record<string, boolean>>({
    master: true,
    pengelolaan: true,
    verifikasi: false,
    rekap: false,
    laporan: false,
    pengaturan: false,
  });
  const [profileOpen, setProfileOpen] = useState(false);

  const navGroups = useMemo<NavGroup[]>(() => {
    const masterChildren: NavSubItem[] = [
      { id: 'master-tahun-anggaran', label: 'Tahun Anggaran' },
      { id: 'master-prioritas-nasional', label: 'Prioritas Nasional' },
      { id: 'master-prioritas-provinsi', label: 'Prioritas Provinsi' },
      { id: 'master-prioritas-kabupaten', label: 'Prioritas Kabupaten' },
      { id: 'master-program', label: 'Program' },
      { id: 'master-kegiatan', label: 'Kegiatan' },
      { id: 'master-subkegiatan', label: 'Subkegiatan' },
      { id: 'master-indikator', label: 'Indikator' },
    ];
    if (config.opdEnabled) {
      masterChildren.push({ id: 'master-opd', label: 'SKPD' });
    }

    const groups: NavGroup[] = [
      {
        id: 'dashboard',
        label: 'Dashboard',
        icon: LayoutDashboard,
        route: 'dashboard',
      },
      {
        id: 'master',
        label: 'Master Data',
        icon: Database,
        children: masterChildren,
      },
      {
        id: 'pengelolaan',
        label: 'Pengelolaan Data',
        icon: FileSpreadsheet,
        children: [
          { id: 'data-input', label: 'Input Data Baru' },
          { id: 'data-list', label: 'Daftar Data' },
          { id: 'data-draft', label: 'Draft' },
          { id: 'data-import', label: 'Import Excel' },
          { id: 'data-import-history', label: 'Riwayat Import' },
        ],
      },
      {
        id: 'verifikasi',
        label: 'Verifikasi',
        icon: ShieldCheck,
        children: [
          { id: 'verif-auto', label: 'Pemeriksaan Otomatis' },
          { id: 'verif-pengajuan', label: 'Pengajuan' },
          { id: 'verif-menunggu', label: 'Menunggu Verifikasi' },
          { id: 'verif-dikembalikan', label: 'Dikembalikan' },
          { id: 'verif-disetujui', label: 'Disetujui' },
        ],
      },
      {
        id: 'rekap',
        label: 'Rekapitulasi',
        icon: BarChart3,
        children: [
          { id: 'rekap-opd', label: 'Rekap SKPD' },
          { id: 'rekap-nasional', label: 'Rekap Nasional' },
          { id: 'rekap-provinsi', label: 'Rekap Provinsi' },
          { id: 'rekap-kabupaten', label: 'Rekap Kabupaten' },
          { id: 'rekap-program', label: 'Rekap Program' },
          { id: 'rekap-kegiatan', label: 'Rekap Kegiatan' },
          { id: 'rekap-subkegiatan', label: 'Rekap Subkegiatan' },
          { id: 'rekap-hierarki', label: 'Rekap Hierarki' },
          { id: 'rekap-perbandingan', label: 'Perbandingan Pagu' },
        ],
      },
      {
        id: 'laporan',
        label: 'Laporan',
        icon: FileText,
        children: [
          { id: 'laporan-anggaran', label: 'Laporan Anggaran' },
          { id: 'laporan-evaluasi', label: 'Evaluasi APBD' },
        ],
      },
      {
        id: 'pengaturan',
        label: 'Pengaturan',
        icon: Settings,
        children: [
          { id: 'pengaturan-pengguna', label: 'Pengguna' },
          { id: 'pengaturan-periode', label: 'Periode Pengisian' },
          { id: 'pengaturan-log', label: 'Log Aktivitas' },
          { id: 'pengaturan-konfigurasi', label: 'Konfigurasi' },
          { id: 'pengaturan-sandi', label: 'Akun Saya' },
        ],
      },
    ];

    return groups
      .map((g) => {
        if (g.route) {
          return canAccessRoute(g.route) ? g : null;
        }
        const allowedChildren = (g.children || []).filter((c) => canAccessRoute(c.id));
        if (allowedChildren.length === 0) return null;
        return { ...g, children: allowedChildren };
      })
      .filter(Boolean) as NavGroup[];
  }, [config.opdEnabled, currentUser?.role, canAccessRoute]);

  const breadcrumb = useMemo(() => {
    for (const group of navGroups) {
      if (group.route === activeRoute) {
        return [group.label];
      }
      const match = group.children?.find((c) => c.id === activeRoute);
      if (match) {
        return [group.label, match.label];
      }
    }
    return ['Dashboard'];
  }, [navGroups, activeRoute]);

  const handleSelectRoute = (route: ActiveRoute) => {
    setActiveRoute(route);
    setMobileOpen(false);
  };

  // Sidebar badges come from the server summary for the year being viewed.
  const roleTaskCounts = useMemo(
    () => ({
      draft: dashboardSummary?.draft ?? 0,
      dikembalikan: dashboardSummary?.dikembalikan ?? 0,
      menunggu: dashboardSummary?.menungguVerifikasi ?? 0,
    }),
    [dashboardSummary]
  );

  const getNavBadge = (
    routeId: ActiveRoute
  ): { count: number; tone: 'warning' | 'danger' | 'primary' } | null => {
    const role = currentUser?.role;
    if (routeId === 'data-draft' && (role === 'OPERATOR' || role === 'ADMIN') && roleTaskCounts.draft > 0) {
      return { count: roleTaskCounts.draft, tone: 'warning' };
    }
    if (
      routeId === 'verif-dikembalikan' &&
      (role === 'OPERATOR' || role === 'VERIFIKATOR' || role === 'ADMIN') &&
      roleTaskCounts.dikembalikan > 0
    ) {
      return { count: roleTaskCounts.dikembalikan, tone: 'danger' };
    }
    if (
      routeId === 'verif-menunggu' &&
      (role === 'VERIFIKATOR' || role === 'ADMIN') &&
      roleTaskCounts.menunggu > 0
    ) {
      return { count: roleTaskCounts.menunggu, tone: 'primary' };
    }
    return null;
  };

  const getGroupBadgeCount = (group: NavGroup): number => {
    if (!group.children) return 0;
    return group.children.reduce((sum, child) => {
      const b = getNavBadge(child.id);
      return sum + (b ? b.count : 0);
    }, 0);
  };

  const toggleGroup = (groupId: string) => {
    if (collapsed) {
      setCollapsed(false);
      setExpandedGroups((prev) => ({ ...prev, [groupId]: true }));
      return;
    }
    setExpandedGroups((prev) => ({ ...prev, [groupId]: !prev[groupId] }));
  };

  const roleLabelMap: Record<UserRole, string> = {
    ADMIN: 'Administrator',
    OPERATOR: 'Operator SKPD',
    VERIFIKATOR: 'Verifikator TAPD',
    PIMPINAN: 'Kepala Badan',
  };

  const renderSidebarContent = (isMobileDrawer = false) => {
    const isMini = collapsed && !isMobileDrawer;
    return (
      <div className="flex h-full flex-col bg-[#0F213E] text-slate-100">
        {/* Sidebar Brand Top */}
        <div className="flex h-16 items-center justify-between border-b border-slate-700/60 px-4">
          <div className="flex min-w-0 items-center gap-3">
            <AppLogo size={34} />
            {!isMini && (
              <div className="min-w-0">
                <p className="truncate text-sm font-bold tracking-tight text-white">
                  {config.appName}
                </p>
                <p className="truncate text-[11px] text-slate-300">
                  {config.instansiName}
                </p>
              </div>
            )}
          </div>
          {isMobileDrawer ? (
            <button
              type="button"
              onClick={() => setMobileOpen(false)}
              className="rounded p-1.5 text-slate-300 hover:bg-slate-800 hover:text-white"
              aria-label="Tutup menu"
            >
              <X className="h-5 w-5" />
            </button>
          ) : (
            <button
              type="button"
              onClick={() => setCollapsed((prev) => !prev)}
              className="hidden rounded p-1.5 text-slate-300 hover:bg-slate-800 hover:text-white lg:inline-flex"
              aria-label={collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'}
              title={collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'}
            >
              {collapsed ? <ChevronRight className="h-4 w-4" /> : <ChevronLeft className="h-4 w-4" />}
            </button>
          )}
        </div>

        {/* Navigation Links */}
        <nav className="gov-scrollbar flex-1 space-y-1 overflow-y-auto px-2.5 py-4" aria-label="Menu Utama">
          {navGroups.map((group) => {
            const Icon = group.icon;
            if (group.route) {
              const isActive = activeRoute === group.route;
              return (
                <button
                  key={group.id}
                  type="button"
                  onClick={() => handleSelectRoute(group.route!)}
                  title={isMini ? group.label : undefined}
                  className={`flex w-full items-center gap-3 rounded-md px-3 py-2.5 text-left text-sm font-medium transition-colors whitespace-nowrap ${
                    isActive
                      ? 'bg-[#1D4ED8] text-white'
                      : 'text-slate-200 hover:bg-slate-800/80 hover:text-white'
                  }`}
                >
                  <Icon className="h-4.5 w-4.5 shrink-0" />
                  {!isMini && <span className="truncate">{group.label}</span>}
                </button>
              );
            }

            const hasActiveChild = group.children?.some((c) => c.id === activeRoute);
            const isOpen = expandedGroups[group.id] || hasActiveChild;
            const groupCount = getGroupBadgeCount(group);

            return (
              <div key={group.id} className="space-y-0.5">
                <button
                  type="button"
                  onClick={() => toggleGroup(group.id)}
                  title={isMini ? group.label : undefined}
                  className={`flex w-full items-center justify-between gap-2 rounded-md px-3 py-2.5 text-left text-sm font-medium transition-colors whitespace-nowrap ${
                    hasActiveChild
                      ? 'bg-slate-800 text-white'
                      : 'text-slate-200 hover:bg-slate-800/80 hover:text-white'
                  }`}
                >
                  <div className="flex min-w-0 items-center gap-3">
                    <Icon className="h-4.5 w-4.5 shrink-0" />
                    {!isMini && <span className="truncate">{group.label}</span>}
                  </div>
                  {!isMini && (
                    <div className="flex items-center gap-1.5 shrink-0">
                      {groupCount > 0 && (
                        <span className="rounded bg-blue-500/25 px-1.5 py-0.5 font-tabular text-[10px] font-bold text-blue-200">
                          {groupCount}
                        </span>
                      )}
                      <ChevronDown
                        className={`h-4 w-4 text-slate-400 transition-transform ${
                          isOpen ? 'rotate-180' : ''
                        }`}
                      />
                    </div>
                  )}
                </button>

                {!isMini && isOpen && group.children && (
                  <div className="ml-4 space-y-0.5 border-l border-slate-700/70 pl-3 pt-0.5 pb-1">
                    {group.children.map((child) => {
                      const active = activeRoute === child.id;
                      const badge = getNavBadge(child.id);
                      const badgeToneClass =
                        badge?.tone === 'danger'
                          ? active
                            ? 'bg-white/20 text-white'
                            : 'bg-red-500/20 text-red-200'
                          : badge?.tone === 'warning'
                          ? active
                            ? 'bg-white/20 text-white'
                            : 'bg-amber-500/20 text-amber-200'
                          : active
                          ? 'bg-white/20 text-white'
                          : 'bg-blue-500/25 text-blue-200';

                      return (
                        <button
                          key={child.id}
                          type="button"
                          onClick={() => handleSelectRoute(child.id)}
                          className={`flex w-full items-center justify-between gap-2 rounded-md px-2.5 py-2 text-left text-[13px] transition-colors whitespace-nowrap ${
                            active
                              ? 'bg-[#1D4ED8] font-semibold text-white'
                              : 'text-slate-300 hover:bg-slate-800/70 hover:text-white'
                          }`}
                        >
                          <span className="truncate">{child.label}</span>
                          {badge && (
                            <span
                              className={`rounded px-1.5 py-0.5 font-tabular text-[11px] font-bold shrink-0 ${badgeToneClass}`}
                            >
                              {badge.count}
                            </span>
                          )}
                        </button>
                      );
                    })}
                  </div>
                )}
              </div>
            );
          })}
        </nav>

        {/* Footer role summary */}
        {!isMini && currentUser && (
          <div className="border-t border-slate-700/60 px-4 py-3 text-xs text-slate-300">
            <p className="truncate font-semibold text-white">{currentUser.name}</p>
            <p className="mt-0.5 truncate text-[11px] text-slate-400">
              {roleLabelMap[currentUser.role]}
              {currentUser.opdName ? ` · ${currentUser.opdName}` : ''}
            </p>
          </div>
        )}
      </div>
    );
  };

  return (
    <div className="flex min-h-screen bg-slate-50 text-slate-900">
      {/* Desktop Sidebar */}
      <aside
        className={`no-print hidden shrink-0 border-r border-slate-800 transition-all duration-200 lg:block ${
          collapsed ? 'w-[72px]' : 'w-[264px]'
        }`}
      >
        <div className="sticky top-0 h-screen">{renderSidebarContent(false)}</div>
      </aside>

      {/* Mobile Drawer Sidebar */}
      {mobileOpen && (
        <div className="no-print fixed inset-0 z-50 flex lg:hidden">
          <div
            className="fixed inset-0 bg-slate-900/60"
            onClick={() => setMobileOpen(false)}
          />
          <aside className="relative z-10 w-[272px] max-w-[85vw] shadow-2xl">
            {renderSidebarContent(true)}
          </aside>
        </div>
      )}

      {/* Main Column */}
      <div className="flex min-w-0 flex-1 flex-col">
        {/* Top Header */}
        <header className="no-print sticky top-0 z-30 flex h-16 items-center justify-between gap-4 border-b-2 border-amber-400 bg-white px-4 lg:px-6">
          <div className="flex min-w-0 items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="rounded-md border border-slate-200 p-2 text-slate-600 hover:bg-slate-100 lg:hidden"
              aria-label="Buka navigasi"
            >
              <Menu className="h-5 w-5" />
            </button>

            <div className="flex min-w-0 items-center gap-2.5 lg:hidden">
              <AppLogo size={30} />
              <span className="truncate text-sm font-bold text-slate-900">
                {config.appName}
              </span>
            </div>

            {/* Breadcrumb */}
            <nav aria-label="Breadcrumb" className="hidden min-w-0 items-center gap-2 text-xs sm:flex">
              <span className="font-semibold text-slate-800 whitespace-nowrap">
                {config.appName}
              </span>
              {breadcrumb.map((part, idx) => (
                <React.Fragment key={part}>
                  <span className="text-slate-400">/</span>
                  <span
                    className={`truncate ${
                      idx === breadcrumb.length - 1
                        ? 'font-semibold text-blue-700'
                        : 'text-slate-500'
                    }`}
                  >
                    {part}
                  </span>
                </React.Fragment>
              ))}
            </nav>
          </div>

          <div className="flex items-center gap-2.5 shrink-0">
            {/* Fiscal Year Selector */}
            <div className="hidden items-center gap-1.5 rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs sm:flex">
              <Calendar className="h-3.5 w-3.5 text-slate-500" />
              <span className="text-slate-500">Tahun:</span>
              <select
                aria-label="Tahun Anggaran"
                value={config.fiscalYear}
                onChange={(e) => setViewFiscalYear(e.target.value)}
                className="bg-transparent font-tabular font-semibold text-slate-900 focus:outline-none"
              >
                {tahunAnggaran.map((t) => (
                  <option key={t.id} value={t.tahun}>
                    {t.tahun}
                  </option>
                ))}
              </select>
            </div>

            {/* Notification Center */}
            {/* Isinya hanya status verifikasi, jadi ikut disembunyikan. */}
            {VERIFICATION_MENU_ENABLED && <NotificationCenter onBeforeOpen={() => setProfileOpen(false)} />}

            {/* User Profile & Role Switcher */}
            {currentUser && (
              <div className="relative">
                <button
                  type="button"
                  onClick={() => {
                    setProfileOpen((p) => !p);
                  }}
                  className="flex items-center gap-2.5 rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-left hover:bg-slate-50"
                >
                  <div className="flex h-7 w-7 items-center justify-center rounded bg-[#0F213E] text-xs font-bold text-white shrink-0">
                    {currentUser.name.slice(0, 2).toUpperCase()}
                  </div>
                  <div className="hidden max-w-[160px] md:block">
                    <p className="truncate text-xs font-semibold text-slate-900">
                      {currentUser.name}
                    </p>
                    <p className="truncate text-[11px] text-slate-500">
                      {roleLabelMap[currentUser.role]}
                    </p>
                  </div>
                  <ChevronDown className="h-3.5 w-3.5 text-slate-400" />
                </button>

                {profileOpen && (
                  <div className="absolute right-0 mt-2 w-64 rounded-lg border border-slate-200 bg-white py-2 shadow-xl z-50">
                    <div className="border-b border-slate-100 px-4 py-2">
                      <p className="text-xs font-bold text-slate-900">{currentUser.name}</p>
                      <p className="text-[11px] text-slate-500">
                        {roleLabelMap[currentUser.role]}
                        {currentUser.nip && ` · NIP ${currentUser.nip}`}
                      </p>
                    </div>
                    <div className="border-b border-slate-100 px-4 py-2">
                      <p className="text-[11px] font-semibold text-slate-500">Unit Kerja</p>
                      <p className="mt-0.5 flex items-center gap-1.5 text-[11px] font-medium text-slate-700">
                        <CheckCircle2 className="h-3 w-3 shrink-0 text-blue-700" />
                        <span className="truncate">{currentUser.opdName || 'Seluruh SKPD (lintas perangkat daerah)'}</span>
                      </p>
                    </div>
                    <button
                      type="button"
                      onClick={() => {
                        setProfileOpen(false);
                        void logout();
                      }}
                      className="flex w-full items-center gap-2 px-4 py-2 text-left text-xs font-semibold text-red-700 hover:bg-red-50"
                    >
                      <LogOut className="h-3.5 w-3.5" />
                      <span>Keluar dari Sistem</span>
                    </button>
                  </div>
                )}
              </div>
            )}

            {/* Direct Logout Button for clarity */}
            <button
              type="button"
              onClick={() => void logout()}
              title="Logout"
              className="hidden items-center gap-1.5 rounded-md border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:border-red-200 hover:bg-red-50 hover:text-red-700 xl:inline-flex whitespace-nowrap shrink-0"
            >
              <LogOut className="h-3.5 w-3.5" />
              <span>Logout</span>
            </button>
          </div>
        </header>

        {/* Subheader context bar */}
        <div className="no-print border-b border-slate-200 bg-slate-100/70 px-4 py-2 text-xs text-slate-600 lg:px-6">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex items-center gap-2 min-w-0">
              <UserCheck className="h-3.5 w-3.5 text-slate-500 shrink-0" />
              <span className="truncate">{config.appSubtitle}</span>
              <span aria-hidden="true" className="text-slate-400">·</span>
              <span className="font-medium text-slate-700 truncate">{config.instansiName}</span>
            </div>
            <div className="flex flex-wrap items-center gap-2 shrink-0">
              {(currentUser?.role === 'OPERATOR' || currentUser?.role === 'ADMIN') &&
                roleTaskCounts.dikembalikan > 0 &&
                canAccessRoute('verif-dikembalikan') && (
                  <button
                    type="button"
                    onClick={() => handleSelectRoute('verif-dikembalikan')}
                    className="inline-flex items-center gap-1.5 rounded border border-red-200 bg-red-50 px-2 py-0.5 font-tabular text-[11px] font-semibold text-red-800 hover:bg-red-100 whitespace-nowrap"
                  >
                    <span>{roleTaskCounts.dikembalikan} Dikembalikan (Perlu Perbaikan)</span>
                  </button>
                )}
              {(currentUser?.role === 'OPERATOR' || currentUser?.role === 'ADMIN') &&
                roleTaskCounts.draft > 0 &&
                canAccessRoute('data-draft') && (
                  <button
                    type="button"
                    onClick={() => handleSelectRoute('data-draft')}
                    className="inline-flex items-center gap-1.5 rounded border border-amber-200 bg-amber-50 px-2 py-0.5 font-tabular text-[11px] font-semibold text-amber-900 hover:bg-amber-100 whitespace-nowrap"
                  >
                    <span>{roleTaskCounts.draft} Draft Belum Final</span>
                  </button>
                )}
              {(currentUser?.role === 'VERIFIKATOR' || currentUser?.role === 'ADMIN') &&
                roleTaskCounts.menunggu > 0 &&
                canAccessRoute('verif-menunggu') && (
                  <button
                    type="button"
                    onClick={() => handleSelectRoute('verif-menunggu')}
                    className="inline-flex items-center gap-1.5 rounded border border-blue-200 bg-blue-50 px-2 py-0.5 font-tabular text-[11px] font-semibold text-blue-800 hover:bg-blue-100 whitespace-nowrap"
                  >
                    <span>{roleTaskCounts.menunggu} Menunggu Verifikasi</span>
                  </button>
                )}
              <span className="font-tabular text-[11px] font-medium text-slate-500 whitespace-nowrap">
                Tahun Anggaran {config.fiscalYear} · Perubahan
              </span>
            </div>
          </div>
        </div>

        {/* Main Content Viewport */}
        <main className="flex-1 p-4 lg:p-6">{children}</main>

        <footer className="no-print border-t border-slate-200 bg-white px-4 py-3 text-center text-[11px] text-slate-500 lg:px-6">
          © {config.fiscalYear} {config.instansiName} · {config.appSubtitle}
        </footer>
      </div>
    </div>
  );
}
