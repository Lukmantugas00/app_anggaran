import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  AlertCircle,
  AlertTriangle,
  CheckCircle2,
  Download,
  Eye,
  History,
  Loader2,
  Search,
  UploadCloud,
  XCircle,
} from 'lucide-react';
import { ConfirmDialog } from '../components/ui/ConfirmDialog';
import { Modal } from '../components/ui/Modal';
import { Pagination } from '../components/ui/Pagination';
import { EmptyState, ErrorState, LoadingState } from '../components/ui/StateViews';
import { StatusBadge } from '../components/ui/StatusBadge';
import { useApp } from '../context/AppContext';
import { ApiError, errorMessage } from '../lib/api';
import { IMPORT_COLUMNS, ImportPreviewRow, ImportRecord, ImportStatus, importApi } from '../lib/imports';
import { formatDateTimeID, formatRupiah } from '../utils/format';

interface ImportExcelPageProps {
  initialTab?: 'upload' | 'history';
}

const MAX_FILE_MB = 5;
const ROW_PAGE_SIZE = 50;
const HISTORY_PAGE_SIZE = 15;

/** Columns shown in the preview table; every other column's errors still appear in the error list. */
const PREVIEW_COLUMNS: { key: (typeof IMPORT_COLUMNS)[number]; label: string; money?: boolean }[] = [
  { key: 'No_Usulan', label: 'No' },
  { key: 'Kode_Program', label: 'Program' },
  { key: 'Kode_Kegiatan', label: 'Kegiatan' },
  { key: 'Kode_Subkegiatan', label: 'Subkegiatan' },
  { key: 'KUA_Subkegiatan', label: 'KUA Subkeg.', money: true },
  { key: 'Uraian', label: 'Uraian Rincian' },
  { key: 'Volume', label: 'Volume' },
  { key: 'Satuan', label: 'Satuan' },
  { key: 'Harga_Satuan', label: 'Harga Satuan', money: true },
  { key: 'Jumlah', label: 'Jumlah', money: true },
];

const STATUS_OPTIONS: ImportStatus[] = ['Pratinjau', 'Selesai', 'Gagal', 'Dibatalkan'];

function formatSize(bytes: number | null): string {
  if (!bytes) return '-';
  return bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(2)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function cellText(value: string | number | null | undefined, money?: boolean): string {
  if (value === null || value === undefined || value === '') return '-';
  if (money && typeof value === 'number') return formatRupiah(value);
  return String(value);
}

/** Preview/detail table: highlights each cell the server flagged and lists message + suggestion. */
function RowTable({ rows }: { rows: ImportPreviewRow[] }) {
  const [onlyInvalid, setOnlyInvalid] = useState(false);
  const [page, setPage] = useState(1);
  const filtered = useMemo(() => (onlyInvalid ? rows.filter((r) => r.status === 'invalid') : rows), [rows, onlyInvalid]);
  const pageRows = filtered.slice((page - 1) * ROW_PAGE_SIZE, page * ROW_PAGE_SIZE);
  const invalidCount = rows.filter((r) => r.status === 'invalid').length;

  useEffect(() => setPage(1), [rows, onlyInvalid]);

  if (rows.length === 0) return null;

  return (
    <div className="space-y-2">
      <label className="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
        <input
          type="checkbox"
          checked={onlyInvalid}
          onChange={(e) => setOnlyInvalid(e.target.checked)}
          disabled={invalidCount === 0}
          className="h-3.5 w-3.5 rounded border-slate-300"
        />
        Tampilkan hanya baris bermasalah ({invalidCount})
      </label>
      <div className="overflow-hidden rounded border border-slate-200">
        <div className="gov-scrollbar overflow-x-auto">
          <table className="w-full min-w-[1180px] border-collapse text-left text-xs">
            <thead>
              <tr className="border-b border-slate-200 bg-slate-50 text-slate-600">
                <th className="w-14 px-3 py-2.5 font-semibold">Baris</th>
                {PREVIEW_COLUMNS.map((c) => (
                  <th key={c.key} className={`px-3 py-2.5 font-semibold ${c.money ? 'text-right' : ''}`}>
                    {c.label}
                  </th>
                ))}
                <th className="px-3 py-2.5 font-semibold">Hasil Validasi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {pageRows.map((r) => {
                const errorColumns = new Set(r.errors.map((e) => e.column));
                const hasErr = r.status === 'invalid';
                return (
                  <tr key={r.rowNumber} className={hasErr ? 'bg-red-50/40' : 'bg-white'}>
                    <td className="px-3 py-2.5 align-top font-tabular text-slate-500">#{r.rowNumber}</td>
                    {PREVIEW_COLUMNS.map((c) => (
                      <td
                        key={c.key}
                        title={errorColumns.has(c.key) ? r.errors.filter((e) => e.column === c.key).map((e) => e.message).join('\n') : undefined}
                        className={`px-3 py-2.5 align-top font-tabular ${c.money ? 'text-right' : ''} ${
                          errorColumns.has(c.key)
                            ? 'bg-red-100/80 font-semibold text-red-800 ring-1 ring-inset ring-red-300'
                            : 'text-slate-800'
                        }`}
                      >
                        {cellText(r.values[c.key], c.money)}
                      </td>
                    ))}
                    <td className="max-w-[360px] px-3 py-2.5 align-top">
                      {hasErr ? (
                        <ul className="space-y-1 text-red-700">
                          {r.errors.map((err, i) => (
                            <li key={i}>
                              <p className="font-medium">
                                • <span className="font-semibold">{err.column}</span>: {err.message}
                              </p>
                              {err.suggestion && <p className="pl-3 text-[11px] text-slate-600">Saran: {err.suggestion}</p>}
                            </li>
                          ))}
                        </ul>
                      ) : (
                        <span className="inline-flex items-center gap-1 font-semibold text-emerald-700">
                          <CheckCircle2 className="h-3.5 w-3.5" /> Valid
                        </span>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
        {filtered.length > ROW_PAGE_SIZE && (
          <Pagination currentPage={page} totalItems={filtered.length} pageSize={ROW_PAGE_SIZE} onPageChange={setPage} />
        )}
      </div>
    </div>
  );
}

export function ImportExcelPage({ initialTab = 'upload' }: ImportExcelPageProps) {
  const { config, currentUser, hasPermission, notifyBudgetImported, setActiveRoute } = useApp();
  const canUpload = hasPermission('budget.import');

  const [tab, setTab] = useState<'upload' | 'history'>(canUpload ? initialTab : 'history');
  useEffect(() => setTab(canUpload ? initialTab : 'history'), [initialTab, canUpload]);

  // ------------------------------------------------------------ upload state
  const [dragActive, setDragActive] = useState(false);
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [uploadProgress, setUploadProgress] = useState(0);
  const [phase, setPhase] = useState<'idle' | 'uploading' | 'validating' | 'done'>('idle');
  const [uploadError, setUploadError] = useState<string | null>(null);
  const [preview, setPreview] = useState<ImportRecord | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [busy, setBusy] = useState<'confirm' | 'cancel' | 'template' | 'report' | null>(null);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [cancelOpen, setCancelOpen] = useState(false);
  const fileInputRef = useRef<HTMLInputElement>(null);

  const resetUpload = () => {
    setSelectedFile(null);
    setUploadProgress(0);
    setPhase('idle');
    setUploadError(null);
    setPreview(null);
    setActionError(null);
    if (fileInputRef.current) fileInputRef.current.value = '';
  };

  const handleFileSelected = async (file: File) => {
    setUploadError(null);
    setActionError(null);
    setPreview(null);
    setSelectedFile(file);

    if (!file.name.toLowerCase().endsWith('.xlsx')) {
      setUploadError('Format berkas harus Excel .xlsx. Berkas .xls, .csv, atau .xlsm tidak diterima.');
      setPhase('idle');
      return;
    }
    if (file.size > MAX_FILE_MB * 1024 * 1024) {
      setUploadError(`Ukuran berkas ${formatSize(file.size)} melebihi batas ${MAX_FILE_MB} MB.`);
      setPhase('idle');
      return;
    }

    setPhase('uploading');
    setUploadProgress(0);
    try {
      const result = await importApi.preview(file, (p) => {
        setUploadProgress(p);
        if (p >= 100) setPhase('validating');
      });
      setPreview(result);
      setPhase('done');
    } catch (err) {
      setUploadError(errorMessage(err, 'Berkas gagal diproses server.'));
      setPhase('idle');
    }
  };

  const handleDownloadTemplate = async () => {
    setBusy('template');
    setActionError(null);
    try {
      await importApi.downloadTemplate(config.fiscalYear);
    } catch (err) {
      setActionError(errorMessage(err, 'Template gagal diunduh.'));
    } finally {
      setBusy(null);
    }
  };

  const handleDownloadReport = async (id: string, onError: (m: string) => void) => {
    setBusy('report');
    try {
      await importApi.downloadErrorReport(id);
    } catch (err) {
      onError(errorMessage(err, 'Laporan kesalahan gagal diunduh.'));
    } finally {
      setBusy(null);
    }
  };

  const handleConfirmImport = async () => {
    if (!preview || busy) return;
    setConfirmOpen(false);
    setBusy('confirm');
    setActionError(null);
    try {
      const result = await importApi.confirm(preview.id);
      setPreview((prev) => (prev ? { ...prev, ...result, rows: prev.rows, usulan: prev.usulan, summary: prev.summary, canImport: false } : result));
      notifyBudgetImported();
    } catch (err) {
      setActionError(errorMessage(err, 'Import gagal disimpan.'));
      // The server may have changed the status (e.g. Gagal after re-validation); show its latest state.
      if (err instanceof ApiError && err.status !== 0) {
        try {
          const latest = await importApi.detail(preview.id);
          setPreview((prev) => ({ ...latest, usulan: prev?.usulan, summary: prev?.summary, canImport: false }));
        } catch {
          // keep the current preview
        }
      }
    } finally {
      setBusy(null);
    }
  };

  const handleCancelImport = async () => {
    if (!preview || busy) return;
    setCancelOpen(false);
    setBusy('cancel');
    setActionError(null);
    try {
      const result = await importApi.cancel(preview.id);
      setPreview((prev) => (prev ? { ...prev, ...result, rows: prev.rows, usulan: prev.usulan, summary: prev.summary, canImport: false } : result));
    } catch (err) {
      setActionError(errorMessage(err, 'Import gagal dibatalkan.'));
    } finally {
      setBusy(null);
    }
  };

  // ----------------------------------------------------------- history state
  const [filters, setFilters] = useState({ search: '', status: '', tahun: '', date_from: '', date_to: '' });
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [historyPage, setHistoryPage] = useState(1);
  const [history, setHistory] = useState<{ rows: ImportRecord[]; total: number }>({ rows: [], total: 0 });
  const [historyStatus, setHistoryStatus] = useState<'loading' | 'ready' | 'error'>('loading');
  const [historyError, setHistoryError] = useState('');
  const [historyReload, setHistoryReload] = useState(0);
  const [detail, setDetail] = useState<ImportRecord | null>(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detailError, setDetailError] = useState<string | null>(null);
  const [detailCancelOpen, setDetailCancelOpen] = useState(false);

  useEffect(() => {
    const t = setTimeout(() => setDebouncedSearch(filters.search.trim()), 350);
    return () => clearTimeout(t);
  }, [filters.search]);

  useEffect(() => setHistoryPage(1), [debouncedSearch, filters.status, filters.tahun, filters.date_from, filters.date_to]);

  const loadHistory = useCallback(async () => {
    setHistoryStatus('loading');
    try {
      const res = await importApi.list({
        page: historyPage,
        per_page: HISTORY_PAGE_SIZE,
        search: debouncedSearch || undefined,
        status: filters.status || undefined,
        tahun: filters.tahun || undefined,
        date_from: filters.date_from || undefined,
        date_to: filters.date_to || undefined,
      });
      setHistory({ rows: res.rows, total: res.total });
      setHistoryStatus('ready');
    } catch (err) {
      setHistoryError(errorMessage(err, 'Riwayat import gagal dimuat.'));
      setHistoryStatus('error');
    }
  }, [historyPage, debouncedSearch, filters.status, filters.tahun, filters.date_from, filters.date_to]);

  useEffect(() => {
    if (tab === 'history') void loadHistory();
  }, [tab, loadHistory, historyReload]);

  const openDetail = async (id: string) => {
    setDetail(null);
    setDetailError(null);
    setDetailLoading(true);
    try {
      setDetail(await importApi.detail(id));
    } catch (err) {
      setDetailError(errorMessage(err, 'Detail import gagal dimuat.'));
    } finally {
      setDetailLoading(false);
    }
  };

  const closeDetail = () => {
    setDetail(null);
    setDetailError(null);
    setDetailLoading(false);
  };

  const handleCancelFromDetail = async () => {
    if (!detail) return;
    setDetailCancelOpen(false);
    setBusy('cancel');
    try {
      const result = await importApi.cancel(detail.id);
      setDetail((prev) => (prev ? { ...prev, ...result, rows: prev.rows } : result));
      setHistoryReload((n) => n + 1);
    } catch (err) {
      setDetailError(errorMessage(err, 'Import gagal dibatalkan.'));
    } finally {
      setBusy(null);
    }
  };

  const summary = preview?.summary;
  const previewRows = preview?.rows ?? [];
  const isPreviewOpen = preview?.status === 'Pratinjau';
  const hasPreviewErrors = (summary?.invalidRows ?? preview?.invalidRows ?? 0) > 0;

  return (
    <div className="space-y-5">
      {/* Header */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-xl font-bold text-slate-900">Import Data Anggaran (Excel .xlsx)</h1>
          <p className="mt-1 text-xs text-slate-500">
            Unggah berkas Excel. Server memeriksa struktur dan setiap baris, lalu data baru disimpan setelah Anda konfirmasi.
          </p>
        </div>
        <div className="flex shrink-0 items-center gap-1 rounded-lg bg-slate-200/70 p-1">
          {canUpload && (
            <button
              type="button"
              onClick={() => setTab('upload')}
              className={`inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md px-3 py-1.5 text-xs font-semibold transition-colors ${
                tab === 'upload' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              <UploadCloud className="h-3.5 w-3.5" />
              <span>Import Baru</span>
            </button>
          )}
          <button
            type="button"
            onClick={() => setTab('history')}
            className={`inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md px-3 py-1.5 text-xs font-semibold transition-colors ${
              tab === 'history' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            <History className="h-3.5 w-3.5" />
            <span>Riwayat Import{tab === 'history' && historyStatus === 'ready' ? ` (${history.total})` : ''}</span>
          </button>
        </div>
      </div>

      {tab === 'upload' && canUpload ? (
        <div className="space-y-5">
          {/* Step 1 & 2: Template & Upload */}
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <div className="rounded-lg border border-slate-200 bg-white p-5 lg:col-span-5">
              <h2 className="text-sm font-bold text-slate-900">1. Template & Referensi Kode Master</h2>
              <p className="mt-1 text-xs leading-relaxed text-slate-600">
                Template resmi tahun <span className="font-semibold text-slate-800">{config.fiscalYear}</span> berisi sheet{' '}
                <span className="font-semibold text-slate-800">Petunjuk</span>,{' '}
                <span className="font-semibold text-slate-800">Data_Anggaran</span>, dan{' '}
                <span className="font-semibold text-slate-800">Referensi_Master</span> yang dibuat dari master data terkini
                {currentUser?.role === 'OPERATOR' ? ' SKPD Anda' : ''}.
              </p>
              <ul className="mt-2 list-disc space-y-0.5 pl-4 text-[11px] leading-relaxed text-slate-600">
                <li>Satu baris = satu rincian. Baris dengan <span className="font-semibold">No_Usulan</span> sama = satu usulan Subkegiatan.</li>
                <li>Kolom usulan cukup diisi di baris pertama tiap No_Usulan; baris berikutnya boleh kosong atau sama.</li>
                <li>Jumlah harus sama dengan Volume × Harga_Satuan. Total rincian menjadi Pagu RAPBD Perubahan Subkegiatan.</li>
                <li>Satu berkas untuk satu Tahun dan satu SKPD. Maksimal {MAX_FILE_MB} MB dan 2.000 baris data.</li>
              </ul>
              <div className="mt-4 flex flex-wrap gap-2">
                <button
                  type="button"
                  onClick={() => void handleDownloadTemplate()}
                  disabled={busy === 'template'}
                  className="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md border border-blue-200 bg-blue-50 px-3.5 py-2 text-xs font-semibold text-blue-800 hover:bg-blue-100 disabled:opacity-50"
                >
                  {busy === 'template' ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Download className="h-3.5 w-3.5" />}
                  <span>Unduh Template .xlsx</span>
                </button>
              </div>
              <div className="mt-4 border-t border-slate-100 pt-3 text-[11px] text-slate-500">
                <p className="font-semibold text-slate-700">Urutan Kolom Sheet Data_Anggaran:</p>
                <p className="mt-1 font-tabular leading-relaxed">{IMPORT_COLUMNS.join(', ')}</p>
              </div>
            </div>

            <div className="rounded-lg border border-slate-200 bg-white p-5 lg:col-span-7">
              <h2 className="text-sm font-bold text-slate-900">2. Unggah Berkas Excel (.xlsx)</h2>
              <div
                role="button"
                tabIndex={0}
                aria-disabled={phase === 'uploading' || phase === 'validating'}
                onKeyDown={(e) => {
                  if ((e.key === 'Enter' || e.key === ' ') && phase !== 'uploading' && phase !== 'validating') {
                    e.preventDefault();
                    fileInputRef.current?.click();
                  }
                }}
                onDragOver={(e) => {
                  e.preventDefault();
                  setDragActive(true);
                }}
                onDragLeave={() => setDragActive(false)}
                onDrop={(e) => {
                  e.preventDefault();
                  setDragActive(false);
                  const file = e.dataTransfer.files?.[0];
                  if (file && phase !== 'uploading' && phase !== 'validating') void handleFileSelected(file);
                }}
                onClick={() => {
                  if (phase !== 'uploading' && phase !== 'validating') fileInputRef.current?.click();
                }}
                className={`mt-3 flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed px-6 py-8 text-center transition-colors ${
                  dragActive ? 'border-blue-600 bg-blue-50/70' : 'border-slate-300 bg-slate-50/50 hover:border-blue-400 hover:bg-slate-50'
                }`}
              >
                <UploadCloud className="h-8 w-8 text-blue-700" />
                <p className="mt-2 text-xs font-semibold text-slate-900">
                  Seret dan lepas berkas .xlsx ke area ini, atau klik untuk memilih file
                </p>
                <p className="mt-1 text-[11px] text-slate-500">
                  Hanya Excel .xlsx tanpa makro, maks. {MAX_FILE_MB} MB. Berkas disimpan privat di server, bukan di folder publik.
                </p>
                <input
                  ref={fileInputRef}
                  type="file"
                  accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                  className="hidden"
                  onChange={(e) => {
                    const file = e.target.files?.[0];
                    if (file) void handleFileSelected(file);
                    e.target.value = '';
                  }}
                />
              </div>

              {selectedFile && (
                <div className="mt-4 space-y-2">
                  <div className="flex items-center justify-between gap-3 text-xs">
                    <span className="truncate font-semibold text-slate-800">
                      {selectedFile.name} <span className="font-normal text-slate-500">({formatSize(selectedFile.size)})</span>
                    </span>
                    <span className="shrink-0 font-tabular font-semibold text-blue-700">
                      {phase === 'validating' ? 'Memvalidasi di server…' : phase === 'done' ? 'Selesai diperiksa' : `${uploadProgress}%`}
                    </span>
                  </div>
                  <div className="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                    <div
                      className={`h-full rounded-full transition-all ${uploadError ? 'bg-red-500' : 'bg-[#1D4ED8]'} ${phase === 'validating' ? 'animate-pulse' : ''}`}
                      style={{ width: `${uploadError ? 100 : uploadProgress}%` }}
                    />
                  </div>
                </div>
              )}

              {uploadError && (
                <div className="mt-3 flex items-start gap-2.5 rounded-md border border-red-200 bg-red-50 p-3.5 text-xs text-red-900">
                  <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                  <div>
                    <p className="font-bold">Berkas Ditolak</p>
                    <p className="mt-0.5">{uploadError}</p>
                  </div>
                </div>
              )}
              {actionError && !preview && (
                <div className="mt-3 flex items-start gap-2 rounded-md border border-red-200 bg-red-50 p-3.5 text-xs text-red-900">
                  <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                  <span>{actionError}</span>
                </div>
              )}
            </div>
          </div>

          {/* Step 3: server validation result */}
          {preview && (
            <div className="space-y-4 rounded-lg border border-slate-200 bg-white p-5">
              <div className="flex flex-col gap-3 border-b border-slate-200 pb-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">3. Pratinjau & Hasil Validasi Server</h2>
                  <p className="mt-0.5 text-xs text-slate-500">
                    Tahun: <span className="font-semibold text-slate-700">{preview.tahun || '-'}</span> · SKPD:{' '}
                    <span className="font-semibold text-slate-700">{preview.opd ? preview.opd.nama : '-'}</span>
                  </p>
                </div>
                <StatusBadge status={preview.status} size="md" />
              </div>

              <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {[
                  { label: 'Total Baris', value: summary?.totalRows ?? preview.totalRows, tone: 'text-slate-900' },
                  { label: 'Baris Valid', value: summary?.validRows ?? preview.validRows, tone: 'text-emerald-700' },
                  { label: 'Baris Bermasalah', value: summary?.invalidRows ?? preview.invalidRows, tone: 'text-red-700' },
                  { label: 'Total Usulan', value: summary?.totalUsulan ?? preview.totalUsulan, tone: 'text-slate-900' },
                  { label: 'Usulan Valid', value: summary?.validUsulan ?? '-', tone: 'text-emerald-700' },
                  { label: 'Usulan Bermasalah', value: summary?.invalidUsulan ?? '-', tone: 'text-red-700' },
                ].map((s) => (
                  <div key={s.label} className="rounded-md border border-slate-200 bg-slate-50/60 px-3 py-2.5">
                    <p className="text-[11px] font-medium text-slate-500">{s.label}</p>
                    <p className={`mt-0.5 font-tabular text-lg font-bold ${s.tone}`}>{s.value}</p>
                  </div>
                ))}
              </div>

              {preview.failureReason && (
                <div className="flex items-start gap-2.5 rounded-md border border-red-200 bg-red-50 p-3.5 text-xs text-red-900">
                  <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                  <div>
                    <p className="font-bold">{preview.status === 'Gagal' ? 'Import Gagal' : 'Catatan Server'}</p>
                    <p className="mt-0.5">{preview.failureReason}</p>
                  </div>
                </div>
              )}

              {isPreviewOpen && hasPreviewErrors && (
                <div className="flex items-start gap-2.5 rounded-md border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900">
                  <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                  <p>
                    Import memakai aturan <span className="font-semibold">semua atau tidak sama sekali</span>: selama masih ada baris bermasalah,
                    tidak ada data yang disimpan. Unduh laporan kesalahan, perbaiki berkas Excel, lalu unggah ulang.
                  </p>
                </div>
              )}

              {actionError && (
                <div className="flex items-start gap-2 rounded-md border border-red-200 bg-red-50 p-3.5 text-xs text-red-900">
                  <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                  <span>{actionError}</span>
                </div>
              )}

              {preview.status === 'Selesai' && (
                <div className="flex flex-col gap-2 rounded-md border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-900 sm:flex-row sm:items-center sm:justify-between">
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600" />
                    <span>
                      <span className="font-bold">Import Selesai:</span> {preview.importedUsulan} usulan beserta rinciannya tersimpan sebagai Draft.
                    </span>
                  </div>
                  <button
                    type="button"
                    onClick={() => setActiveRoute('data-draft')}
                    className="whitespace-nowrap font-semibold text-emerald-800 underline"
                  >
                    Buka Daftar Draft →
                  </button>
                </div>
              )}
              {preview.status === 'Dibatalkan' && (
                <div className="flex items-center gap-2 rounded-md border border-slate-200 bg-slate-50 p-3.5 text-xs text-slate-700">
                  <XCircle className="h-4 w-4 shrink-0 text-slate-500" />
                  <span>Import dibatalkan. Tidak ada data anggaran yang disimpan.</span>
                </div>
              )}

              {preview.usulan && preview.usulan.length > 0 && (
                <div className="overflow-hidden rounded border border-slate-200">
                  <div className="gov-scrollbar overflow-x-auto">
                    <table className="w-full min-w-[720px] border-collapse text-left text-xs">
                      <thead>
                        <tr className="border-b border-slate-200 bg-slate-50 text-slate-600">
                          <th className="px-3 py-2.5 font-semibold">No_Usulan</th>
                          <th className="px-3 py-2.5 font-semibold">Subkegiatan</th>
                          <th className="px-3 py-2.5 font-semibold">Baris Excel</th>
                          <th className="px-3 py-2.5 text-right font-semibold">Rincian</th>
                          <th className="px-3 py-2.5 text-right font-semibold">Total Rincian (RAPBD Subkeg.)</th>
                          <th className="px-3 py-2.5 font-semibold">Status</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-100">
                        {preview.usulan.map((u) => (
                          <tr key={u.noUsulan} className={u.valid ? 'bg-white' : 'bg-red-50/40'}>
                            <td className="px-3 py-2.5 font-tabular font-semibold text-slate-800">{u.noUsulan}</td>
                            <td className="px-3 py-2.5 text-slate-800">
                              <span className="font-tabular">{u.kodeSubkegiatan || '-'}</span>
                              {u.namaSubkegiatan && <span className="block text-[11px] text-slate-500">{u.namaSubkegiatan}</span>}
                            </td>
                            <td className="px-3 py-2.5 font-tabular text-slate-500">
                              {u.rows.length > 4 ? `${u.rows[0]}–${u.rows[u.rows.length - 1]}` : u.rows.join(', ')}
                            </td>
                            <td className="px-3 py-2.5 text-right font-tabular">{u.jumlahRincian}</td>
                            <td className="px-3 py-2.5 text-right font-tabular font-semibold text-blue-800">
                              {u.totalRincian !== null ? formatRupiah(u.totalRincian) : '-'}
                            </td>
                            <td className="px-3 py-2.5">
                              {u.valid ? (
                                <span className="inline-flex items-center gap-1 font-semibold text-emerald-700">
                                  <CheckCircle2 className="h-3.5 w-3.5" /> Valid
                                </span>
                              ) : (
                                <span className="inline-flex items-center gap-1 font-semibold text-red-700">
                                  <XCircle className="h-3.5 w-3.5" /> Bermasalah
                                </span>
                              )}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              )}

              <RowTable rows={previewRows} />

              <div className="flex flex-col gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-wrap gap-2">
                  {(hasPreviewErrors || preview.status === 'Gagal') && (
                    <button
                      type="button"
                      disabled={busy === 'report'}
                      onClick={() => void handleDownloadReport(preview.id, setActionError)}
                      className="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md border border-red-300 bg-red-50 px-3.5 py-2 text-xs font-semibold text-red-800 hover:bg-red-100 disabled:opacity-50"
                    >
                      {busy === 'report' ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Download className="h-3.5 w-3.5" />}
                      <span>Unduh Laporan Kesalahan (.xlsx)</span>
                    </button>
                  )}
                  {!isPreviewOpen && (
                    <button
                      type="button"
                      onClick={resetUpload}
                      className="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                      <UploadCloud className="h-3.5 w-3.5" />
                      <span>Unggah Berkas Lain</span>
                    </button>
                  )}
                </div>
                {isPreviewOpen && (
                  <div className="flex flex-wrap gap-2">
                    <button
                      type="button"
                      disabled={busy !== null}
                      onClick={() => setCancelOpen(true)}
                      className="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    >
                      {busy === 'cancel' ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <XCircle className="h-3.5 w-3.5" />}
                      <span>Batalkan Import</span>
                    </button>
                    <button
                      type="button"
                      disabled={!preview.canImport || busy !== null}
                      onClick={() => setConfirmOpen(true)}
                      title={preview.canImport ? undefined : 'Perbaiki semua baris bermasalah terlebih dahulu.'}
                      className="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md bg-[#1D4ED8] px-5 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                      {busy === 'confirm' ? <Loader2 className="h-4 w-4 animate-spin" /> : <CheckCircle2 className="h-4 w-4" />}
                      <span>
                        {busy === 'confirm' ? 'Menyimpan ke server…' : `Konfirmasi Import (${summary?.totalUsulan ?? preview.totalUsulan} Usulan)`}
                      </span>
                    </button>
                  </div>
                )}
              </div>
            </div>
          )}
        </div>
      ) : (
        /* Riwayat Import Tab */
        <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
          <div className="grid grid-cols-1 gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-5">
            <label className="relative lg:col-span-2">
              <span className="sr-only">Cari berkas atau pengunggah</span>
              <Search className="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
              <input
                type="search"
                value={filters.search}
                onChange={(e) => setFilters((f) => ({ ...f, search: e.target.value }))}
                placeholder="Cari nama berkas atau pengunggah…"
                className="h-9 w-full rounded-md border border-slate-300 bg-white pl-8 pr-3 text-xs focus:border-blue-600 focus:outline-none"
              />
            </label>
            <select
              aria-label="Filter status"
              value={filters.status}
              onChange={(e) => setFilters((f) => ({ ...f, status: e.target.value }))}
              className="h-9 rounded-md border border-slate-300 bg-white px-2.5 text-xs focus:border-blue-600 focus:outline-none"
            >
              <option value="">Semua Status</option>
              {STATUS_OPTIONS.map((s) => (
                <option key={s} value={s}>
                  {s}
                </option>
              ))}
            </select>
            <input
              aria-label="Filter tahun"
              inputMode="numeric"
              maxLength={4}
              value={filters.tahun}
              onChange={(e) => setFilters((f) => ({ ...f, tahun: e.target.value.replace(/\D/g, '').slice(0, 4) }))}
              placeholder="Tahun (mis. 2026)"
              className="h-9 rounded-md border border-slate-300 bg-white px-2.5 text-xs focus:border-blue-600 focus:outline-none"
            />
            <div className="flex items-center gap-1.5">
              <input
                type="date"
                aria-label="Diunggah dari tanggal"
                value={filters.date_from}
                onChange={(e) => setFilters((f) => ({ ...f, date_from: e.target.value }))}
                className="h-9 min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-2 text-xs focus:border-blue-600 focus:outline-none"
              />
              <span className="text-xs text-slate-400">–</span>
              <input
                type="date"
                aria-label="Diunggah sampai tanggal"
                value={filters.date_to}
                onChange={(e) => setFilters((f) => ({ ...f, date_to: e.target.value }))}
                className="h-9 min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-2 text-xs focus:border-blue-600 focus:outline-none"
              />
            </div>
          </div>

          {historyStatus === 'loading' ? (
            <LoadingState rows={5} />
          ) : historyStatus === 'error' ? (
            <ErrorState message={historyError} onRetry={() => void loadHistory()} />
          ) : history.rows.length === 0 ? (
            <EmptyState
              title="Belum Ada Riwayat Import"
              description="Riwayat berkas Excel yang diunggah ke sistem akan muncul di sini, termasuk yang gagal atau dibatalkan."
            />
          ) : (
            <>
              <div className="gov-scrollbar overflow-x-auto">
                <table className="w-full min-w-[960px] border-collapse text-left text-xs">
                  <thead>
                    <tr className="border-b border-slate-200 bg-slate-50 text-slate-600">
                      <th className="px-4 py-3 font-semibold">Nama Berkas</th>
                      <th className="px-4 py-3 font-semibold">SKPD / Tahun</th>
                      <th className="px-4 py-3 font-semibold">Diunggah Oleh</th>
                      <th className="px-4 py-3 font-semibold">Waktu Unggah</th>
                      <th className="px-4 py-3 text-right font-semibold">Baris</th>
                      <th className="px-4 py-3 text-right font-semibold">Valid</th>
                      <th className="px-4 py-3 text-right font-semibold">Bermasalah</th>
                      <th className="px-4 py-3 text-right font-semibold">Usulan Masuk</th>
                      <th className="px-4 py-3 font-semibold">Status</th>
                      <th className="px-4 py-3 font-semibold">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {history.rows.map((h) => (
                      <tr key={h.id} className="hover:bg-slate-50/70">
                        <td className="max-w-[240px] truncate px-4 py-3 font-semibold text-slate-900" title={h.fileName}>
                          {h.fileName}
                        </td>
                        <td className="px-4 py-3 text-slate-700">
                          {h.opd?.nama || '-'} · <span className="font-tabular">{h.tahun || '-'}</span>
                        </td>
                        <td className="px-4 py-3 text-slate-700">{h.uploaderName || '-'}</td>
                        <td className="px-4 py-3 font-tabular text-slate-500">{formatDateTimeID(h.uploadedAt)}</td>
                        <td className="px-4 py-3 text-right font-tabular">{h.totalRows}</td>
                        <td className="px-4 py-3 text-right font-tabular font-semibold text-emerald-700">{h.validRows}</td>
                        <td className="px-4 py-3 text-right font-tabular font-semibold text-red-700">{h.invalidRows}</td>
                        <td className="px-4 py-3 text-right font-tabular">{h.importedUsulan}</td>
                        <td className="px-4 py-3">
                          <StatusBadge status={h.status} />
                        </td>
                        <td className="px-4 py-3">
                          <button
                            type="button"
                            onClick={() => void openDetail(h.id)}
                            className="inline-flex items-center gap-1 whitespace-nowrap rounded border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
                          >
                            <Eye className="h-3.5 w-3.5" /> Detail
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <Pagination currentPage={historyPage} totalItems={history.total} pageSize={HISTORY_PAGE_SIZE} onPageChange={setHistoryPage} />
            </>
          )}
        </div>
      )}

      <Modal
        open={detailLoading || detail !== null || detailError !== null}
        onClose={closeDetail}
        title="Detail Import Excel"
        subtitle={detail ? detail.fileName : undefined}
        maxWidth="4xl"
        footer={
          detail ? (
            <>
              {detail.invalidRows > 0 && (
                <button
                  type="button"
                  disabled={busy === 'report'}
                  onClick={() => void handleDownloadReport(detail.id, setDetailError)}
                  className="inline-flex items-center gap-1.5 rounded-md border border-red-300 bg-red-50 px-3.5 py-2 text-xs font-semibold text-red-800 hover:bg-red-100 disabled:opacity-50"
                >
                  <Download className="h-3.5 w-3.5" /> Unduh Laporan Kesalahan
                </button>
              )}
              {detail.status === 'Pratinjau' && currentUser && canUpload && (
                <button
                  type="button"
                  disabled={busy !== null}
                  onClick={() => setDetailCancelOpen(true)}
                  className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                >
                  <XCircle className="h-3.5 w-3.5" /> Batalkan Import
                </button>
              )}
              <button
                type="button"
                onClick={closeDetail}
                className="rounded-md bg-slate-800 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-900"
              >
                Tutup
              </button>
            </>
          ) : undefined
        }
      >
        {detailLoading ? (
          <LoadingState rows={4} />
        ) : (
          <div className="space-y-4">
            {detailError && (
              <div className="flex items-start gap-2 rounded-md border border-red-200 bg-red-50 p-3 text-xs text-red-900">
                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                <span>{detailError}</span>
              </div>
            )}
            {detail && (
              <>
                <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-xs sm:grid-cols-4">
                  <div>
                    <dt className="text-slate-500">Status</dt>
                    <dd className="mt-0.5">
                      <StatusBadge status={detail.status} />
                    </dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">SKPD / Tahun</dt>
                    <dd className="mt-0.5 font-semibold text-slate-800">
                      {detail.opd?.nama || '-'} · {detail.tahun || '-'}
                    </dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">Diunggah</dt>
                    <dd className="mt-0.5 font-semibold text-slate-800">
                      {detail.uploaderName} · {formatDateTimeID(detail.uploadedAt)}
                    </dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">Ukuran Berkas</dt>
                    <dd className="mt-0.5 font-semibold text-slate-800">{formatSize(detail.fileSize)}</dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">Baris (valid / bermasalah)</dt>
                    <dd className="mt-0.5 font-tabular font-semibold text-slate-800">
                      {detail.totalRows} ({detail.validRows} / {detail.invalidRows})
                    </dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">Usulan (masuk / total)</dt>
                    <dd className="mt-0.5 font-tabular font-semibold text-slate-800">
                      {detail.importedUsulan} / {detail.totalUsulan}
                    </dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">Dikonfirmasi</dt>
                    <dd className="mt-0.5 font-semibold text-slate-800">{detail.confirmedAt ? formatDateTimeID(detail.confirmedAt) : '-'}</dd>
                  </div>
                </dl>
                {detail.failureReason && (
                  <div className="flex items-start gap-2 rounded-md border border-red-200 bg-red-50 p-3 text-xs text-red-900">
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                    <span>{detail.failureReason}</span>
                  </div>
                )}
                {detail.rows && detail.rows.length > 0 ? (
                  <RowTable rows={detail.rows} />
                ) : (
                  <p className="text-xs text-slate-500">Tidak ada baris data yang tercatat (berkas ditolak sebelum dibaca per baris).</p>
                )}
              </>
            )}
          </div>
        )}
      </Modal>

      <ConfirmDialog
        open={confirmOpen}
        onClose={() => setConfirmOpen(false)}
        onConfirm={() => void handleConfirmImport()}
        title="Konfirmasi Penyimpanan Import Excel"
        description={`Sebanyak ${summary?.totalUsulan ?? preview?.totalUsulan ?? 0} usulan (${summary?.totalRows ?? preview?.totalRows ?? 0} baris rincian) akan disimpan sebagai Draft tahun ${preview?.tahun ?? config.fiscalYear}. Server memvalidasi ulang seluruh berkas dalam satu transaksi; bila ada yang tidak valid, tidak ada data yang disimpan. Lanjutkan?`}
        confirmLabel="Ya, Simpan sebagai Draft"
        variant="primary"
      />
      <ConfirmDialog
        open={cancelOpen}
        onClose={() => setCancelOpen(false)}
        onConfirm={() => void handleCancelImport()}
        title="Batalkan Import?"
        description="Pratinjau ini akan ditandai Dibatalkan dan tidak bisa dikonfirmasi lagi. Tidak ada data anggaran yang disimpan atau dihapus."
        confirmLabel="Ya, Batalkan"
        variant="danger"
      />
      <ConfirmDialog
        open={detailCancelOpen}
        onClose={() => setDetailCancelOpen(false)}
        onConfirm={() => void handleCancelFromDetail()}
        title="Batalkan Import?"
        description="Pratinjau ini akan ditandai Dibatalkan dan tidak bisa dikonfirmasi lagi. Tidak ada data anggaran yang disimpan atau dihapus."
        confirmLabel="Ya, Batalkan"
        variant="danger"
      />
    </div>
  );
}
