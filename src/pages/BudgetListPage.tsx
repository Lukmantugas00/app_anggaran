import { VERIFICATION_MENU_ENABLED } from '../lib/permissions';
import { statusLabel } from '../lib/status';
import React, { useCallback, useEffect, useMemo, useState } from 'react';
import * as XLSX from 'xlsx';
import { Check, ChevronDown, ChevronRight, Download, Edit2, Eye, Link2, Plus, RotateCcw, Search, Trash2, X } from 'lucide-react';
import { ConfirmDialog } from '../components/ui/ConfirmDialog';
import { HighlightText } from '../components/ui/HighlightText';
import { Modal } from '../components/ui/Modal';
import { Pagination } from '../components/ui/Pagination';
import { EmptyState, ErrorState, LoadingState } from '../components/ui/StateViews';
import { StatusBadge } from '../components/ui/StatusBadge';
import { EntryHistoryItem, useApp } from '../context/AppContext';
import { errorMessage } from '../lib/api';
import {
  BudgetEntryFilters,
  fetchAllBudgetEntries,
  fetchBudgetEntry,
  useBudgetEntriesPage,
  useDebouncedValue,
} from '../lib/useBudgetEntriesPage';
import { BudgetEntry } from '../types/budget';
import {
  calculateDiffAndPct,
  formatDateTimeID,
  formatPercentage,
  formatRupiah,
} from '../utils/format';

interface BudgetListPageProps {
  mode: 'all' | 'draft';
}

export function BudgetListPage({ mode }: BudgetListPageProps) {
  const {
    config,
    currentUser,
    budgetVersion,
    deleteBudgetEntry,
    fetchEntryHistory,
    hasPermission,
    startNewEntry,
    startEditEntry,
    tahunAnggaran,
    opdList,
    prioritasNasional,
    prioritasProvinsi,
    prioritasKabupaten,
    programList,
    kegiatanList,
    subkegiatanList,
    indikatorList,
    canAccessRoute,
    focusedRecordId,
    setFocusedRecordId,
  } = useApp();

  const readUrlFilters = useCallback(
    (currentMode: 'all' | 'draft') => {
      if (typeof window === 'undefined') {
        return {
          q: '',
          pn: 'ALL',
          status: currentMode === 'draft' ? 'Draft' : 'ALL',
          tahun: config.fiscalYear,
          opd: 'ALL',
          page: 1,
          view: 'compact' as 'compact' | 'full',
        };
      }
      const params = new URLSearchParams(window.location.search);
      const parsedPage = Number.parseInt(params.get('page') || '1', 10);
      const urlStatus = params.get('status');
      const validStatuses = ['ALL', 'Draft', 'Diajukan', 'Dikembalikan', 'Disetujui'];
      const urlView = params.get('view') === 'full' ? 'full' : 'compact';

      return {
        q: params.get('q') || '',
        pn: params.get('pn') || 'ALL',
        status:
          currentMode === 'draft'
            ? 'Draft'
            : urlStatus && validStatuses.includes(urlStatus)
            ? urlStatus
            : 'ALL',
        tahun: params.get('tahun') || config.fiscalYear,
        opd: params.get('opd') || 'ALL',
        page: Number.isNaN(parsedPage) || parsedPage < 1 ? 1 : parsedPage,
        view: urlView as 'compact' | 'full',
      };
    },
    [config.fiscalYear]
  );

  const initialFilters = useMemo(() => readUrlFilters(mode), [readUrlFilters, mode]);

  const [search, setSearch] = useState(initialFilters.q);
  const [filterPriority, setFilterPriority] = useState(initialFilters.pn);
  const [filterStatus, setFilterStatus] = useState(initialFilters.status);
  const [filterYear, setFilterYear] = useState(initialFilters.tahun);
  const [filterOpd, setFilterOpd] = useState(initialFilters.opd);
  const [page, setPage] = useState(initialFilters.page);
  const [tableView, setTableView] = useState<'compact' | 'full'>(initialFilters.view);
  const pageSize = 8;

  const [copiedLink, setCopiedLink] = useState(false);
  const [expandedRows, setExpandedRows] = useState<Record<string, boolean>>({});
  const [detailEntry, setDetailEntry] = useState<BudgetEntry | null>(null);
  const [highlightedId, setHighlightedId] = useState<string | null>(null);
  const [deleteId, setDeleteId] = useState<string | null>(null);

  const toggleRowExpand = (id: string) => {
    setExpandedRows((prev) => ({
      ...prev,
      [id]: !prev[id],
    }));
  };

  // Sync state when switching between 'all' (Daftar Data) and 'draft' (Draft)
  useEffect(() => {
    const next = readUrlFilters(mode);
    setSearch(next.q);
    setFilterPriority(next.pn);
    setFilterStatus(next.status);
    setFilterYear(next.tahun);
    setFilterOpd(next.opd);
    setPage(next.page);
    setTableView(next.view);
  }, [mode, readUrlFilters]);

  // Listen for browser back/forward navigation
  useEffect(() => {
    const onPopState = () => {
      const next = readUrlFilters(mode);
      setSearch(next.q);
      setFilterPriority(next.pn);
      setFilterStatus(next.status);
      setFilterYear(next.tahun);
      setFilterOpd(next.opd);
      setPage(next.page);
      setTableView(next.view);
    };
    window.addEventListener('popstate', onPopState);
    return () => window.removeEventListener('popstate', onPopState);
  }, [mode, readUrlFilters]);

  // Persist current filters to URL query parameters
  useEffect(() => {
    if (typeof window === 'undefined') return;
    const url = new URL(window.location.href);

    if (search.trim()) url.searchParams.set('q', search.trim());
    else url.searchParams.delete('q');

    if (filterPriority !== 'ALL') url.searchParams.set('pn', filterPriority);
    else url.searchParams.delete('pn');

    if (mode === 'all') {
      if (filterStatus !== 'ALL') url.searchParams.set('status', filterStatus);
      else url.searchParams.delete('status');
    }

    if (filterYear !== config.fiscalYear) url.searchParams.set('tahun', filterYear);
    else url.searchParams.delete('tahun');

    if (config.opdEnabled && filterOpd !== 'ALL') url.searchParams.set('opd', filterOpd);
    else url.searchParams.delete('opd');

    if (page > 1) url.searchParams.set('page', String(page));
    else url.searchParams.delete('page');

    if (tableView === 'full') url.searchParams.set('view', 'full');
    else url.searchParams.delete('view');

    window.history.replaceState({}, '', url.toString());
  }, [
    search,
    filterPriority,
    filterStatus,
    filterYear,
    filterOpd,
    page,
    tableView,
    mode,
    config.fiscalYear,
    config.opdEnabled,
  ]);

  useEffect(() => {
    if (!focusedRecordId) return;
    const id = focusedRecordId;
    setFocusedRecordId(null);
    fetchBudgetEntry(id)
      .then((match) => {
        setFilterStatus(mode === 'draft' ? 'Draft' : 'ALL');
        setFilterPriority('ALL');
        setFilterOpd('ALL');
        setFilterYear(match.tahun);
        setSearch('');
        setPage(1);
        setDetailEntry(match);
        setHighlightedId(match.id);
      })
      .catch(() => undefined);
  }, [focusedRecordId, setFocusedRecordId, mode]);

  const lookup = useMemo(() => {
    const getPn = (id: string) => prioritasNasional.find((x) => x.id === id);
    const getPp = (id: string) => prioritasProvinsi.find((x) => x.id === id);
    const getPk = (id: string) => prioritasKabupaten.find((x) => x.id === id);
    const getProg = (id: string) => programList.find((x) => x.id === id);
    const getKeg = (id: string) => kegiatanList.find((x) => x.id === id);
    const getSub = (id: string) => subkegiatanList.find((x) => x.id === id);
    const getInd = (id: string) => indikatorList.find((x) => x.id === id);
    const getOpd = (id: string) => opdList.find((x) => x.id === id);
    return { getPn, getPp, getPk, getProg, getKeg, getSub, getInd, getOpd };
  }, [
    prioritasNasional,
    prioritasProvinsi,
    prioritasKabupaten,
    programList,
    kegiatanList,
    subkegiatanList,
    indikatorList,
    opdList,
  ]);

  const debouncedSearch = useDebouncedValue(search);

  /** Server-side filters; search covers SKPD, priorities, program/kegiatan/subkegiatan, pelaksana, sumber dana, status. */
  const serverFilters = useMemo<BudgetEntryFilters>(
    () => ({
      search: debouncedSearch,
      status: mode === 'draft' ? 'Draft' : filterStatus !== 'ALL' ? filterStatus : undefined,
      tahun: filterYear !== 'ALL' ? filterYear : undefined,
      prioritasNasionalId: filterPriority !== 'ALL' ? filterPriority : undefined,
      opdId: config.opdEnabled && filterOpd !== 'ALL' ? filterOpd : undefined,
    }),
    [debouncedSearch, mode, filterStatus, filterYear, filterPriority, config.opdEnabled, filterOpd]
  );

  const {
    rows: paginated,
    total: totalFiltered,
    lastPage,
    loading: listLoading,
    error: listError,
    reload: reloadList,
  } = useBudgetEntriesPage(serverFilters, page, pageSize, budgetVersion);

  // After a delete or filter change the current page may no longer exist.
  useEffect(() => {
    if (!listLoading && page > lastPage) setPage(lastPage);
  }, [listLoading, page, lastPage]);

  const [exporting, setExporting] = useState(false);

  /** Mirrors backend rules: only the operator who created an entry edits it, while Draft/Dikembalikan. */
  const isOwner = (entry: BudgetEntry) => !entry.createdById || entry.createdById === currentUser?.id;
  const canEditEntry = (entry: BudgetEntry) =>
    hasPermission('budget.update') && isOwner(entry) && (entry.status === 'Draft' || entry.status === 'Dikembalikan');
  const canDeleteEntry = (entry: BudgetEntry) =>
    hasPermission('budget.delete') && isOwner(entry) && entry.status === 'Draft';

  // Detail modal: rincian & change history are loaded from the server when it opens.
  const [detailFull, setDetailFull] = useState<BudgetEntry | null>(null);
  const [detailHistory, setDetailHistory] = useState<EntryHistoryItem[]>([]);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detailError, setDetailError] = useState<string | null>(null);
  useEffect(() => {
    if (!detailEntry) {
      setDetailFull(null);
      setDetailHistory([]);
      setDetailError(null);
      return;
    }
    let cancelled = false;
    setDetailLoading(true);
    setDetailError(null);
    Promise.all([fetchBudgetEntry(detailEntry.id), fetchEntryHistory(detailEntry.id)])
      .then(([full, history]) => {
        if (cancelled) return;
        setDetailFull(full);
        setDetailHistory(history);
      })
      .catch((err) => {
        if (!cancelled) setDetailError(errorMessage(err, 'Rincian dan riwayat gagal dimuat.'));
      })
      .finally(() => {
        if (!cancelled) setDetailLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [detailEntry, fetchEntryHistory]);

  const [actionError, setActionError] = useState<string | null>(null);
  const [actionNotice, setActionNotice] = useState<string | null>(null);

  const handleDelete = async (id: string) => {
    setActionError(null);
    setActionNotice(null);
    try {
      await deleteBudgetEntry(id);
      setActionNotice('Draft berhasil dihapus.');
    } catch (err) {
      setActionError(errorMessage(err, 'Draft gagal dihapus.'));
    }
  };

  const handleExportExcel = async () => {
    if (exporting) return;
    setExporting(true);
    setActionError(null);
    let filtered: BudgetEntry[];
    try {
      filtered = await fetchAllBudgetEntries(serverFilters);
    } catch (err) {
      setActionError(errorMessage(err, 'Data untuk export gagal dimuat.'));
      setExporting(false);
      return;
    }
    setExporting(false);
    const rows = filtered.map((e, idx) => {
      const pn = lookup.getPn(e.prioritasNasionalId);
      const pp = lookup.getPp(e.prioritasProvinsiId);
      const pk = lookup.getPk(e.prioritasKabupatenId);
      const prog = lookup.getProg(e.programId);
      const keg = lookup.getKeg(e.kegiatanId);
      const sub = lookup.getSub(e.subkegiatanId);
      const opd = lookup.getOpd(e.opdId);
      const subDelta = calculateDiffAndPct(e.kuaPpas.subkegiatan, e.rapbdPerubahan.subkegiatan);

      return {
        No: idx + 1,
        Tahun: e.tahun,
        ...(config.opdEnabled ? { SKPD: opd?.nama || '-' } : {}),
        'Pelaksana SKPD': e.pelaksanaOpd || opd?.nama || '-',
        // 'Sumber Dana': e.sumberDana || 'APBD / DAU (Umum)', // disembunyikan sementara
        'Prioritas Nasional': pn ? `${pn.kode} - ${pn.nama}` : '-',
        'Prioritas Provinsi': pp ? `${pp.kode} - ${pp.nama}` : '-',
        'Prioritas Kabupaten': pk ? `${pk.kode} - ${pk.nama}` : '-',
        Program: prog ? `${prog.kode} - ${prog.nama}` : '-',
        Kegiatan: keg ? `${keg.kode} - ${keg.nama}` : '-',
        Subkegiatan: sub ? `${sub.kode} - ${sub.nama}` : '-',
        'KUA PPAS Program': e.kuaPpas.program,
        'KUA PPAS Kegiatan': e.kuaPpas.kegiatan,
        'KUA PPAS Subkegiatan': e.kuaPpas.subkegiatan,
        'RAPBD Perubahan Program': e.rapbdPerubahan.program ?? '',
        'RAPBD Perubahan Kegiatan': e.rapbdPerubahan.kegiatan ?? '',
        'RAPBD Perubahan Subkegiatan': e.rapbdPerubahan.subkegiatan ?? '',
        'Selisih Subkegiatan': subDelta.diff ?? '',
        Status: statusLabel(e.status),
      };
    });

    const worksheet = XLSX.utils.json_to_sheet(rows);
    const workbook = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(workbook, worksheet, 'Data Anggaran');
    XLSX.writeFile(workbook, `Daftar_Data_RAPBD_Perubahan_${config.fiscalYear}.xlsx`);
  };

  const hasActiveFilters =
    search.trim() !== '' ||
    filterPriority !== 'ALL' ||
    (mode === 'all' && filterStatus !== 'ALL') ||
    filterYear !== config.fiscalYear ||
    (config.opdEnabled && filterOpd !== 'ALL');

  const handleResetFilters = () => {
    setSearch('');
    setFilterPriority('ALL');
    setFilterStatus(mode === 'draft' ? 'Draft' : 'ALL');
    setFilterYear(config.fiscalYear);
    setFilterOpd('ALL');
    setPage(1);
  };

  const handleCopyShareLink = async () => {
    try {
      await navigator.clipboard.writeText(window.location.href);
      setCopiedLink(true);
      setTimeout(() => setCopiedLink(false), 2000);
    } catch {
      // Clipboard fallback ignored if blocked in non-HTTPS frame
      setCopiedLink(true);
      setTimeout(() => setCopiedLink(false), 2000);
    }
  };

  return (
    <div className="space-y-5">
      {/* Header */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-xl font-bold text-slate-900">
            {mode === 'draft' ? 'Daftar Draft Data Anggaran' : 'Daftar Data Anggaran RAPBD/RKA'}
          </h1>
          <p className="mt-1 text-xs text-slate-500">
            {mode === 'draft'
              ? 'Kumpulan data anggaran yang masih berstatus Draft dan belum diajukan ke verifikator.'
              : 'Tabel lengkap keterkaitan prioritas, program, kegiatan, subkegiatan, serta pagu KUA PPAS dan RAPBD/RKA Perubahan.'}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2 shrink-0">
          <button
            type="button"
            onClick={handleCopyShareLink}
            title="Salin tautan tampilan terfilter untuk dibagikan"
            className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 whitespace-nowrap"
          >
            {copiedLink ? (
              <>
                <Check className="h-3.5 w-3.5 text-emerald-600" />
                <span className="text-emerald-700">Tautan Tersalin</span>
              </>
            ) : (
              <>
                <Link2 className="h-3.5 w-3.5" />
                <span>Salin Tautan</span>
              </>
            )}
          </button>
          <button
            type="button"
            onClick={() => void handleExportExcel()}
            disabled={exporting}
            className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 whitespace-nowrap disabled:opacity-60"
          >
            <Download className="h-3.5 w-3.5" />
            <span>{exporting ? 'Menyiapkan...' : 'Export Excel'}</span>
          </button>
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

      {actionError && (
        <p className="rounded-md border border-red-200 bg-red-50 px-4 py-2.5 text-xs text-red-800">{actionError}</p>
      )}
      {actionNotice && !actionError && (
        <p className="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs text-emerald-800">
          {actionNotice}
        </p>
      )}

      {/* Filters */}
      <div className="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
          <div className="relative lg:col-span-2">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              type="text"
              aria-label="Cari data anggaran"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
              placeholder="Cari prioritas, program, kegiatan, subkegiatan, kode, nominal..."
              className="w-full rounded-md border border-slate-300 py-2 pl-9 pr-8 text-xs text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100"
            />
            {search && (
              <button
                type="button"
                aria-label="Bersihkan pencarian"
                onClick={() => {
                  setSearch('');
                  setPage(1);
                }}
                className="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
              >
                <X className="h-3.5 w-3.5" />
              </button>
            )}
          </div>

          <select
            aria-label="Filter Prioritas Nasional"
            value={filterPriority}
            onChange={(e) => {
              setFilterPriority(e.target.value);
              setPage(1);
            }}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 focus:border-blue-600 focus:outline-none"
          >
            <option value="ALL">Semua Prioritas Nasional</option>
            {prioritasNasional.map((p) => (
              <option key={p.id} value={p.id}>
                {p.kode} · {p.nama}
              </option>
            ))}
          </select>

          {mode === 'all' && (
            <select
              aria-label="Filter Status"
              value={filterStatus}
              onChange={(e) => {
                setFilterStatus(e.target.value);
                setPage(1);
              }}
              className="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 focus:border-blue-600 focus:outline-none"
            >
              <option value="ALL">Semua Status</option>
              <option value="Draft">Draft</option>
              {VERIFICATION_MENU_ENABLED && <option value="Diajukan">Menunggu Verifikasi</option>}
              {VERIFICATION_MENU_ENABLED && <option value="Dikembalikan">Dikembalikan</option>}
              <option value="Disetujui">{statusLabel('Disetujui')}</option>
            </select>
          )}

          <select
            aria-label="Filter Tahun Anggaran"
            value={filterYear}
            onChange={(e) => {
              setFilterYear(e.target.value);
              setPage(1);
            }}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 focus:border-blue-600 focus:outline-none"
          >
            <option value="ALL">Semua Tahun</option>
            {tahunAnggaran.map((t) => (
              <option key={t.id} value={t.tahun}>
                TA {t.tahun}
              </option>
            ))}
          </select>

          {config.opdEnabled && (
            <select
              aria-label="Filter SKPD"
              value={filterOpd}
              onChange={(e) => {
                setFilterOpd(e.target.value);
                setPage(1);
              }}
              className="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 focus:border-blue-600 focus:outline-none"
            >
              <option value="ALL">Semua SKPD</option>
              {opdList.map((o) => (
                <option key={o.id} value={o.id}>
                  {o.nama}
                </option>
              ))}
            </select>
          )}
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3 text-xs">
          <div className="flex flex-wrap items-center gap-3">
            <span className="text-slate-500 tabular-nums">
              Menampilkan <strong className="text-slate-900">{totalFiltered}</strong> data
              {hasActiveFilters ? ' sesuai filter aktif' : ''}
            </span>
            {hasActiveFilters && (
              <button
                type="button"
                onClick={handleResetFilters}
                className="inline-flex items-center gap-1 font-semibold text-blue-700 hover:text-blue-900 hover:underline whitespace-nowrap"
              >
                <RotateCcw className="h-3 w-3" />
                <span>Reset Filter</span>
              </button>
            )}
          </div>

          {/* Mode Tampilan Ringkas / Lengkap */}
          <div
            role="tablist"
            aria-label="Mode tampilan tabel"
            className="inline-flex items-center gap-1 rounded-lg bg-slate-100 p-1"
          >
            <button
              type="button"
              role="tab"
              aria-selected={tableView === 'compact'}
              onClick={() => setTableView('compact')}
              className={`rounded-md px-3 py-1 text-xs font-medium transition-colors whitespace-nowrap shrink-0 ${
                tableView === 'compact'
                  ? 'bg-white font-semibold text-slate-900 shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Ringkas (Fokus Input)
            </button>
            <button
              type="button"
              role="tab"
              aria-selected={tableView === 'full'}
              onClick={() => setTableView('full')}
              className={`rounded-md px-3 py-1 text-xs font-medium transition-colors whitespace-nowrap shrink-0 ${
                tableView === 'full'
                  ? 'bg-white font-semibold text-slate-900 shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Tampilan Lengkap
            </button>
          </div>
        </div>
      </div>

      {/* Table */}
      {listLoading && paginated.length === 0 ? (
        <LoadingState rows={pageSize} />
      ) : listError ? (
        <ErrorState message={listError} onRetry={reloadList} />
      ) : totalFiltered === 0 ? (
        <EmptyState
          title="Belum Ada Data Sesuai Filter"
          description="Tidak ada data anggaran yang cocok dengan pencarian atau filter yang dipilih."
          actionLabel={canAccessRoute('data-input') ? 'Input Data Baru' : undefined}
          onAction={canAccessRoute('data-input') ? startNewEntry : undefined}
        />
      ) : (
        <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
          <div className="gov-scrollbar overflow-x-auto">
            <table
              className={`w-full border-collapse text-left text-xs ${
                tableView === 'compact' ? 'min-w-[980px]' : 'min-w-[1280px]'
              }`}
            >
              <thead>
                <tr className="border-b border-slate-200 bg-slate-50 text-slate-600">
                  <th className="w-10 px-2 py-3 text-center font-semibold">
                    <span className="sr-only">Rincian</span>
                  </th>
                  <th className="px-3 py-3 font-semibold w-12">No.</th>
                  {config.opdEnabled && <th className="px-3 py-3 font-semibold w-28">SKPD</th>}
                  <th
                    className={`px-3 py-3 font-semibold ${
                      tableView === 'compact' ? 'w-44' : 'w-56'
                    }`}
                  >
                    Prioritas (Nas / Prov / Kab)
                  </th>
                  {tableView === 'full' ? (
                    <>
                      <th className="px-3 py-3 font-semibold w-52">Uraian Program</th>
                      <th className="px-3 py-3 font-semibold w-52">Uraian Kegiatan</th>
                      <th className="px-3 py-3 font-semibold w-56">Uraian Sub Kegiatan</th>
                    </>
                  ) : (
                    <th className="px-3 py-3 font-semibold min-w-[240px]">
                      Uraian Sub Kegiatan / Program
                    </th>
                  )}
                  <th className="px-3 py-3 font-semibold text-right w-36">
                    Pagu KUA PPAS (Subkeg.)
                  </th>
                  <th className="px-3 py-3 font-semibold text-right w-40">
                    Pagu Perubahan (Subkeg.)
                  </th>
                  <th className="px-3 py-3 font-semibold text-right w-32">Selisih</th>
                  <th className="sticky right-[112px] z-10 w-[144px] min-w-[144px] border-l border-slate-200/80 bg-slate-50 px-3 py-3 font-semibold shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.08)]">
                    Status
                  </th>
                  <th className="sticky right-0 z-10 w-[112px] min-w-[112px] bg-slate-50 px-3 py-3 text-right font-semibold">
                    Aksi
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {paginated.map((entry, idx) => {
                  const pn = lookup.getPn(entry.prioritasNasionalId);
                  const pp = lookup.getPp(entry.prioritasProvinsiId);
                  const pk = lookup.getPk(entry.prioritasKabupatenId);
                  const prog = lookup.getProg(entry.programId);
                  const keg = lookup.getKeg(entry.kegiatanId);
                  const sub = lookup.getSub(entry.subkegiatanId);
                  const indSub = lookup.getInd(entry.indikatorSubkegiatanId);
                  const opd = lookup.getOpd(entry.opdId);
                  const delta = calculateDiffAndPct(
                    entry.kuaPpas.subkegiatan,
                    entry.rapbdPerubahan.subkegiatan
                  );
                  const isExpanded = Boolean(expandedRows[entry.id]);
                  const sumberDanaText = entry.sumberDana || 'APBD / DAU (Umum)';
                  const pelaksanaOpdText = entry.pelaksanaOpd || opd?.nama || '-';
                  const expandedColSpan =
                    tableView === 'compact'
                      ? config.opdEnabled
                        ? 10
                        : 9
                      : config.opdEnabled
                      ? 12
                      : 11;

                  const stickyBgClass =
                    highlightedId === entry.id
                      ? 'bg-blue-50'
                      : isExpanded
                      ? 'bg-slate-50'
                      : 'bg-white group-hover:bg-slate-50';

                  return (
                    <React.Fragment key={entry.id}>
                      <tr
                        className={`group transition-colors hover:bg-slate-50/80 ${
                          highlightedId === entry.id
                            ? 'bg-blue-50/70'
                            : isExpanded
                            ? 'bg-slate-50/60'
                            : ''
                        }`}
                      >
                        <td className="px-2 py-3 text-center align-top">
                          <button
                            type="button"
                            onClick={() => toggleRowExpand(entry.id)}
                            aria-expanded={isExpanded}
                            aria-label={
                              isExpanded
                                ? `Tutup rincian tambahan baris ${entry.nomorUrut}`
                                : `Lihat rincian tambahan baris ${entry.nomorUrut}`
                            }
                            title={
                              isExpanded
                                ? 'Tutup rincian tambahan'
                                : 'Lihat Prioritas Lengkap & Pelaksana SKPD'
                            }
                            className={`inline-flex h-6 w-6 items-center justify-center rounded border transition-colors ${
                              isExpanded
                                ? 'border-blue-300 bg-blue-50 text-blue-700'
                                : 'border-slate-200 bg-white text-slate-500 hover:bg-slate-100 hover:text-slate-800'
                            }`}
                          >
                            {isExpanded ? (
                              <ChevronDown className="h-3.5 w-3.5" />
                            ) : (
                              <ChevronRight className="h-3.5 w-3.5" />
                            )}
                          </button>
                        </td>
                        <td className="px-3 py-3 font-tabular text-slate-500 align-top">
                          {(page - 1) * pageSize + idx + 1}
                        </td>
                        {config.opdEnabled && (
                          <td className="px-3 py-3 align-top font-semibold text-slate-800 min-w-[10rem]">
                            <HighlightText text={opd?.nama || '-'} query={search} />
                          </td>
                        )}
                        <td
                          className="px-3 py-3 align-top text-slate-700"
                          title={`PN: ${pn?.kode || '-'} · ${pn?.nama || '-'}\nPP: ${pp?.kode || '-'} · ${pp?.nama || '-'}\nPK: ${pk?.kode || '-'} · ${pk?.nama || '-'}`}
                        >
                          {tableView === 'compact' ? (
                            <div>
                              <p className="font-tabular text-[11px] font-semibold text-blue-800 whitespace-nowrap">
                                <HighlightText text={pn?.kode} query={search} />
                                <span aria-hidden="true" className="mx-1 text-slate-300">
                                  ·
                                </span>
                                <HighlightText text={pp?.kode} query={search} />
                                <span aria-hidden="true" className="mx-1 text-slate-300">
                                  ·
                                </span>
                                <HighlightText text={pk?.kode} query={search} />
                              </p>
                              <p className="mt-0.5 line-clamp-1 text-[11px] text-slate-500">
                                <HighlightText text={pk?.nama} query={search} />
                              </p>
                            </div>
                          ) : (
                            <div className="space-y-1 text-[11px]">
                              <p className="line-clamp-1">
                                <span className="font-tabular font-semibold text-blue-800">
                                  <HighlightText text={pn?.kode} query={search} />
                                </span>{' '}
                                <HighlightText text={pn?.nama} query={search} />
                              </p>
                              <p className="line-clamp-1 text-slate-600">
                                <span className="font-tabular font-semibold text-blue-800">
                                  <HighlightText text={pp?.kode} query={search} />
                                </span>{' '}
                                <HighlightText text={pp?.nama} query={search} />
                              </p>
                              <p className="line-clamp-1 text-slate-600">
                                <span className="font-tabular font-semibold text-blue-800">
                                  <HighlightText text={pk?.kode} query={search} />
                                </span>{' '}
                                <HighlightText text={pk?.nama} query={search} />
                              </p>
                            </div>
                          )}
                        </td>

                        {tableView === 'full' ? (
                          <>
                            <td className="px-3 py-3 align-top text-slate-800">
                              <p className="font-tabular text-[11px] text-slate-500">
                                <HighlightText text={prog?.kode} query={search} />
                              </p>
                              <p className="font-medium line-clamp-2">
                                <HighlightText text={prog?.nama} query={search} />
                              </p>
                            </td>
                            <td className="px-3 py-3 align-top text-slate-800">
                              <p className="font-tabular text-[11px] text-slate-500">
                                <HighlightText text={keg?.kode} query={search} />
                              </p>
                              <p className="font-medium line-clamp-2">
                                <HighlightText text={keg?.nama} query={search} />
                              </p>
                            </td>
                            <td className="px-3 py-3 align-top text-slate-900">
                              <p className="font-tabular text-[11px] text-slate-500">
                                <HighlightText text={sub?.kode} query={search} />
                              </p>
                              <p className="font-semibold line-clamp-2">
                                <HighlightText text={sub?.nama} query={search} />
                              </p>
                            </td>
                          </>
                        ) : (
                          <td className="px-3 py-3 align-top text-slate-900">
                            <p className="font-tabular text-[11px] text-slate-500">
                              <HighlightText text={sub?.kode} query={search} />
                            </p>
                            <p className="font-semibold line-clamp-2">
                              <HighlightText text={sub?.nama} query={search} />
                            </p>
                            <p className="mt-0.5 text-[11px] text-slate-500 line-clamp-1">
                              <HighlightText text={prog?.kode} query={search} /> ·{' '}
                              <HighlightText text={prog?.nama} query={search} />
                            </p>
                          </td>
                        )}

                        <td className="px-3 py-3 align-top text-right font-tabular text-slate-800 whitespace-nowrap">
                          <HighlightText
                            text={formatRupiah(entry.kuaPpas.subkegiatan)}
                            query={search}
                          />
                        </td>
                        <td className="px-3 py-3 align-top text-right font-tabular font-semibold text-blue-800 whitespace-nowrap">
                          <HighlightText
                            text={
                              entry.rapbdPerubahan.subkegiatan !== null
                                ? formatRupiah(entry.rapbdPerubahan.subkegiatan)
                                : 'Belum diisi'
                            }
                            query={search}
                          />
                        </td>
                        <td className="px-3 py-3 align-top text-right font-tabular whitespace-nowrap">
                          {delta.diff === null ? (
                            <span className="text-slate-400">-</span>
                          ) : (
                            <div>
                              <p
                                className={`font-semibold ${
                                  delta.diff > 0
                                    ? 'text-emerald-700'
                                    : delta.diff < 0
                                    ? 'text-red-700'
                                    : 'text-slate-700'
                                }`}
                              >
                                {delta.diff > 0 ? '+' : ''}
                                {formatRupiah(delta.diff)}
                              </p>
                              <p className="text-[11px] text-slate-500">
                                {formatPercentage(delta.pct)}
                              </p>
                            </div>
                          )}
                        </td>
                        <td
                          className={`sticky right-[112px] z-10 w-[144px] min-w-[144px] border-l border-slate-200/80 px-3 py-3 align-top shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.08)] transition-colors ${stickyBgClass}`}
                        >
                          <StatusBadge status={entry.status} />
                        </td>
                        <td
                          className={`sticky right-0 z-10 w-[112px] min-w-[112px] px-3 py-3 align-top transition-colors ${stickyBgClass}`}
                        >
                          <div className="flex items-center justify-end gap-1">
                            <button
                              type="button"
                              onClick={() => setDetailEntry(entry)}
                              title="Detail Data"
                              className="rounded border border-slate-200 bg-white p-1.5 text-slate-600 hover:bg-slate-100"
                            >
                              <Eye className="h-3.5 w-3.5" />
                            </button>
                            {canEditEntry(entry) && (
                              <button
                                type="button"
                                onClick={() => startEditEntry(entry.id)}
                                title="Edit Data"
                                className="rounded border border-slate-200 bg-white p-1.5 text-blue-700 hover:bg-blue-50"
                              >
                                <Edit2 className="h-3.5 w-3.5" />
                              </button>
                            )}
                            {canDeleteEntry(entry) && (
                              <button
                                type="button"
                                onClick={() => setDeleteId(entry.id)}
                                title="Hapus Draft"
                                className="rounded border border-slate-200 bg-white p-1.5 text-red-600 hover:bg-red-50"
                              >
                                <Trash2 className="h-3.5 w-3.5" />
                              </button>
                            )}
                          </div>
                        </td>
                      </tr>
                      {isExpanded && (
                        <tr className="bg-slate-50/80">
                          <td
                            colSpan={expandedColSpan}
                            className="border-t border-slate-100 px-5 py-4"
                          >
                            <div className="space-y-4">
                              {/* Penyelarasan Prioritas & Kegiatan Lengkap */}
                              <div className="grid grid-cols-1 gap-3 border-b border-slate-200/80 pb-3.5 md:grid-cols-4">
                                <div>
                                  <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    Prioritas Nasional
                                  </p>
                                  <p className="mt-0.5 text-slate-800">
                                    <span className="font-tabular font-semibold text-blue-800">
                                      <HighlightText text={pn?.kode} query={search} />
                                    </span>{' '}
                                    · <HighlightText text={pn?.nama} query={search} />
                                  </p>
                                </div>
                                <div className="md:border-l md:border-slate-200 md:pl-3">
                                  <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    Prioritas Provinsi
                                  </p>
                                  <p className="mt-0.5 text-slate-800">
                                    <span className="font-tabular font-semibold text-blue-800">
                                      <HighlightText text={pp?.kode} query={search} />
                                    </span>{' '}
                                    · <HighlightText text={pp?.nama} query={search} />
                                  </p>
                                </div>
                                <div className="md:border-l md:border-slate-200 md:pl-3">
                                  <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    Prioritas Kabupaten
                                  </p>
                                  <p className="mt-0.5 text-slate-800">
                                    <span className="font-tabular font-semibold text-blue-800">
                                      <HighlightText text={pk?.kode} query={search} />
                                    </span>{' '}
                                    · <HighlightText text={pk?.nama} query={search} />
                                  </p>
                                </div>
                                <div className="md:border-l md:border-slate-200 md:pl-3">
                                  <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    Kegiatan
                                  </p>
                                  <p className="mt-0.5 text-slate-800">
                                    <span className="font-tabular font-semibold text-slate-600">
                                      <HighlightText text={keg?.kode} query={search} />
                                    </span>{' '}
                                    · <HighlightText text={keg?.nama} query={search} />
                                  </p>
                                </div>
                              </div>

                              {/* Sumber Dana, Pelaksana SKPD, Pagu Program/Kegiatan, Indikator */}
                              <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                                {false && (
                                  <div className="space-y-1">
                                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                      Sumber Dana
                                    </p>
                                    <p className="font-semibold text-slate-900">
                                      <HighlightText text={sumberDanaText} query={search} />
                                    </p>
                                    <p className="text-[11px] text-slate-500 font-tabular">
                                      Tahun Anggaran {entry.tahun}
                                    </p>
                                  </div>
                                )}

                                <div className="space-y-1 xl:border-l xl:border-slate-200 xl:pl-4">
                                  <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    Pelaksana SKPD
                                  </p>
                                  <p className="font-semibold text-slate-900">
                                    <HighlightText text={pelaksanaOpdText} query={search} />
                                  </p>
                                </div>

                                <div className="space-y-1 xl:border-l xl:border-slate-200 xl:pl-4">
                                  <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    Pagu Program & Kegiatan
                                  </p>
                                  <div className="space-y-0.5 text-[11px] font-tabular">
                                    <p className="text-slate-600">
                                      <span className="font-sans font-medium text-slate-700">
                                        Program:
                                      </span>{' '}
                                      {formatRupiah(entry.kuaPpas.program)} {'->'}{' '}
                                      <span className="font-semibold text-blue-800">
                                        {entry.rapbdPerubahan.program !== null
                                          ? formatRupiah(entry.rapbdPerubahan.program)
                                          : 'Belum diisi'}
                                      </span>
                                    </p>
                                    <p className="text-slate-600">
                                      <span className="font-sans font-medium text-slate-700">
                                        Kegiatan:
                                      </span>{' '}
                                      {formatRupiah(entry.kuaPpas.kegiatan)} {'->'}{' '}
                                      <span className="font-semibold text-blue-800">
                                        {entry.rapbdPerubahan.kegiatan !== null
                                          ? formatRupiah(entry.rapbdPerubahan.kegiatan)
                                          : 'Belum diisi'}
                                      </span>
                                    </p>
                                  </div>
                                </div>

                                <div className="space-y-1 xl:border-l xl:border-slate-200 xl:pl-4">
                                  <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    Indikator & Keterangan
                                  </p>
                                  {indSub ? (
                                    <p className="text-slate-800">
                                      {indSub.nama}{' '}
                                      <span className="font-tabular text-slate-500">
                                        ({indSub.target} {indSub.satuan})
                                      </span>
                                    </p>
                                  ) : (
                                    <p className="text-slate-500">Indikator subkegiatan belum tersedia</p>
                                  )}
                                  <p className="text-[11px] text-slate-500 line-clamp-2">
                                    {entry.catatanOperator || 'Tidak ada catatan operator'} · Diperbarui{' '}
                                    <span className="font-tabular">
                                      {formatDateTimeID(entry.updatedAt)}
                                    </span>
                                  </p>
                                </div>
                              </div>
                            </div>
                          </td>
                        </tr>
                      )}
                    </React.Fragment>
                  );
                })}
              </tbody>
            </table>
          </div>
          <Pagination
            currentPage={page}
            totalItems={totalFiltered}
            pageSize={pageSize}
            onPageChange={setPage}
          />
        </div>
      )}

      {/* Detail Modal */}
      <Modal
        open={detailEntry !== null}
        onClose={() => setDetailEntry(null)}
        title={detailEntry ? `Detail Usulan Anggaran #${detailEntry.nomorUrut}` : ''}
        subtitle={
          detailEntry
            ? `Diperbarui: ${formatDateTimeID(detailEntry.updatedAt)} · Oleh: ${detailEntry.createdBy}`
            : ''
        }
        maxWidth="2xl"
        footer={
          <>
            {detailEntry && canEditEntry(detailEntry) && (
              <button
                type="button"
                onClick={() => {
                  const id = detailEntry.id;
                  setDetailEntry(null);
                  startEditEntry(id);
                }}
                className="rounded-md border border-blue-200 bg-blue-50 px-4 py-2 text-xs font-semibold text-blue-800 hover:bg-blue-100"
              >
                Edit Data Ini
              </button>
            )}
            <button
              type="button"
              onClick={() => setDetailEntry(null)}
              className="rounded-md bg-slate-800 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-900"
            >
              Tutup
            </button>
          </>
        }
      >
        {detailEntry && (
          <div className="space-y-4 text-xs">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
              <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-slate-600">
                {false && (
                  <span>
                    <span className="font-semibold text-slate-700">Sumber Dana:</span>{' '}
                    {detailEntry.sumberDana || 'APBD / DAU (Umum)'}
                  </span>
                )}
                <span>
                  <span className="font-semibold text-slate-700">Pelaksana SKPD:</span>{' '}
                  {detailEntry.pelaksanaOpd || lookup.getOpd(detailEntry.opdId)?.nama || '-'}
                </span>
              </div>
              <StatusBadge status={detailEntry.status} size="md" />
            </div>

            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
              <div className="rounded border border-slate-200 bg-slate-50 p-3">
                <p className="text-[11px] font-semibold text-slate-500">Prioritas Nasional</p>
                <p className="mt-1 font-medium text-slate-900">
                  {lookup.getPn(detailEntry.prioritasNasionalId)?.kode} ·{' '}
                  {lookup.getPn(detailEntry.prioritasNasionalId)?.nama}
                </p>
              </div>
              <div className="rounded border border-slate-200 bg-slate-50 p-3">
                <p className="text-[11px] font-semibold text-slate-500">Prioritas Provinsi</p>
                <p className="mt-1 font-medium text-slate-900">
                  {lookup.getPp(detailEntry.prioritasProvinsiId)?.kode} ·{' '}
                  {lookup.getPp(detailEntry.prioritasProvinsiId)?.nama}
                </p>
              </div>
              <div className="rounded border border-slate-200 bg-slate-50 p-3">
                <p className="text-[11px] font-semibold text-slate-500">Prioritas Kabupaten</p>
                <p className="mt-1 font-medium text-slate-900">
                  {lookup.getPk(detailEntry.prioritasKabupatenId)?.kode} ·{' '}
                  {lookup.getPk(detailEntry.prioritasKabupatenId)?.nama}
                </p>
              </div>
            </div>

            <div className="space-y-2 rounded border border-slate-200 p-3">
              <p>
                <span className="font-semibold text-slate-600">Uraian Program:</span>{' '}
                {lookup.getProg(detailEntry.programId)?.nama} (Indikator:{' '}
                {lookup.getInd(detailEntry.indikatorProgramId)?.nama})
              </p>
              <p>
                <span className="font-semibold text-slate-600">Uraian Kegiatan:</span>{' '}
                {lookup.getKeg(detailEntry.kegiatanId)?.nama} (Indikator:{' '}
                {lookup.getInd(detailEntry.indikatorKegiatanId)?.nama})
              </p>
              <p>
                <span className="font-semibold text-slate-600">Uraian Sub Kegiatan:</span>{' '}
                {lookup.getSub(detailEntry.subkegiatanId)?.nama} (Indikator:{' '}
                {lookup.getInd(detailEntry.indikatorSubkegiatanId)?.nama})
              </p>
            </div>

            <div className="overflow-x-auto rounded border border-slate-200">
              <table className="w-full border-collapse text-xs">
                <thead>
                  <tr className="border-b border-slate-200 bg-slate-50 text-slate-700">
                    <th className="px-3 py-2 text-left font-semibold">Jenis Pagu</th>
                    <th className="px-3 py-2 text-right font-semibold">Program</th>
                    <th className="px-3 py-2 text-right font-semibold">Kegiatan</th>
                    <th className="px-3 py-2 text-right font-semibold">Sub Kegiatan</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 font-tabular">
                  <tr>
                    <td className="px-3 py-2 font-sans font-semibold">KUA PPAS</td>
                    <td className="px-3 py-2 text-right">
                      {formatRupiah(detailEntry.kuaPpas.program)}
                    </td>
                    <td className="px-3 py-2 text-right">
                      {formatRupiah(detailEntry.kuaPpas.kegiatan)}
                    </td>
                    <td className="px-3 py-2 text-right">
                      {formatRupiah(detailEntry.kuaPpas.subkegiatan)}
                    </td>
                  </tr>
                  <tr>
                    <td className="px-3 py-2 font-sans font-semibold text-blue-800">
                      RAPBD/RKA Perubahan
                    </td>
                    <td className="px-3 py-2 text-right font-semibold text-blue-800">
                      {formatRupiah(detailEntry.rapbdPerubahan.program)}
                    </td>
                    <td className="px-3 py-2 text-right font-semibold text-blue-800">
                      {formatRupiah(detailEntry.rapbdPerubahan.kegiatan)}
                    </td>
                    <td className="px-3 py-2 text-right font-semibold text-blue-800">
                      {formatRupiah(detailEntry.rapbdPerubahan.subkegiatan)}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            {detailEntry.catatanOperator && (
              <div className="rounded border border-slate-200 bg-slate-50 p-3">
                <p className="font-semibold text-slate-700">Catatan Operator:</p>
                <p className="mt-1 text-slate-600">{detailEntry.catatanOperator}</p>
              </div>
            )}
            {detailEntry.catatanVerifikator && (
              <div className="rounded border border-amber-200 bg-amber-50 p-3">
                <p className="font-semibold text-amber-900">Catatan Verifikator:</p>
                <p className="mt-1 text-amber-800">{detailEntry.catatanVerifikator}</p>
              </div>
            )}

            {detailLoading && <p className="text-slate-500">Memuat rincian dan riwayat...</p>}
            {detailError && <p className="rounded border border-red-200 bg-red-50 p-2 text-red-700">{detailError}</p>}

            {detailFull && (
              <div>
                <p className="mb-1.5 font-semibold text-slate-900">Rincian Anggaran</p>
                {(detailFull.details ?? []).length === 0 ? (
                  <p className="rounded border border-dashed border-slate-300 p-3 text-slate-500">
                    Belum ada rincian anggaran. Rincian wajib diisi sebelum data diajukan.
                  </p>
                ) : (
                  <div className="gov-scrollbar overflow-x-auto rounded border border-slate-200">
                    <table className="w-full min-w-[640px] text-left">
                      <thead>
                        <tr className="bg-slate-50 text-slate-600">
                          <th className="px-3 py-2 font-semibold">Uraian</th>
                          <th className="px-3 py-2 text-right font-semibold">Volume</th>
                          <th className="px-3 py-2 font-semibold">Satuan</th>
                          <th className="px-3 py-2 text-right font-semibold">Harga Satuan</th>
                          <th className="px-3 py-2 text-right font-semibold">Jumlah</th>
                          <th className="px-3 py-2 font-semibold">Keterangan</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-100">
                        {(detailFull.details ?? []).map((d, i) => (
                          <tr key={d.id || i}>
                            <td className="px-3 py-2 text-slate-900">{d.uraian}</td>
                            <td className="px-3 py-2 text-right font-tabular">{d.volume}</td>
                            <td className="px-3 py-2">{d.satuan}</td>
                            <td className="px-3 py-2 text-right font-tabular">{formatRupiah(d.hargaSatuan)}</td>
                            <td className="px-3 py-2 text-right font-tabular font-semibold">{formatRupiah(d.jumlah)}</td>
                            <td className="px-3 py-2 text-slate-600">{d.keterangan || '-'}</td>
                          </tr>
                        ))}
                      </tbody>
                      <tfoot>
                        <tr className="border-t border-slate-300 bg-blue-50/60 font-bold">
                          <td colSpan={4} className="px-3 py-2 text-right">Total (Pagu RAPBD Subkegiatan)</td>
                          <td className="px-3 py-2 text-right font-tabular text-blue-900">
                            {formatRupiah(detailFull.rapbdPerubahan.subkegiatan)}
                          </td>
                          <td />
                        </tr>
                      </tfoot>
                    </table>
                  </div>
                )}
              </div>
            )}

            {detailFull && (
              <div>
                <p className="mb-1.5 font-semibold text-slate-900">Riwayat Perubahan</p>
                {detailHistory.length === 0 ? (
                  <p className="text-slate-500">Belum ada riwayat.</p>
                ) : (
                  <ol className="space-y-2 border-l-2 border-slate-200 pl-3">
                    {detailHistory.map((h) => {
                      const changed = Object.keys(h.newValues ?? h.oldValues ?? {}).filter((k) => k !== 'details');
                      const detailsChanged = Boolean(h.newValues && 'details' in h.newValues);
                      return (
                        <li key={h.id}>
                          <p className="font-semibold text-slate-900">
                            {h.action}{' '}
                            <span className="font-normal text-slate-500">
                              · {h.userName} ({h.userRole}) · {formatDateTimeID(h.timestamp)}
                            </span>
                          </p>
                          {h.action === 'Ubah Data Anggaran' && (changed.length > 0 || detailsChanged) && (
                            <p className="text-slate-600">
                              Diubah: {[...changed, ...(detailsChanged ? ['rincian'] : [])].join(', ')}
                            </p>
                          )}
                          {h.oldValues?.status !== undefined && h.newValues?.status !== undefined && (
                            <p className="text-slate-600">
                              Status: {statusLabel(String(h.oldValues.status))} → {statusLabel(String(h.newValues.status))}
                            </p>
                          )}
                          {h.notes && <p className="text-slate-600">Catatan: {h.notes}</p>}
                        </li>
                      );
                    })}
                  </ol>
                )}
              </div>
            )}
          </div>
        )}
      </Modal>

      <ConfirmDialog
        open={deleteId !== null}
        onClose={() => setDeleteId(null)}
        onConfirm={() => {
          if (deleteId) void handleDelete(deleteId);
        }}
        title="Hapus Draft Anggaran"
        description="Apakah Anda yakin ingin menghapus draft data anggaran ini?"
        confirmLabel="Ya, Hapus Draft"
        variant="danger"
      />
    </div>
  );
}
