import { statusLabel } from '../lib/status';
import React, { useMemo, useState } from 'react';
import {
  AlertTriangle,
  ArrowUpRight,
  Building2,
  CheckCircle2,
  Clock,
  FileEdit,
  FolderKanban,
  Layers,
  ListChecks,
  Plus,
  Target,
} from 'lucide-react';
import type { ChartConfiguration } from 'chart.js/auto';
import { ChartCanvas } from '../components/ui/ChartCanvas';
import { StatCard } from '../components/ui/StatCard';
import { StatusBadge } from '../components/ui/StatusBadge';
import { useApp } from '../context/AppContext';
import { ActivityCategory, ActivityLog, UserRole } from '../types/budget';
import { formatDateTimeID, formatPercentage, formatRupiah, formatRupiahCompact } from '../utils/format';
import { VERIFICATION_MENU_ENABLED } from '../lib/permissions';

type ActivityFilter = 'all' | 'modifikasi' | 'import' | 'verifikasi';

function resolveActivityCategory(log: ActivityLog): ActivityCategory {
  if (log.category) return log.category;
  const mod = log.module.toLowerCase();
  const act = log.action.toLowerCase();
  if (mod.includes('import') || act.includes('import')) return 'import';
  if (mod.includes('verifikasi') || act.includes('verifikasi') || act.includes('ajukan') || act.includes('kembalikan')) {
    return 'verifikasi';
  }
  if (mod.includes('autentikasi') || act.includes('login') || act.includes('logout')) {
    return 'sistem';
  }
  return 'modifikasi';
}

const ROLE_DASHBOARD_LABEL: Record<UserRole, string> = {
  ADMIN: 'Dashboard Administrator',
  OPERATOR: 'Dashboard Operator SKPD',
  VERIFIKATOR: 'Dashboard Verifikator TAPD',
  PIMPINAN: 'Dashboard Kepala Badan',
};

export function DashboardPage() {
  const {
    config,
    currentUser,
    prioritasNasional,
    prioritasProvinsi,
    prioritasKabupaten,
    programList,
    kegiatanList,
    subkegiatanList,
    dashboardSummary,
    logs,
    setActiveRoute,
    startNewEntry,
    canAccessRoute,
    openActivityRecord,
  } = useApp();

  const [activityFilter, setActivityFilter] = useState<ActivityFilter>('all');

  /** All counts and totals come from GET /dashboard/summary (scoped by role/SKPD on the server). */
  const stats = useMemo(() => {
    const sum = dashboardSummary;
    const totalEntries = sum?.totalEntries ?? 0;
    return {
      totalEntries,
      totalOpd: sum?.totalOpd ?? 0,
      opdPengusul: sum?.opdPengusul ?? 0,
      totalPengajuan: sum?.totalPengajuan ?? 0,
      draftCount: sum?.draft ?? 0,
      diajukanCount: sum?.menungguVerifikasi ?? 0,
      dikembalikanCount: sum?.dikembalikan ?? 0,
      disetujuiCount: sum?.disetujui ?? 0,
      completenessPct: totalEntries > 0 ? Math.round(((sum?.lengkap ?? 0) / totalEntries) * 100) : 0,
      subKuaTotal: sum?.nominal.kuaPpasSubkegiatan ?? 0,
      subPerubahanTotal: sum?.nominal.rapbdSubkegiatan ?? 0,
      progKuaTotal: sum?.nominal.kuaPpasProgram ?? 0,
      progPerubahanTotal: sum?.nominal.rapbdProgram ?? 0,
      kegKuaTotal: sum?.nominal.kuaPpasKegiatan ?? 0,
      kegPerubahanTotal: sum?.nominal.rapbdKegiatan ?? 0,
      selisih: sum?.nominal.selisih ?? null,
      pct: sum?.nominal.pct ?? null,
      statusScope: sum?.statusScope ?? 'Disetujui',
    };
  }, [dashboardSummary]);

  /** Distribusi pagu Subkegiatan per SKPD (status utama), KUA-PPAS vs RAPBD Perubahan. */
  const opdChartConfig = useMemo<ChartConfiguration<'bar', number[], string>>(() => {
    const rows = (dashboardSummary?.perOpd ?? []).slice(0, 12);
    return {
      type: 'bar',
      data: {
        labels: rows.map((r) => r.nama || r.kode),
        datasets: [
          { label: 'KUA PPAS (Juta Rp)', data: rows.map((r) => Number((r.kuaSubkegiatan / 1_000_000).toFixed(2))), backgroundColor: '#64748B', borderRadius: 4 },
          { label: 'RAPBD/RKA Perubahan (Juta Rp)', data: rows.map((r) => Number((r.rapbdSubkegiatan / 1_000_000).toFixed(2))), backgroundColor: '#1D4ED8', borderRadius: 4 },
        ],
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { family: 'Plus Jakarta Sans', size: 12 } } } },
        scales: {
          x: { beginAtZero: true, ticks: { font: { family: 'JetBrains Mono', size: 11 } } },
          y: { ticks: { font: { family: 'Plus Jakarta Sans', size: 12, weight: 'bold' } } },
        },
      },
    };
  }, [dashboardSummary]);

  const budgetChartConfig = useMemo<ChartConfiguration<'bar', number[], string>>(() => {
    // Rows come from the server (status utama); prioritas without data are shown as 0.
    const perPn = dashboardSummary?.perPrioritasNasional ?? [];
    const pnRows = prioritasNasional.length > 0 ? prioritasNasional.map((pn) => ({ id: pn.id, kode: pn.kode })) : perPn.map((r) => ({ id: r.prioritasNasionalId, kode: r.kode }));
    const labels = pnRows.map((p) => p.kode);
    const kuaValues = pnRows.map((pn) => {
      const sum = perPn.find((r) => r.prioritasNasionalId === pn.id)?.kuaSubkegiatan ?? 0;
      return Number((sum / 1_000_000).toFixed(2));
    });
    const perubahanValues = pnRows.map((pn) => {
      const sum = perPn.find((r) => r.prioritasNasionalId === pn.id)?.rapbdSubkegiatan ?? 0;
      return Number((sum / 1_000_000).toFixed(2));
    });

    return {
      type: 'bar',
      data: {
        labels,
        datasets: [
          {
            label: 'KUA PPAS (Juta Rp)',
            data: kuaValues,
            backgroundColor: '#64748B',
            borderRadius: 4,
          },
          {
            label: 'RAPBD/RKA Perubahan (Juta Rp)',
            data: perubahanValues,
            backgroundColor: '#1D4ED8',
            borderRadius: 4,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
            labels: {
              boxWidth: 12,
              font: { family: 'Plus Jakarta Sans', size: 12 },
            },
          },
        },
        scales: {
          y: {
            beginAtZero: true,
            title: {
              display: true,
              text: 'Pagu Subkegiatan (Juta Rp)',
              font: { family: 'Plus Jakarta Sans', size: 11 },
            },
            ticks: {
              font: { family: 'JetBrains Mono', size: 11 },
            },
          },
          x: {
            ticks: {
              font: { family: 'Plus Jakarta Sans', size: 12, weight: 'bold' },
            },
          },
        },
      },
    };
  }, [prioritasNasional, dashboardSummary]);

  const statusChartConfig = useMemo<ChartConfiguration<'doughnut', number[], string>>(() => {
    return {
      type: 'doughnut',
      data: {
        labels: ['Disetujui', 'Menunggu Verifikasi', 'Draft', 'Dikembalikan'],
        datasets: [
          {
            data: [
              stats.disetujuiCount,
              stats.diajukanCount,
              stats.draftCount,
              stats.dikembalikanCount,
            ],
            backgroundColor: ['#16A34A', '#1D4ED8', '#D97706', '#DC2626'],
            borderWidth: 2,
            borderColor: '#FFFFFF',
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        plugins: {
          legend: {
            position: 'bottom',
            labels: {
              boxWidth: 12,
              padding: 14,
              font: { family: 'Plus Jakarta Sans', size: 12 },
            },
          },
        },
      },
    };
  }, [stats]);

  const activityFeed = useMemo(() => {
    const relevant = logs.filter((log) => resolveActivityCategory(log) !== 'sistem');
    const counts = {
      all: relevant.length,
      modifikasi: relevant.filter((l) => resolveActivityCategory(l) === 'modifikasi').length,
      import: relevant.filter((l) => resolveActivityCategory(l) === 'import').length,
      verifikasi: relevant.filter((l) => resolveActivityCategory(l) === 'verifikasi').length,
    };
    const items =
      activityFilter === 'all'
        ? relevant
        : relevant.filter((l) => resolveActivityCategory(l) === activityFilter);

    return { items: items.slice(0, 6), counts };
  }, [logs, activityFilter]);

  return (
    <div className="space-y-6">
      {/* Page Title & Primary Action */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">
            {ROLE_DASHBOARD_LABEL[currentUser?.role ?? 'OPERATOR']} {config.fiscalYear}
          </h1>
          <p className="mt-1 text-xs text-slate-500">
            Ringkasan prioritas pembangunan dan perbandingan pagu RAPBD/RKA Perubahan.
          </p>
        </div>
        <div className="flex items-center gap-2.5 shrink-0">
          {canAccessRoute('data-list') && (
            <button
              type="button"
              onClick={() => setActiveRoute('data-list')}
              className="rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 whitespace-nowrap"
            >
              Lihat Daftar Data
            </button>
          )}
          {canAccessRoute('data-input') && (
            <button
              type="button"
              onClick={startNewEntry}
              className="inline-flex items-center gap-1.5 rounded-md bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 whitespace-nowrap"
            >
              <Plus className="h-4 w-4" />
              <span>Input Data Baru</span>
            </button>
          )}
        </div>
      </div>

      {/* Section 1: 6 Master Data Stat Cards */}
      <div>
        <h2 className="mb-3 text-xs font-semibold tracking-wide text-slate-500">
          Statistik Master Data Prioritas & Hierarki Anggaran
        </h2>
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
          <StatCard
            label="Prioritas Nasional"
            value={prioritasNasional.length}
            subtext="Acuan RPJMN/RKP"
            icon={Target}
            tone="primary"
            onClick={
              canAccessRoute('master-prioritas-nasional')
                ? () => setActiveRoute('master-prioritas-nasional')
                : undefined
            }
          />
          <StatCard
            label="Prioritas Provinsi"
            value={prioritasProvinsi.length}
            subtext="Sinkronisasi RKPD Prov."
            icon={Layers}
            tone="primary"
            onClick={
              canAccessRoute('master-prioritas-provinsi')
                ? () => setActiveRoute('master-prioritas-provinsi')
                : undefined
            }
          />
          <StatCard
            label="Prioritas Kabupaten"
            value={prioritasKabupaten.length}
            subtext="Prioritas Daerah"
            icon={Building2}
            tone="primary"
            onClick={
              canAccessRoute('master-prioritas-kabupaten')
                ? () => setActiveRoute('master-prioritas-kabupaten')
                : undefined
            }
          />
          <StatCard
            label="Jumlah Program"
            value={dashboardSummary?.totalProgram ?? programList.length}
            subtext="Master Program"
            icon={FolderKanban}
            onClick={
              canAccessRoute('master-program')
                ? () => setActiveRoute('master-program')
                : undefined
            }
          />
          <StatCard
            label="Jumlah Kegiatan"
            value={dashboardSummary?.totalKegiatan ?? kegiatanList.length}
            subtext="Master Kegiatan"
            icon={ListChecks}
            onClick={
              canAccessRoute('master-kegiatan')
                ? () => setActiveRoute('master-kegiatan')
                : undefined
            }
          />
          <StatCard
            label="Jumlah Subkegiatan"
            value={dashboardSummary?.totalSubkegiatan ?? subkegiatanList.length}
            subtext="Master Subkegiatan"
            icon={ListChecks}
            onClick={
              canAccessRoute('master-subkegiatan')
                ? () => setActiveRoute('master-subkegiatan')
                : undefined
            }
          />
        </div>
      </div>

      {/* Section 2: Pagu Totals & Verification Status Summary */}
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
        {/* Pagu Summary */}
        <div className="rounded-lg border border-slate-200 bg-white p-5 lg:col-span-5">
          <div className="flex items-center justify-between gap-2">
            <h2 className="text-sm font-bold text-slate-900">
              Ringkasan Total Pagu (Terpisah per Tingkat)
            </h2>
            <span className="text-[11px] font-medium text-slate-500">
              TA {config.fiscalYear}
            </span>
          </div>

          <div className="mt-4 divide-y divide-slate-100 border-t border-slate-100">
            <div className="py-3">
              <p className="text-xs font-medium text-slate-500">
                Total Pagu KUA PPAS (Tingkat Subkegiatan)
              </p>
              <p className="mt-1 font-tabular text-lg font-bold text-slate-900">
                {formatRupiah(stats.subKuaTotal)}
              </p>
              <p className="mt-0.5 text-[11px] text-slate-400">
                Tingkat Program (unik): {formatRupiahCompact(stats.progKuaTotal)} · Kegiatan (unik):{' '}
                {formatRupiahCompact(stats.kegKuaTotal)}
              </p>
            </div>
            <div className="py-3">
              <p className="text-xs font-medium text-slate-500">
                Total Pagu RAPBD/RKA Perubahan (Tingkat Subkegiatan)
              </p>
              <p className="mt-1 font-tabular text-lg font-bold text-[#1D4ED8]">
                {formatRupiah(stats.subPerubahanTotal)}
              </p>
              <p className="mt-0.5 text-[11px] text-slate-400">
                Tingkat Program (unik): {formatRupiahCompact(stats.progPerubahanTotal)} · Kegiatan (unik):{' '}
                {formatRupiahCompact(stats.kegPerubahanTotal)}
              </p>
              <p className={`mt-1 text-[11px] font-semibold ${(stats.selisih ?? 0) < 0 ? 'text-red-700' : 'text-emerald-700'}`}>
                Selisih vs KUA PPAS: {stats.selisih === null ? '-' : formatRupiah(stats.selisih)} ({formatPercentage(stats.pct)})
              </p>
            </div>
            {VERIFICATION_MENU_ENABLED && (
            <div className="py-3">
              <p className="mb-1.5 text-xs font-medium text-slate-500">Pagu Subkegiatan per Status (dipisahkan)</p>
              <table className="w-full text-[11px]">
                <thead>
                  <tr className="text-slate-500">
                    <th className="py-0.5 text-left font-semibold">Status</th>
                    <th className="py-0.5 text-right font-semibold">Usulan</th>
                    <th className="py-0.5 text-right font-semibold">KUA PPAS</th>
                    <th className="py-0.5 text-right font-semibold">RAPBD Perubahan</th>
                  </tr>
                </thead>
                <tbody className="font-tabular text-slate-800">
                  {(['Draft', 'Diajukan', 'Dikembalikan', 'Disetujui'] as const).map((status) => {
                    const s = dashboardSummary?.nominalPerStatus[status];
                    return (
                      <tr key={status} className={status === stats.statusScope ? 'font-bold text-[#1D4ED8]' : ''}>
                        <td className="py-0.5 font-sans">{status === 'Diajukan' ? 'Diajukan (menunggu)' : status}</td>
                        <td className="py-0.5 text-right">{s?.jumlah ?? 0}</td>
                        <td className="py-0.5 text-right">{formatRupiahCompact(s?.kuaSubkegiatan ?? 0)}</td>
                        <td className="py-0.5 text-right">{formatRupiahCompact(s?.rapbdSubkegiatan ?? 0)}</td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
            )}
            <div className="pt-3">
              <div className="flex items-center justify-between text-xs">
                <span className="font-medium text-slate-600">Kelengkapan Pengisian Pagu Perubahan</span>
                <span className="font-tabular font-bold text-slate-900">{stats.completenessPct}%</span>
              </div>
              <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                <div
                  className="h-full rounded-full bg-[#1D4ED8] transition-all"
                  style={{ width: `${stats.completenessPct}%` }}
                />
              </div>
              <p className="mt-1.5 text-[11px] text-slate-500">
                {stats.completenessPct}% dari {stats.totalEntries} entri anggaran telah mengisi nominal RAPBD/RKA Perubahan.
              </p>
            </div>
          </div>
        </div>

        {/* Status Cards (from GET /dashboard/summary) */}
        <div className="grid grid-cols-2 gap-3 lg:col-span-7">
          <StatCard
            label="Total SKPD Aktif"
            value={stats.totalOpd}
            subtext={`${stats.opdPengusul} SKPD telah mengusulkan`}
            icon={Building2}
            tone="default"
            onClick={canAccessRoute('master-opd') ? () => setActiveRoute('master-opd') : undefined}
          />
          <StatCard
            label="Total Pengajuan"
            value={stats.totalPengajuan}
            subtext={`Dari ${stats.totalEntries} entri (di luar Draft)`}
            icon={ListChecks}
            tone="primary"
            onClick={canAccessRoute('verif-pengajuan') ? () => setActiveRoute('verif-pengajuan') : undefined}
          />
          <StatCard
            label="Data Draft"
            value={stats.draftCount}
            subtext={VERIFICATION_MENU_ENABLED ? 'Belum diajukan ke verifikator' : 'Belum disimpan final'}
            icon={FileEdit}
            tone="warning"
            onClick={
              canAccessRoute('data-draft') ? () => setActiveRoute('data-draft') : undefined
            }
          />
          {VERIFICATION_MENU_ENABLED && (
          <StatCard
            label="Menunggu Verifikasi"
            value={stats.diajukanCount}
            subtext="Menunggu pemeriksaan TAPD"
            icon={Clock}
            tone="primary"
            onClick={
              canAccessRoute('verif-menunggu')
                ? () => setActiveRoute('verif-menunggu')
                : canAccessRoute('verif-pengajuan')
                ? () => setActiveRoute('verif-pengajuan')
                : undefined
            }
          />
          )}
          {VERIFICATION_MENU_ENABLED && (
          <StatCard
            label="Data Dikembalikan"
            value={stats.dikembalikanCount}
            subtext="Perlu perbaikan operator"
            icon={AlertTriangle}
            tone="danger"
            onClick={
              canAccessRoute('verif-dikembalikan')
                ? () => setActiveRoute('verif-dikembalikan')
                : undefined
            }
          />
          )}
          <StatCard
            label={`Data ${statusLabel('Disetujui')}`}
            value={stats.disetujuiCount}
            subtext="Siap masuk rekapitulasi resmi"
            icon={CheckCircle2}
            tone="success"
            onClick={
              canAccessRoute('verif-disetujui')
                ? () => setActiveRoute('verif-disetujui')
                : undefined
            }
          />
        </div>
      </div>

      {/* Section 3: Charts (Chart.js) */}
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <div className={`rounded-lg border border-slate-200 bg-white p-5 ${VERIFICATION_MENU_ENABLED ? 'lg:col-span-7' : 'lg:col-span-12'}`}>
          <div className="mb-4 flex items-center justify-between gap-2">
            <div>
              <h2 className="text-sm font-bold text-slate-900">
                Perkembangan Pagu per Prioritas Nasional
              </h2>
              <p className="text-xs text-slate-500">
                Perbandingan KUA PPAS vs RAPBD/RKA Perubahan, pagu Subkegiatan data {statusLabel(stats.statusScope)}
              </p>
            </div>
          </div>
          <ChartCanvas config={budgetChartConfig as ChartConfiguration} height={270} />
        </div>

        {VERIFICATION_MENU_ENABLED && (
        <div className="rounded-lg border border-slate-200 bg-white p-5 lg:col-span-5">
          <div className="mb-4">
            <h2 className="text-sm font-bold text-slate-900">
              Distribusi Status Verifikasi Data
            </h2>
            <p className="text-xs text-slate-500">
              Proporsi entri anggaran berdasarkan status pemeriksaan ({currentUser?.role})
            </p>
          </div>
          <ChartCanvas config={statusChartConfig as ChartConfiguration} height={270} />
        </div>
        )}
      </div>

      {/* Section 3b: Distribusi & ringkasan anggaran per SKPD */}
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <div className="rounded-lg border border-slate-200 bg-white p-5 lg:col-span-6">
          <div className="mb-4">
            <h2 className="text-sm font-bold text-slate-900">Distribusi Anggaran per SKPD</h2>
            <p className="text-xs text-slate-500">KUA PPAS vs RAPBD/RKA Perubahan, pagu Subkegiatan data {statusLabel(stats.statusScope)}</p>
          </div>
          {(dashboardSummary?.perOpd.length ?? 0) === 0 ? (
            <p className="rounded border border-dashed border-slate-300 px-4 py-10 text-center text-xs text-slate-500">
              Belum ada data {statusLabel(stats.statusScope)} pada TA {config.fiscalYear}.
            </p>
          ) : (
            <ChartCanvas config={opdChartConfig as ChartConfiguration} height={Math.max(200, (dashboardSummary?.perOpd.slice(0, 12).length ?? 0) * 44)} />
          )}
        </div>
        <div className="rounded-lg border border-slate-200 bg-white p-5 lg:col-span-6">
          <div className="mb-3 flex items-center justify-between gap-2">
            <div>
              <h2 className="text-sm font-bold text-slate-900">Ringkasan Anggaran per SKPD</h2>
              <p className="text-xs text-slate-500">Data {statusLabel(stats.statusScope)} · urut RAPBD terbesar</p>
            </div>
            {canAccessRoute('rekap-opd') && (
              <button
                type="button"
                onClick={() => setActiveRoute('rekap-opd')}
                className="inline-flex items-center gap-1 whitespace-nowrap text-xs font-semibold text-[#1D4ED8] hover:underline"
              >
                Rekap SKPD <ArrowUpRight className="h-3.5 w-3.5" />
              </button>
            )}
          </div>
          <div className="gov-scrollbar max-h-72 overflow-auto">
            <table className="w-full min-w-[460px] text-left text-xs">
              <thead className="sticky top-0 bg-white">
                <tr className="border-b border-slate-200 text-slate-600">
                  <th className="py-2 pr-2 font-semibold">SKPD</th>
                  <th className="py-2 pr-2 text-right font-semibold">Usulan</th>
                  <th className="py-2 pr-2 text-right font-semibold">KUA PPAS</th>
                  <th className="py-2 text-right font-semibold">RAPBD Perubahan</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {(dashboardSummary?.perOpd ?? []).map((r) => (
                  <tr key={r.opdId}>
                    <td className="py-2 pr-2 font-semibold text-slate-800" title={r.nama}>{r.nama || r.kode}</td>
                    <td className="py-2 pr-2 text-right font-tabular">{r.jumlah}</td>
                    <td className="py-2 pr-2 text-right font-tabular whitespace-nowrap">{formatRupiah(r.kuaSubkegiatan)}</td>
                    <td className="py-2 text-right font-tabular font-semibold text-[#1D4ED8] whitespace-nowrap">{formatRupiah(r.rapbdSubkegiatan)}</td>
                  </tr>
                ))}
                {(dashboardSummary?.perOpd.length ?? 0) === 0 && (
                  <tr>
                    <td colSpan={4} className="py-6 text-center text-slate-500">Belum ada data.</td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      </div>

      {/* Section 4: Aktivitas Terbaru Sistem (Admin Only) */}
      {currentUser?.role === 'ADMIN' && (
        <div className="rounded-lg border border-slate-200 bg-white">
          <div className="flex flex-col gap-3 border-b border-slate-200 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
              <h2 className="text-sm font-bold text-slate-900">Aktivitas Terbaru Sistem</h2>
              <p className="mt-0.5 text-xs text-slate-500">
                Riwayat penginputan dan import terakhir beserta tautan langsung ke entri terkait.
              </p>
            </div>
          <div className="flex flex-wrap items-center gap-3">
            <div
              role="tablist"
              aria-label="Filter kategori aktivitas terbaru"
              className="inline-flex max-w-full flex-wrap items-center gap-1 rounded-lg bg-slate-100 p-1"
            >
              {(
                [
                  { id: 'all', label: 'Semua', count: activityFeed.counts.all },
                  { id: 'modifikasi', label: 'Modifikasi', count: activityFeed.counts.modifikasi },
                  { id: 'import', label: 'Import', count: activityFeed.counts.import },
                  ...(VERIFICATION_MENU_ENABLED ? [{ id: 'verifikasi', label: 'Verifikasi', count: activityFeed.counts.verifikasi }] : []),
                ] as { id: ActivityFilter; label: string; count: number }[]
              ).map((tab) => (
                <button
                  key={tab.id}
                  type="button"
                  role="tab"
                  aria-selected={activityFilter === tab.id}
                  onClick={() => setActivityFilter(tab.id)}
                  className={`rounded-md px-2.5 py-1.5 text-xs font-medium transition-colors whitespace-nowrap shrink-0 tabular-nums ${
                    activityFilter === tab.id
                      ? 'bg-white font-semibold text-slate-900 shadow-xs'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  {tab.label} ({tab.count})
                </button>
              ))}
            </div>

            {canAccessRoute('pengaturan-log') && (
              <button
                type="button"
                onClick={() => setActiveRoute('pengaturan-log')}
                className="text-xs font-semibold text-blue-700 hover:underline whitespace-nowrap shrink-0"
              >
                Lihat Semua Log
              </button>
            )}
          </div>
        </div>

        {activityFeed.items.length === 0 ? (
          <div className="flex flex-col items-center justify-center px-5 py-8 text-center">
            <p className="text-xs font-medium text-slate-600">
              Belum ada aktivitas pada kategori ini.
            </p>
            {activityFilter !== 'all' && (
              <button
                type="button"
                onClick={() => setActivityFilter('all')}
                className="mt-2 text-xs font-semibold text-blue-700 hover:underline"
              >
                Tampilkan Semua Aktivitas
              </button>
            )}
          </div>
        ) : (
          <div className="divide-y divide-slate-100">
            {activityFeed.items.map((log) => {
              const cat = resolveActivityCategory(log);
              const catLabel =
                cat === 'import'
                  ? 'Import'
                  : cat === 'verifikasi'
                  ? 'Verifikasi'
                  : 'Modifikasi';
              const hasLiveRecord = Boolean(
                Boolean(log.recordId)
              );
              const canNavigate =
                hasLiveRecord || Boolean(log.targetRoute && canAccessRoute(log.targetRoute));

              return (
                <div
                  key={log.id}
                  className="flex flex-col gap-2 px-5 py-3.5 transition-colors hover:bg-slate-50/70 sm:flex-row sm:items-center sm:justify-between"
                >
                  <div className="min-w-0 space-y-0.5">
                    <div className="flex flex-wrap items-center gap-2 text-xs">
                      <span className="font-semibold text-slate-900">{log.action}</span>
                      <span aria-hidden="true" className="text-slate-300">
                        ·
                      </span>
                      <span className="text-slate-600">{log.userName}</span>
                      <span aria-hidden="true" className="text-slate-300">
                        ·
                      </span>
                      <span className="font-medium text-slate-500">{catLabel}</span>
                    </div>
                    <p className="text-xs text-slate-600 truncate">{log.detail}</p>
                  </div>

                  <div className="flex flex-wrap items-center gap-3 shrink-0">
                    {canNavigate && (
                      <button
                        type="button"
                        onClick={() => openActivityRecord(log)}
                        className="inline-flex items-center gap-1 rounded border border-blue-200 bg-blue-50/70 px-2.5 py-1 text-xs font-semibold text-blue-800 transition-colors hover:bg-blue-100 whitespace-nowrap shrink-0 max-w-[230px]"
                        title={`Buka data terkait: ${log.recordLabel || log.action}`}
                      >
                        <span className="truncate">
                          {log.recordLabel || 'Lihat Data Terkait'}
                        </span>
                        <ArrowUpRight className="h-3.5 w-3.5 shrink-0" />
                      </button>
                    )}
                    <StatusBadge
                      status={
                        log.severity === 'success'
                          ? 'Disetujui'
                          : log.severity === 'warning'
                          ? 'Dikembalikan'
                          : 'Draft'
                      }
                    />
                    <span className="font-tabular text-[11px] text-slate-400 whitespace-nowrap">
                      {formatDateTimeID(log.timestamp)}
                    </span>
                  </div>
                </div>
              );
            })}
          </div>
        )}
        </div>
      )}
    </div>
  );
}
