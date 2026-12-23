import { statusLabel } from '../lib/status';
import React, { useEffect, useState } from 'react';
import { ArrowDown, ArrowUp, ArrowUpDown, Eye, FileSpreadsheet, FileText, Loader2, Search } from 'lucide-react';
import { HierarchyTree, RecapFilterBar, ReportTable, StatusSummaryStrip } from '../components/RecapWidgets';
import { Modal } from '../components/ui/Modal';
import { Pagination } from '../components/ui/Pagination';
import { EmptyState, ErrorState, LoadingState } from '../components/ui/StateViews';
import { useApp } from '../context/AppContext';
import { errorMessage } from '../lib/api';
import {
  HierarchyResponse,
  OpdRecapResponse,
  OpdRecapRow,
  PreviewResponse,
  RecapFilters,
  ReportType,
  emptyFilters,
  exportReport,
  filtersToQuery,
  useServerData,
} from '../lib/recap';
import { useDebouncedValue } from '../lib/useBudgetEntriesPage';
import { formatPercentage, formatRupiah } from '../utils/format';

export type RekapTab =
  | 'opd'
  | 'nasional'
  | 'provinsi'
  | 'kabupaten'
  | 'program'
  | 'kegiatan'
  | 'subkegiatan'
  | 'hierarki'
  | 'perbandingan';

interface RecapitulationPageProps {
  activeTab: RekapTab;
  onChangeTab: (tab: RekapTab) => void;
}

const TABS: { id: RekapTab; label: string }[] = [
  { id: 'opd', label: 'Rekap SKPD' },
  { id: 'nasional', label: 'Rekap Nasional' },
  { id: 'provinsi', label: 'Rekap Provinsi' },
  { id: 'kabupaten', label: 'Rekap Kabupaten' },
  { id: 'program', label: 'Rekap Program' },
  { id: 'kegiatan', label: 'Rekap Kegiatan' },
  { id: 'subkegiatan', label: 'Rekap Subkegiatan' },
  { id: 'hierarki', label: 'Rekap Hierarki' },
  { id: 'perbandingan', label: 'Perbandingan Pagu' },
];

/** Tab → server report used for the table and for Excel/PDF (same builder). */
function reportFor(tab: RekapTab, tingkat: string): { type: ReportType; tingkat?: string } {
  switch (tab) {
    case 'nasional':
    case 'provinsi':
    case 'kabupaten':
      return { type: 'prioritas', tingkat: tab };
    case 'program':
    case 'kegiatan':
    case 'subkegiatan':
      return { type: tab };
    case 'perbandingan':
      return { type: 'perbandingan', tingkat };
    case 'hierarki':
      return { type: 'opd_detail' };
    default:
      return { type: 'opd_semua' };
  }
}

const OPD_SORTS: { key: string; label: string; numeric?: boolean }[] = [
  { key: 'nama', label: 'Nama SKPD' },
  { key: 'jumlah_program', label: 'Program', numeric: true },
  { key: 'jumlah_kegiatan', label: 'Kegiatan', numeric: true },
  { key: 'jumlah_subkegiatan', label: 'Subkegiatan', numeric: true },
  { key: 'kua_ppas', label: 'KUA PPAS', numeric: true },
  { key: 'rapbd_perubahan', label: 'Total Anggaran', numeric: true },
];

export function RecapitulationPage({ activeTab, onChangeTab }: RecapitulationPageProps) {
  const { config, currentUser, budgetVersion } = useApp();
  const [filters, setFilters] = useState<RecapFilters>(() => emptyFilters(config.fiscalYear));
  const [tingkat, setTingkat] = useState('subkegiatan');
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [sort, setSort] = useState({ key: 'nama', direction: 'asc' as 'asc' | 'desc' });
  const [detailOpd, setDetailOpd] = useState<OpdRecapRow | null>(null);
  const [exporting, setExporting] = useState<'xlsx' | 'pdf' | null>(null);
  const [exportError, setExportError] = useState('');
  const debouncedSearch = useDebouncedValue(search);
  const isOperator = currentUser?.role === 'OPERATOR';

  // The app-wide year selector drives the Tahun filter.
  useEffect(() => {
    if (config.fiscalYear !== filters.tahun) setFilters(emptyFilters(config.fiscalYear, filters.status));
  }, [config.fiscalYear]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    setPage(1);
    setExportError('');
  }, [activeTab, filters, tingkat, debouncedSearch, sort]);

  const query = filtersToQuery(filters);
  const report = reportFor(activeTab, tingkat);

  const opd = useServerData<OpdRecapResponse>(
    activeTab === 'opd' ? '/recap/opd' : null,
    { ...query, search: debouncedSearch || undefined, sort: sort.key, direction: sort.direction, page, per_page: 10 },
    budgetVersion
  );
  const hierarchy = useServerData<HierarchyResponse>(activeTab === 'hierarki' ? '/recap/hierarki' : null, query, budgetVersion);
  const preview = useServerData<PreviewResponse>(
    activeTab !== 'opd' && activeTab !== 'hierarki' ? '/reports/preview' : null,
    { ...query, type: report.type, tingkat: report.tingkat, page, per_page: 25 },
    budgetVersion
  );
  const opdDetail = useServerData<HierarchyResponse>(detailOpd ? '/recap/hierarki' : null, { ...query, opd_id: detailOpd ? String(detailOpd.id) : undefined }, budgetVersion);

  const statusSummary = opd.data?.status_summary ?? hierarchy.data?.status_summary ?? preview.data?.meta.status_summary;
  const hierarchyExportBlocked = activeTab === 'hierarki' && !filters.opdId && !isOperator;

  const handleExport = async (format: 'xlsx' | 'pdf', type = report.type, extraOpd?: string) => {
    setExporting(format);
    setExportError('');
    try {
      const f = extraOpd ? { ...filters, opdId: extraOpd } : filters;
      await exportReport(type, format, f, { tingkat: type === report.type ? report.tingkat : undefined });
    } catch (err) {
      setExportError(errorMessage(err, 'Ekspor gagal.'));
    } finally {
      setExporting(null);
    }
  };

  const toggleSort = (key: string) =>
    setSort((s) => (s.key === key ? { key, direction: s.direction === 'asc' ? 'desc' : 'asc' } : { key, direction: OPD_SORTS.find((o) => o.key === key)?.numeric ? 'desc' : 'asc' }));

  const sortIcon = (key: string) =>
    sort.key !== key ? <ArrowUpDown className="h-3 w-3 opacity-40" /> : sort.direction === 'asc' ? <ArrowUp className="h-3 w-3" /> : <ArrowDown className="h-3 w-3" />;

  return (
    <div className="space-y-5">
      {/* Header */}
      <div className="no-print flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-xl font-bold text-slate-900">Rekapitulasi Anggaran RAPBD/RKA Perubahan {filters.tahun}</h1>
          <p className="mt-1 text-xs text-slate-500">Semua angka dihitung server dari data aktual, sesuai filter dan hak akses Anda.</p>
        </div>
        <div className="flex shrink-0 items-center gap-2">
          <button
            type="button"
            disabled={exporting !== null || hierarchyExportBlocked}
            onClick={() => void handleExport('xlsx')}
            title={hierarchyExportBlocked ? 'Pilih SKPD untuk mengekspor rekap hierarki.' : undefined}
            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-md border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 disabled:opacity-50"
          >
            {exporting === 'xlsx' ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <FileSpreadsheet className="h-3.5 w-3.5" />}
            <span>Export Excel</span>
          </button>
          <button
            type="button"
            disabled={exporting !== null || hierarchyExportBlocked}
            onClick={() => void handleExport('pdf')}
            title={hierarchyExportBlocked ? 'Pilih SKPD untuk mengekspor rekap hierarki.' : undefined}
            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-md bg-[#1D4ED8] px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
          >
            {exporting === 'pdf' ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <FileText className="h-3.5 w-3.5" />}
            <span>Export PDF</span>
          </button>
        </div>
      </div>

      {exportError && <p className="rounded-md border border-red-200 bg-red-50 px-4 py-2.5 text-xs text-red-800">{exportError}</p>}

      {/* Tabs */}
      <div className="no-print gov-scrollbar flex items-center gap-1 overflow-x-auto rounded-lg border border-slate-200 bg-white p-1.5">
        {TABS.map((t) => (
          <button
            key={t.id}
            type="button"
            onClick={() => onChangeTab(t.id)}
            className={`shrink-0 whitespace-nowrap rounded-md px-3 py-2 text-xs font-semibold transition-colors ${
              activeTab === t.id ? 'bg-[#0F213E] text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
            }`}
          >
            {t.label}
          </button>
        ))}
      </div>

      <RecapFilterBar value={filters} onChange={setFilters} />

      <StatusSummaryStrip summary={statusSummary} active={filters.status} />

      {/* SKPD tab */}
      {activeTab === 'opd' && (
        <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
          <div className="flex flex-col gap-2 border-b border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between">
            <label className="relative w-full max-w-sm">
              <span className="sr-only">Cari SKPD</span>
              <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
              <input
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari nama atau kode SKPD…"
                className="h-9 w-full rounded-md border border-slate-300 pl-8 pr-3 text-xs focus:border-blue-600 focus:outline-none"
              />
            </label>
            <span className="text-xs text-slate-600">
              {opd.data ? `${opd.data.total} SKPD` : ''} {opd.loading && <Loader2 className="ml-1 inline h-3.5 w-3.5 animate-spin" />}
            </span>
          </div>
          {opd.error ? (
            <ErrorState message={opd.error} onRetry={opd.reload} />
          ) : !opd.data && opd.loading ? (
            <LoadingState rows={6} />
          ) : (opd.data?.data.length ?? 0) === 0 ? (
            <EmptyState title="Tidak Ada SKPD" description="Tidak ada SKPD yang cocok dengan pencarian atau filter." />
          ) : (
            <>
              <div className="gov-scrollbar overflow-x-auto">
                <table className="w-full min-w-[1080px] border-collapse text-left text-xs">
                  <thead>
                    <tr className="border-b border-slate-200 bg-slate-50 text-slate-700">
                      <th className="w-12 px-3 py-3 font-semibold">No</th>
                      {OPD_SORTS.map((s) => (
                        <th key={s.key} className={`px-3 py-3 font-semibold ${s.numeric ? 'text-right' : ''}`}>
                          <button type="button" onClick={() => toggleSort(s.key)} className={`inline-flex items-center gap-1 ${s.numeric ? 'flex-row-reverse' : ''}`}>
                            {s.label} {sortIcon(s.key)}
                          </button>
                        </th>
                      ))}
                      <th className="px-3 py-3 font-semibold">Status Pengajuan</th>
                      <th className="px-3 py-3 font-semibold">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {opd.data!.data.map((r, i) => (
                      <tr key={r.id} className="hover:bg-slate-50/70">
                        <td className="px-3 py-2.5 font-tabular text-slate-500">{(page - 1) * 10 + i + 1}</td>
                        <td className="px-3 py-2.5">
                          <p className="font-semibold text-slate-900">{r.nama}</p>
                          <p className="text-[11px] text-slate-500">
                            {r.jumlah_usulan} usulan
                          </p>
                        </td>
                        <td className="px-3 py-2.5 text-right font-tabular">{r.jumlah_program}</td>
                        <td className="px-3 py-2.5 text-right font-tabular">{r.jumlah_kegiatan}</td>
                        <td className="px-3 py-2.5 text-right font-tabular">{r.jumlah_subkegiatan}</td>
                        <td className="whitespace-nowrap px-3 py-2.5 text-right font-tabular">{formatRupiah(r.kua_ppas)}</td>
                        <td className="whitespace-nowrap px-3 py-2.5 text-right font-tabular font-semibold text-[#1D4ED8]">
                          {formatRupiah(r.rapbd_perubahan)}
                          <span className={`block text-[11px] font-normal ${(r.selisih ?? 0) < 0 ? 'text-red-700' : 'text-slate-500'}`}>{formatPercentage(r.pct)}</span>
                        </td>
                        <td className="px-3 py-2.5 text-slate-700">{r.status_pengajuan}</td>
                        <td className="px-3 py-2.5">
                          <button
                            type="button"
                            disabled={r.jumlah_usulan === 0}
                            onClick={() => setDetailOpd(r)}
                            className="inline-flex items-center gap-1 whitespace-nowrap rounded border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40"
                          >
                            <Eye className="h-3.5 w-3.5" /> Detail
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                  <tfoot>
                    <tr className="border-t-2 border-slate-300 bg-slate-100 font-bold text-slate-900">
                      <td colSpan={2} className="px-3 py-2.5 text-right">TOTAL (seluruh hasil filter)</td>
                      <td className="px-3 py-2.5 text-right font-tabular">{opd.data!.totals.jumlah_program}</td>
                      <td className="px-3 py-2.5 text-right font-tabular">{opd.data!.totals.jumlah_kegiatan}</td>
                      <td className="px-3 py-2.5 text-right font-tabular">{opd.data!.totals.jumlah_subkegiatan}</td>
                      <td className="whitespace-nowrap px-3 py-2.5 text-right font-tabular">{formatRupiah(opd.data!.totals.kua_ppas)}</td>
                      <td className="whitespace-nowrap px-3 py-2.5 text-right font-tabular text-[#1D4ED8]">{formatRupiah(opd.data!.totals.rapbd_perubahan)}</td>
                      <td colSpan={2} className="px-3 py-2.5 text-[11px] font-semibold">
                        Selisih {opd.data!.totals.selisih === null ? '-' : formatRupiah(opd.data!.totals.selisih)} ({formatPercentage(opd.data!.totals.pct)})
                      </td>
                    </tr>
                  </tfoot>
                </table>
              </div>
              <Pagination currentPage={page} totalItems={opd.data!.total} pageSize={10} onPageChange={setPage} />
            </>
          )}
        </div>
      )}

      {/* Hierarchy tab */}
      {activeTab === 'hierarki' && (
        <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
          {hierarchyExportBlocked && (
            <p className="border-b border-slate-200 bg-amber-50 px-4 py-2 text-[11px] text-amber-900">Pilih satu SKPD pada filter untuk mengekspor rekap hierarki ke Excel/PDF.</p>
          )}
          {hierarchy.error ? (
            <ErrorState message={hierarchy.error} onRetry={hierarchy.reload} />
          ) : !hierarchy.data && hierarchy.loading ? (
            <LoadingState rows={6} />
          ) : (hierarchy.data?.data.length ?? 0) === 0 ? (
            <EmptyState title="Belum Ada Data" description="Tidak ada usulan pada filter ini." />
          ) : (
            <HierarchyTree nodes={hierarchy.data!.data} />
          )}
        </div>
      )}

      {/* Report-backed tabs (prioritas, tier, perbandingan) */}
      {activeTab !== 'opd' && activeTab !== 'hierarki' && (
        <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
          {activeTab === 'perbandingan' && (
            <div className="flex flex-wrap items-center gap-2 border-b border-slate-200 p-4 text-xs">
              <label htmlFor="tingkat" className="font-semibold text-slate-600">
                Bandingkan per:
              </label>
              <select
                id="tingkat"
                value={tingkat}
                onChange={(e) => setTingkat(e.target.value)}
                className="h-9 rounded-md border border-slate-300 bg-white px-2.5 text-xs focus:border-blue-600 focus:outline-none"
              >
                <option value="opd">SKPD</option>
                <option value="program">Program</option>
                <option value="kegiatan">Kegiatan</option>
                <option value="subkegiatan">Subkegiatan</option>
                <option value="usulan">Usulan</option>
              </select>
            </div>
          )}
          {preview.error ? (
            <ErrorState message={preview.error} onRetry={preview.reload} />
          ) : !preview.data && preview.loading ? (
            <LoadingState rows={6} />
          ) : (preview.data?.total ?? 0) === 0 ? (
            <EmptyState title="Belum Ada Data pada Filter Ini" description="Ubah status atau filter, atau tunggu SKPD menyimpan final." />
          ) : (
            <>
              <ReportTable
                columns={preview.data!.meta.columns}
                rows={preview.data!.data}
                totals={preview.data!.current_page === preview.data!.last_page ? preview.data!.meta.totals : undefined}
                totalsLabel={preview.data!.meta.totals_label}
                offset={(page - 1) * 25}
              />
              {preview.data!.current_page !== preview.data!.last_page && (
                <p className="border-t border-slate-200 bg-slate-50 px-4 py-2 text-[11px] text-slate-600">
                  Total seluruh data ({preview.data!.total} baris) ditampilkan di halaman terakhir: RAPBD {formatRupiah(Number(preview.data!.meta.totals.rapbd_perubahan ?? 0))}.
                </p>
              )}
              <Pagination currentPage={page} totalItems={preview.data!.total} pageSize={25} onPageChange={setPage} />
            </>
          )}
        </div>
      )}

      {/* SKPD detail modal */}
      <Modal
        open={detailOpd !== null}
        onClose={() => setDetailOpd(null)}
        title={detailOpd ? `Detail Anggaran ${detailOpd.nama}` : ''}
        subtitle={detailOpd ? `TA ${filters.tahun} · status: ${statusLabel(filters.status)}` : undefined}
        maxWidth="4xl"
        footer={
          detailOpd ? (
            <>
              <button
                type="button"
                disabled={exporting !== null}
                onClick={() => void handleExport('xlsx', 'opd_detail', String(detailOpd.id))}
                className="inline-flex items-center gap-1.5 rounded-md border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 disabled:opacity-50"
              >
                <FileSpreadsheet className="h-3.5 w-3.5" /> Excel
              </button>
              <button
                type="button"
                disabled={exporting !== null}
                onClick={() => void handleExport('pdf', 'opd_detail', String(detailOpd.id))}
                className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
              >
                <FileText className="h-3.5 w-3.5" /> PDF
              </button>
              <button type="button" onClick={() => setDetailOpd(null)} className="rounded-md bg-slate-800 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-900">
                Tutup
              </button>
            </>
          ) : undefined
        }
      >
        {opdDetail.loading && !opdDetail.data ? (
          <LoadingState rows={4} />
        ) : opdDetail.error ? (
          <ErrorState message={opdDetail.error} onRetry={opdDetail.reload} />
        ) : (
          <div className="space-y-3">
            <p className="text-xs text-slate-600">
              Total pagu Subkegiatan: <span className="font-tabular font-bold text-[#1D4ED8]">{formatRupiah(opdDetail.data?.totals.rapbd_perubahan ?? 0)}</span> ·{' '}
              {opdDetail.data?.totals.jumlah_usulan ?? 0} usulan
            </p>
            <div className="overflow-hidden rounded border border-slate-200">
              <HierarchyTree nodes={opdDetail.data?.data ?? []} />
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
