import React, { useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle,
  CheckCircle2,
  ClipboardCheck,
  History,
  Loader2,
  PlayCircle,
  RotateCcw,
  Search,
  ShieldCheck,
  XCircle,
} from 'lucide-react';
import { ConfirmDialog } from '../components/ui/ConfirmDialog';
import { Modal } from '../components/ui/Modal';
import { Pagination } from '../components/ui/Pagination';
import { EmptyState, ErrorState, LoadingState } from '../components/ui/StateViews';
import { StatusBadge } from '../components/ui/StatusBadge';
import { useApp } from '../context/AppContext';
import { ApiError, errorMessage } from '../lib/api';
import { VerificationCheck, VerificationHistoryItem, verificationApi } from '../lib/verification';
import { EntryHistoryItem } from '../context/AppContext';
import { fetchBudgetEntry, useBudgetEntriesPage, useDebouncedValue } from '../lib/useBudgetEntriesPage';
import { BudgetEntry } from '../types/budget';
import {
  calculateDiffAndPct,
  formatDateTimeID,
  formatPercentage,
  formatRupiah,
} from '../utils/format';

export type VerificationSubView =
  | 'auto'
  | 'pengajuan'
  | 'menunggu'
  | 'dikembalikan'
  | 'disetujui';

interface VerificationPageProps {
  subView: VerificationSubView;
}

const VIEW_META: Record<VerificationSubView, { title: string; subtitle: string }> = {
  auto: {
    title: 'Pemeriksaan Otomatis Sistem',
    subtitle: 'Validasi kelengkapan prioritas, indikator, pengisian pagu perubahan, dan anomali selisih anggaran.',
  },
  pengajuan: {
    title: 'Daftar Seluruh Pengajuan Verifikasi',
    subtitle: 'Pantau seluruh usulan anggaran yang diajukan, menunggu verifikasi, dikembalikan, dan disetujui.',
  },
  menunggu: {
    title: 'Menunggu Verifikasi',
    subtitle: 'Daftar pengajuan RAPBD/RKA Perubahan yang menunggu pemeriksaan dan keputusan verifikator.',
  },
  dikembalikan: {
    title: 'Data Dikembalikan untuk Perbaikan',
    subtitle: 'Daftar data yang dikembalikan oleh verifikator beserta catatan perbaikan.',
  },
  disetujui: {
    title: 'Data Disetujui',
    subtitle: 'Daftar data anggaran yang telah lulus verifikasi dan siap masuk rekapitulasi.',
  },
};

export function VerificationPage({ subView }: VerificationPageProps) {
  const {
    currentUser,
    config,
    budgetVersion,
    verifyBudgetEntry,
    hasPermission,
    runAutoCheck,
    prioritasNasional,
    prioritasProvinsi,
    prioritasKabupaten,
    programList,
    kegiatanList,
    subkegiatanList,
    indikatorList,
    opdList,
    startEditEntry,
    focusedRecordId,
    setFocusedRecordId,
    dashboardSummary,
    fetchEntryHistory,
  } = useApp();

  const [filters, setFilters] = useState({ opdId: '', tahun: '', status: '', submittedFrom: '', submittedTo: '' });
  const [detailLoading, setDetailLoading] = useState(false);
  const [check, setCheck] = useState<VerificationCheck | null>(null);
  const [verificationHistory, setVerificationHistory] = useState<VerificationHistoryItem[]>([]);
  const [auditHistory, setAuditHistory] = useState<EntryHistoryItem[]>([]);
  const [detailError, setDetailError] = useState('');
  const [startingReview, setStartingReview] = useState(false);

  const [search, setSearch] = useState('');
  const [selectedEntry, setSelectedEntry] = useState<BudgetEntry | null>(null);
  const [highlightedId, setHighlightedId] = useState<string | null>(null);
  const [verifierNotes, setVerifierNotes] = useState('');
  const [noteError, setNoteError] = useState('');
  const [confirmApproveOpen, setConfirmApproveOpen] = useState(false);

  const canVerify = hasPermission('budget.verify');
  const [verifying, setVerifying] = useState(false);
  const [verifyError, setVerifyError] = useState('');
  const [verifyNotice, setVerifyNotice] = useState('');
  const meta = VIEW_META[subView];

  // Open a record referenced by a notification/log; it is loaded from the server.
  useEffect(() => {
    if (!focusedRecordId) return;
    const id = focusedRecordId;
    setFocusedRecordId(null);
    fetchBudgetEntry(id)
      .then((match) => {
        setHighlightedId(match.id);
        openVerificationModal(match);
      })
      .catch(() => undefined);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [focusedRecordId, setFocusedRecordId]);

  const [page, setPage] = useState(1);
  const pageSize = 10;
  const debouncedSearch = useDebouncedValue(search);

  useEffect(() => {
    setPage(1);
  }, [subView, debouncedSearch, filters]);

  /** Only the "all submissions" and "auto check" tabs let the user pick a status. */
  const statusSelectable = subView === 'pengajuan' || subView === 'auto';

  /** Each tab maps to a server filter; search runs on the server as well. */
  const viewFilters = useMemo(
    () => ({
      search: debouncedSearch,
      status:
        subView === 'menunggu'
          ? 'Diajukan'
          : subView === 'dikembalikan'
          ? 'Dikembalikan'
          : subView === 'disetujui'
          ? 'Disetujui'
          : filters.status || undefined,
      excludeStatus: subView === 'pengajuan' && !filters.status ? 'Draft' : undefined,
      opdId: filters.opdId || undefined,
      tahun: filters.tahun || undefined,
      submittedFrom: filters.submittedFrom || undefined,
      submittedTo: filters.submittedTo || undefined,
    }),
    [subView, debouncedSearch, filters]
  );

  const {
    rows: entries,
    total,
    lastPage,
    loading,
    error: listError,
    reload,
  } = useBudgetEntriesPage(viewFilters, page, pageSize, budgetVersion);

  useEffect(() => {
    if (!loading && page > lastPage) setPage(lastPage);
  }, [loading, page, lastPage]);

  /** Loads everything the verifier needs: rincian, server integrity check and history. */
  const loadEntryDetail = async (id: string) => {
    setDetailLoading(true);
    setDetailError('');
    try {
      const [full, chk, vHist, aHist] = await Promise.all([
        fetchBudgetEntry(id),
        canVerify ? verificationApi.check(id) : Promise.resolve(null),
        canVerify ? verificationApi.histories(id) : Promise.resolve([] as VerificationHistoryItem[]),
        fetchEntryHistory(id).catch(() => [] as EntryHistoryItem[]),
      ]);
      setSelectedEntry(full);
      setCheck(chk);
      setVerificationHistory(vHist);
      setAuditHistory(aHist);
    } catch (err) {
      setDetailError(errorMessage(err, 'Detail pengajuan gagal dimuat.'));
    } finally {
      setDetailLoading(false);
    }
  };

  const openVerificationModal = (entry: BudgetEntry) => {
    setSelectedEntry(entry);
    setCheck(null);
    setVerificationHistory([]);
    setAuditHistory([]);
    setVerifierNotes(entry.status === 'Diajukan' ? '' : entry.catatanVerifikator || '');
    setNoteError('');
    setVerifyError('');
    void loadEntryDetail(entry.id);
  };

  const closeModal = () => {
    setSelectedEntry(null);
    setCheck(null);
    setDetailError('');
  };

  const handleStartReview = async () => {
    if (!selectedEntry || startingReview) return;
    setStartingReview(true);
    setVerifyError('');
    try {
      const updated = await verificationApi.startReview(selectedEntry.id);
      setSelectedEntry((prev) => (prev ? { ...prev, reviewStartedBy: updated.reviewStartedBy, reviewStartedAt: updated.reviewStartedAt } : prev));
      setAuditHistory(await fetchEntryHistory(selectedEntry.id).catch(() => auditHistory));
    } catch (err) {
      setVerifyError(errorMessage(err, 'Pemeriksaan gagal dimulai.'));
    } finally {
      setStartingReview(false);
    }
  };

  const blockingIssues = check ? Object.values(check.blocking).flat() : [];

  const submitDecision = async (decision: 'Disetujui' | 'Dikembalikan', notes: string) => {
    if (!selectedEntry || verifying) return;
    setVerifying(true);
    setVerifyError('');
    try {
      await verifyBudgetEntry(selectedEntry.id, decision, notes);
      setVerifyNotice(`Usulan #${selectedEntry.nomorUrut} berhasil ${decision === 'Disetujui' ? 'disetujui' : 'dikembalikan'}.`);
      closeModal();
    } catch (err) {
      setVerifyError(errorMessage(err, 'Keputusan verifikasi gagal disimpan.'));
      // 409 = already decided by someone else, 422 = blocked; show the server's current state.
      if (err instanceof ApiError && (err.status === 409 || err.status === 422)) {
        void loadEntryDetail(selectedEntry.id);
        reload();
      }
    } finally {
      setVerifying(false);
    }
  };

  const handleReturn = () => {
    if (!selectedEntry) return;
    if (!verifierNotes.trim()) {
      setNoteError('Catatan verifikator wajib diisi saat mengembalikan data untuk perbaikan.');
      return;
    }
    if (verifierNotes.trim().length < 5) {
      setNoteError('Catatan verifikator minimal 5 karakter.');
      return;
    }
    void submitDecision('Dikembalikan', verifierNotes.trim());
  };

  const handleConfirmApprove = () => {
    if (!selectedEntry) return;
    // An empty note is stored by the server as "Disetujui tanpa catatan tambahan."
    void submitDecision('Disetujui', verifierNotes.trim());
  };

  const getNames = (e: BudgetEntry) => ({
    opd: opdList.find((o) => o.id === e.opdId),
    pn: prioritasNasional.find((x) => x.id === e.prioritasNasionalId),
    pp: prioritasProvinsi.find((x) => x.id === e.prioritasProvinsiId),
    pk: prioritasKabupaten.find((x) => x.id === e.prioritasKabupatenId),
    prog: programList.find((x) => x.id === e.programId),
    indProg: indikatorList.find((x) => x.id === e.indikatorProgramId),
    keg: kegiatanList.find((x) => x.id === e.kegiatanId),
    indKeg: indikatorList.find((x) => x.id === e.indikatorKegiatanId),
    sub: subkegiatanList.find((x) => x.id === e.subkegiatanId),
    indSub: indikatorList.find((x) => x.id === e.indikatorSubkegiatanId),
  });

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-xl font-bold text-slate-900">{meta.title}</h1>
        <p className="mt-1 text-xs text-slate-500">{meta.subtitle}</p>
      </div>

      {verifyNotice && (
        <p className="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs text-emerald-800">
          {verifyNotice}
        </p>
      )}

      {/* Verification dashboard (server summary for the active fiscal year) */}
      {dashboardSummary && (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          {[
            { label: 'Total Pengajuan', value: dashboardSummary.totalPengajuan, tone: 'text-slate-900', border: 'border-slate-200' },
            { label: 'Menunggu Verifikasi', value: dashboardSummary.menungguVerifikasi, tone: 'text-blue-800', border: 'border-blue-200' },
            { label: 'Dikembalikan', value: dashboardSummary.dikembalikan, tone: 'text-red-700', border: 'border-red-200' },
            { label: 'Disetujui', value: dashboardSummary.disetujui, tone: 'text-emerald-700', border: 'border-emerald-200' },
          ].map((s) => (
            <div key={s.label} className={`rounded-lg border ${s.border} bg-white px-4 py-3`}>
              <p className="text-[11px] font-medium text-slate-500">
                {s.label} <span className="text-slate-400">· TA {dashboardSummary.tahun || config.fiscalYear}</span>
              </p>
              <p className={`mt-1 font-tabular text-xl font-bold ${s.tone}`}>{s.value}</p>
            </div>
          ))}
        </div>
      )}

      {/* Search & filters */}
      <div className="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div className="relative flex-1 max-w-md">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Cari program, subkegiatan, atau pengusul..."
            className="w-full rounded-md border border-slate-300 py-2 pl-9 pr-3 text-xs text-slate-900 focus:border-blue-600 focus:outline-none"
          />
        </div>
        <span className="text-xs font-medium text-slate-600 tabular-nums">
          Total ditampilkan: <strong className="text-slate-900">{total}</strong> data
        </span>
      </div>
      <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-5">
        {config.opdEnabled && currentUser?.role !== 'OPERATOR' && (
          <select
            aria-label="Filter SKPD"
            value={filters.opdId}
            onChange={(e) => setFilters((f) => ({ ...f, opdId: e.target.value }))}
            className="h-9 rounded-md border border-slate-300 bg-white px-2.5 text-xs focus:border-blue-600 focus:outline-none"
          >
            <option value="">Semua SKPD</option>
            {opdList.map((o) => (
              <option key={o.id} value={o.id}>
                {o.nama}
              </option>
            ))}
          </select>
        )}
        <input
          aria-label="Filter tahun"
          inputMode="numeric"
          maxLength={4}
          value={filters.tahun}
          onChange={(e) => setFilters((f) => ({ ...f, tahun: e.target.value.replace(/\D/g, '').slice(0, 4) }))}
          placeholder="Tahun (mis. 2026)"
          className="h-9 rounded-md border border-slate-300 bg-white px-2.5 text-xs focus:border-blue-600 focus:outline-none"
        />
        {statusSelectable && (
          <select
            aria-label="Filter status"
            value={filters.status}
            onChange={(e) => setFilters((f) => ({ ...f, status: e.target.value }))}
            className="h-9 rounded-md border border-slate-300 bg-white px-2.5 text-xs focus:border-blue-600 focus:outline-none"
          >
            <option value="">{subView === 'pengajuan' ? 'Semua Status (tanpa Draft)' : 'Semua Status'}</option>
            <option value="Diajukan">Menunggu Verifikasi</option>
            <option value="Dikembalikan">Dikembalikan</option>
            <option value="Disetujui">Disetujui</option>
            {subView === 'auto' && <option value="Draft">Draft</option>}
          </select>
        )}
        <div className="flex items-center gap-1.5 lg:col-span-2">
          <span className="shrink-0 text-[11px] font-medium text-slate-500">Diajukan</span>
          <input
            type="date"
            aria-label="Diajukan dari tanggal"
            value={filters.submittedFrom}
            onChange={(e) => setFilters((f) => ({ ...f, submittedFrom: e.target.value }))}
            className="h-9 min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-2 text-xs focus:border-blue-600 focus:outline-none"
          />
          <span className="text-xs text-slate-400">–</span>
          <input
            type="date"
            aria-label="Diajukan sampai tanggal"
            value={filters.submittedTo}
            onChange={(e) => setFilters((f) => ({ ...f, submittedTo: e.target.value }))}
            className="h-9 min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-2 text-xs focus:border-blue-600 focus:outline-none"
          />
          {(filters.opdId || filters.tahun || filters.status || filters.submittedFrom || filters.submittedTo) && (
            <button
              type="button"
              onClick={() => setFilters({ opdId: '', tahun: '', status: '', submittedFrom: '', submittedTo: '' })}
              className="shrink-0 rounded-md border border-slate-300 bg-white px-2.5 py-2 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
            >
              Reset
            </button>
          )}
        </div>
      </div>
      </div>

      {/* List */}
      {loading && entries.length === 0 ? (
        <LoadingState rows={6} />
      ) : listError ? (
        <ErrorState message={listError} onRetry={reload} />
      ) : total === 0 ? (
        <EmptyState
          title="Tidak Ada Data Verifikasi"
          description="Belum ada entri data anggaran pada kategori verifikasi ini."
        />
      ) : (
        <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
          <div className="gov-scrollbar overflow-x-auto">
            <table className="w-full min-w-[980px] border-collapse text-left text-xs">
              <thead>
                <tr className="border-b border-slate-200 bg-slate-50 text-slate-600">
                  <th className="px-4 py-3 font-semibold w-14">No.</th>
                  {config.opdEnabled && <th className="px-4 py-3 font-semibold w-32">SKPD</th>}
                  <th className="px-4 py-3 font-semibold">Program & Subkegiatan</th>
                  <th className="px-4 py-3 font-semibold text-right">KUA PPAS (Subkeg.)</th>
                  <th className="px-4 py-3 font-semibold text-right">RAPBD Perubahan</th>
                  <th className="px-4 py-3 font-semibold">Pemeriksaan Otomatis</th>
                  <th className="px-4 py-3 font-semibold">Status</th>
                  <th className="px-4 py-3 font-semibold text-right">Tindakan</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {entries.map((entry, idx) => {
                  const info = getNames(entry);
                  const auto = runAutoCheck(entry);
                  const warningCount = auto.checks.filter((c) => c.status === 'peringatan').length;
                  const failCount = auto.checks.filter((c) => c.status === 'gagal').length;

                  return (
                    <tr
                      key={entry.id}
                      className={`hover:bg-slate-50/80 transition-colors ${
                        highlightedId === entry.id ? 'bg-blue-50/70' : ''
                      }`}
                    >
                      <td className="px-4 py-3 font-tabular text-slate-500">{(page - 1) * pageSize + idx + 1}</td>
                      {config.opdEnabled && (
                        <td className="px-4 py-3 font-semibold text-slate-800">
                          {info.opd?.nama || '-'}
                        </td>
                      )}
                      <td className="px-4 py-3">
                        <p className="font-semibold text-slate-900">{info.sub?.nama}</p>
                        <p className="mt-0.5 text-[11px] text-slate-500">
                          {info.prog?.nama} · Pengusul: {entry.createdBy}
                          {entry.submittedAt ? ` · Diajukan ${formatDateTimeID(entry.submittedAt)}` : ''}
                        </p>
                        {entry.status === 'Diajukan' && entry.reviewStartedBy && (
                          <p className="mt-0.5 text-[11px] font-medium text-blue-700">Sedang diperiksa: {entry.reviewStartedBy}</p>
                        )}
                      </td>
                      <td className="px-4 py-3 text-right font-tabular text-slate-800 whitespace-nowrap">
                        {formatRupiah(entry.kuaPpas.subkegiatan)}
                      </td>
                      <td className="px-4 py-3 text-right font-tabular font-semibold text-blue-800 whitespace-nowrap">
                        {entry.rapbdPerubahan.subkegiatan !== null
                          ? formatRupiah(entry.rapbdPerubahan.subkegiatan)
                          : 'Belum diisi'}
                      </td>
                      <td className="px-4 py-3">
                        {failCount > 0 ? (
                          <span className="inline-flex items-center gap-1 text-xs font-semibold text-red-700">
                            <XCircle className="h-3.5 w-3.5" />
                            <span>{failCount} Gagal</span>
                          </span>
                        ) : warningCount > 0 ? (
                          <span className="inline-flex items-center gap-1 text-xs font-semibold text-amber-700">
                            <AlertTriangle className="h-3.5 w-3.5" />
                            <span>{warningCount} Peringatan</span>
                          </span>
                        ) : (
                          <span className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700">
                            <CheckCircle2 className="h-3.5 w-3.5" />
                            <span>Semua Lolos</span>
                          </span>
                        )}
                      </td>
                      <td className="px-4 py-3">
                        <StatusBadge status={entry.status} />
                      </td>
                      <td className="px-4 py-3 text-right">
                        <div className="flex items-center justify-end gap-1.5">
                          <button
                            type="button"
                            onClick={() => openVerificationModal(entry)}
                            className="inline-flex items-center gap-1 rounded border border-blue-200 bg-blue-50 px-2.5 py-1.5 text-xs font-semibold text-blue-800 hover:bg-blue-100 whitespace-nowrap"
                          >
                            <ClipboardCheck className="h-3.5 w-3.5" />
                            <span>{canVerify && entry.status === 'Diajukan' ? 'Periksa' : 'Detail'}</span>
                          </button>
                          {entry.status === 'Dikembalikan' &&
                            (currentUser?.role === 'OPERATOR' || currentUser?.role === 'ADMIN') && (
                              <button
                                type="button"
                                onClick={() => startEditEntry(entry.id)}
                                className="rounded border border-amber-300 bg-amber-50 px-2.5 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100 whitespace-nowrap"
                              >
                                Perbaiki
                              </button>
                            )}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
          <Pagination currentPage={page} totalItems={total} pageSize={pageSize} onPageChange={setPage} />
        </div>
      )}

      {/* Detail & Verification Decision Modal */}
      <Modal
        open={selectedEntry !== null}
        onClose={closeModal}
        title={
          selectedEntry
            ? `Pemeriksaan Verifikasi Usulan #${selectedEntry.nomorUrut}`
            : ''
        }
        subtitle={
          selectedEntry
            ? `${selectedEntry.submittedAt ? `Diajukan ${formatDateTimeID(selectedEntry.submittedAt)}` : `Diperbarui ${formatDateTimeID(selectedEntry.updatedAt)}`} · Pengusul: ${selectedEntry.createdBy}`
            : ''
        }
        maxWidth="4xl"
        footer={
          selectedEntry && (
            <>
              <button
                type="button"
                onClick={closeModal}
                className="rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
              >
                Tutup
              </button>
              {canVerify && selectedEntry.status === 'Diajukan' && (
                <>
                  {!selectedEntry.reviewStartedAt && (
                    <button
                      type="button"
                      onClick={() => void handleStartReview()}
                      disabled={startingReview || detailLoading}
                      className="inline-flex items-center gap-1.5 rounded-md border border-blue-300 bg-blue-50 px-4 py-2 text-xs font-semibold text-blue-800 hover:bg-blue-100 disabled:opacity-50"
                    >
                      {startingReview ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <PlayCircle className="h-3.5 w-3.5" />}
                      <span>Mulai Periksa</span>
                    </button>
                  )}
                  <button
                    type="button"
                    onClick={handleReturn}
                    disabled={verifying}
                    className="inline-flex items-center gap-1.5 rounded-md border border-red-300 bg-red-50 px-4 py-2 text-xs font-semibold text-red-800 hover:bg-red-100 disabled:opacity-50"
                  >
                    <RotateCcw className="h-3.5 w-3.5" />
                    <span>Kembalikan untuk Perbaikan</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => setConfirmApproveOpen(true)}
                    disabled={verifying || detailLoading || !check || !check.autoCheck.passed || blockingIssues.length > 0}
                    title={blockingIssues.length > 0 ? 'Masih ada masalah integritas yang memblokir persetujuan.' : undefined}
                    className="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40"
                  >
                    <ShieldCheck className="h-3.5 w-3.5" />
                    <span>{verifying ? 'Menyimpan...' : 'Setujui Data'}</span>
                  </button>
                </>
              )}
            </>
          )
        }
      >
        {selectedEntry && (() => {
          const info = getNames(selectedEntry);
          const auto = runAutoCheck(selectedEntry);
          const dProg = calculateDiffAndPct(
            selectedEntry.kuaPpas.program,
            selectedEntry.rapbdPerubahan.program
          );
          const dKeg = calculateDiffAndPct(
            selectedEntry.kuaPpas.kegiatan,
            selectedEntry.rapbdPerubahan.kegiatan
          );
          const dSub = calculateDiffAndPct(
            selectedEntry.kuaPpas.subkegiatan,
            selectedEntry.rapbdPerubahan.subkegiatan
          );

          return (
            <div className="space-y-5 text-xs">
              {detailError && (
                <p className="rounded border border-red-200 bg-red-50 px-3 py-2 text-red-700">{detailError}</p>
              )}
              {selectedEntry.status === 'Diajukan' && (
                <div
                  className={`flex items-start gap-2 rounded border px-3 py-2.5 ${
                    selectedEntry.reviewStartedAt ? 'border-blue-200 bg-blue-50 text-blue-900' : 'border-slate-200 bg-slate-50 text-slate-700'
                  }`}
                >
                  <ClipboardCheck className="mt-0.5 h-4 w-4 shrink-0" />
                  <p>
                    {selectedEntry.reviewStartedAt
                      ? `Sedang diperiksa oleh ${selectedEntry.reviewStartedBy || 'verifikator'} sejak ${formatDateTimeID(selectedEntry.reviewStartedAt)}.`
                      : canVerify
                      ? 'Pengajuan belum mulai diperiksa. Klik "Mulai Periksa" agar operator mendapat notifikasi bahwa usulannya sedang diperiksa.'
                      : 'Pengajuan menunggu pemeriksaan verifikator.'}
                  </p>
                </div>
              )}
              {/* Priorities */}
              <div>
                <h4 className="mb-2 font-bold text-slate-900">1. Informasi Prioritas Pembangunan</h4>
                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                  <div className="rounded border border-slate-200 bg-slate-50 p-3">
                    <p className="text-[11px] font-semibold text-slate-500">Prioritas Nasional</p>
                    <p className="mt-1 font-medium text-slate-900">
                      {info.pn?.kode} · {info.pn?.nama}
                    </p>
                  </div>
                  <div className="rounded border border-slate-200 bg-slate-50 p-3">
                    <p className="text-[11px] font-semibold text-slate-500">Prioritas Provinsi</p>
                    <p className="mt-1 font-medium text-slate-900">
                      {info.pp?.kode} · {info.pp?.nama}
                    </p>
                  </div>
                  <div className="rounded border border-slate-200 bg-slate-50 p-3">
                    <p className="text-[11px] font-semibold text-slate-500">Prioritas Kabupaten</p>
                    <p className="mt-1 font-medium text-slate-900">
                      {info.pk?.kode} · {info.pk?.nama}
                    </p>
                  </div>
                </div>
              </div>

              {/* Program, Kegiatan, Subkegiatan & Indikator */}
              <div>
                <h4 className="mb-2 font-bold text-slate-900">
                  2. Program, Kegiatan, Subkegiatan & Indikator
                </h4>
                <div className="divide-y divide-slate-100 rounded border border-slate-200">
                  <div className="p-3">
                    <p className="font-semibold text-slate-900">
                      Program: {info.prog?.kode} · {info.prog?.nama}
                    </p>
                    <p className="mt-0.5 text-slate-600">
                      Indikator: {info.indProg?.nama} (Target: {info.indProg?.target}{' '}
                      {info.indProg?.satuan})
                    </p>
                  </div>
                  <div className="p-3">
                    <p className="font-semibold text-slate-900">
                      Kegiatan: {info.keg?.kode} · {info.keg?.nama}
                    </p>
                    <p className="mt-0.5 text-slate-600">
                      Indikator: {info.indKeg?.nama} (Target: {info.indKeg?.target}{' '}
                      {info.indKeg?.satuan})
                    </p>
                  </div>
                  <div className="p-3">
                    <p className="font-semibold text-slate-900">
                      Subkegiatan: {info.sub?.kode} · {info.sub?.nama}
                    </p>
                    <p className="mt-0.5 text-slate-600">
                      Indikator: {info.indSub?.nama} (Target: {info.indSub?.target}{' '}
                      {info.indSub?.satuan})
                    </p>
                  </div>
                </div>
              </div>

              {/* Pagu Table */}
              <div>
                <h4 className="mb-2 font-bold text-slate-900">
                  3. Perbandingan Pagu KUA PPAS & RAPBD/RKA Perubahan
                </h4>
                <div className="overflow-x-auto rounded border border-slate-200">
                  <table className="w-full border-collapse text-xs">
                    <thead>
                      <tr className="border-b border-slate-200 bg-slate-50 text-slate-700">
                        <th className="px-3 py-2 text-left font-semibold">Jenis Pagu</th>
                        <th className="px-3 py-2 text-right font-semibold">Program</th>
                        <th className="px-3 py-2 text-right font-semibold">Kegiatan</th>
                        <th className="px-3 py-2 text-right font-semibold">Subkegiatan</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 font-tabular">
                      <tr>
                        <td className="px-3 py-2 font-sans font-semibold">KUA PPAS</td>
                        <td className="px-3 py-2 text-right">
                          {formatRupiah(selectedEntry.kuaPpas.program)}
                        </td>
                        <td className="px-3 py-2 text-right">
                          {formatRupiah(selectedEntry.kuaPpas.kegiatan)}
                        </td>
                        <td className="px-3 py-2 text-right">
                          {formatRupiah(selectedEntry.kuaPpas.subkegiatan)}
                        </td>
                      </tr>
                      <tr>
                        <td className="px-3 py-2 font-sans font-semibold text-blue-800">
                          RAPBD/RKA Perubahan
                        </td>
                        <td className="px-3 py-2 text-right font-semibold text-blue-800">
                          {formatRupiah(selectedEntry.rapbdPerubahan.program)}
                        </td>
                        <td className="px-3 py-2 text-right font-semibold text-blue-800">
                          {formatRupiah(selectedEntry.rapbdPerubahan.kegiatan)}
                        </td>
                        <td className="px-3 py-2 text-right font-semibold text-blue-800">
                          {formatRupiah(selectedEntry.rapbdPerubahan.subkegiatan)}
                        </td>
                      </tr>
                      <tr className="bg-slate-50">
                        <td className="px-3 py-2 font-sans font-semibold">Selisih</td>
                        <td className="px-3 py-2 text-right font-semibold">
                          {formatRupiah(dProg.diff)} ({formatPercentage(dProg.pct)})
                        </td>
                        <td className="px-3 py-2 text-right font-semibold">
                          {formatRupiah(dKeg.diff)} ({formatPercentage(dKeg.pct)})
                        </td>
                        <td className="px-3 py-2 text-right font-semibold">
                          {formatRupiah(dSub.diff)} ({formatPercentage(dSub.pct)})
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>

              {/* Rincian */}
              <div>
                <h4 className="mb-2 font-bold text-slate-900">
                  Rincian Anggaran Subkegiatan{' '}
                  {detailLoading && <Loader2 className="ml-1 inline h-3.5 w-3.5 animate-spin text-slate-400" />}
                </h4>
                {selectedEntry.details && selectedEntry.details.length > 0 ? (
                  <div className="overflow-x-auto rounded border border-slate-200">
                    <table className="w-full min-w-[640px] border-collapse text-xs">
                      <thead>
                        <tr className="border-b border-slate-200 bg-slate-50 text-slate-700">
                          <th className="w-10 px-3 py-2 text-left font-semibold">No</th>
                          <th className="px-3 py-2 text-left font-semibold">Uraian</th>
                          <th className="px-3 py-2 text-right font-semibold">Volume</th>
                          <th className="px-3 py-2 text-left font-semibold">Satuan</th>
                          <th className="px-3 py-2 text-right font-semibold">Harga Satuan</th>
                          <th className="px-3 py-2 text-right font-semibold">Jumlah</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-100">
                        {selectedEntry.details.map((d, i) => (
                          <tr key={d.id ?? i}>
                            <td className="px-3 py-2 font-tabular text-slate-500">{i + 1}</td>
                            <td className="px-3 py-2 text-slate-800">
                              {d.uraian}
                              {d.keterangan && <span className="block text-[11px] text-slate-500">{d.keterangan}</span>}
                            </td>
                            <td className="px-3 py-2 text-right font-tabular">{d.volume}</td>
                            <td className="px-3 py-2">{d.satuan}</td>
                            <td className="px-3 py-2 text-right font-tabular">{formatRupiah(d.hargaSatuan)}</td>
                            <td className="px-3 py-2 text-right font-tabular font-semibold">{formatRupiah(d.jumlah)}</td>
                          </tr>
                        ))}
                      </tbody>
                      <tfoot>
                        <tr className="border-t border-slate-200 bg-slate-50 font-semibold">
                          <td colSpan={5} className="px-3 py-2 text-right">Total Rincian</td>
                          <td className="px-3 py-2 text-right font-tabular text-blue-800">
                            {formatRupiah(selectedEntry.details.reduce((sum, d) => sum + (d.jumlah ?? 0), 0))}
                          </td>
                        </tr>
                      </tfoot>
                    </table>
                  </div>
                ) : (
                  <p className="rounded border border-slate-200 bg-slate-50 px-3 py-2 text-slate-600">
                    {detailLoading ? 'Memuat rincian…' : 'Belum ada rincian anggaran.'}
                  </p>
                )}
              </div>

              {/* Server integrity check (blocks approval) */}
              {canVerify && check && (
                <div>
                  <h4 className="mb-2 font-bold text-slate-900">Pemeriksaan Integritas Server</h4>
                  {blockingIssues.length === 0 ? (
                    <div className="flex items-start gap-2.5 rounded border border-emerald-200 bg-emerald-50/50 px-3 py-2.5 text-emerald-900">
                      <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                      <p>
                        Hierarki master data valid dan total {check.rincian.jumlahBaris} rincian ({formatRupiah(check.rincian.total)}) sama dengan
                        Pagu RAPBD Subkegiatan.
                      </p>
                    </div>
                  ) : (
                    <div className="flex items-start gap-2.5 rounded border border-red-200 bg-red-50 px-3 py-2.5 text-red-900">
                      <XCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                      <div>
                        <p className="font-semibold">Persetujuan diblokir. Kembalikan ke operator untuk diperbaiki:</p>
                        <ul className="mt-1 list-disc space-y-0.5 pl-4">
                          {blockingIssues.map((msg, i) => (
                            <li key={i}>{msg}</li>
                          ))}
                        </ul>
                      </div>
                    </div>
                  )}
                </div>
              )}

              {/* Automated Check Results */}
              <div>
                <h4 className="mb-2 font-bold text-slate-900">4. Hasil Pemeriksaan Otomatis</h4>
                <div className="space-y-2">
                  {auto.checks.map((chk) => (
                    <div
                      key={chk.id}
                      className={`flex items-start gap-2.5 rounded border px-3 py-2.5 ${
                        chk.status === 'lolos'
                          ? 'border-emerald-200 bg-emerald-50/50 text-emerald-900'
                          : chk.status === 'peringatan'
                          ? 'border-amber-200 bg-amber-50/60 text-amber-900'
                          : 'border-red-200 bg-red-50 text-red-900'
                      }`}
                    >
                      {chk.status === 'lolos' ? (
                        <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                      ) : chk.status === 'peringatan' ? (
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                      ) : (
                        <XCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                      )}
                      <div>
                        <p className="font-semibold">{chk.label}</p>
                        <p className="mt-0.5 text-[11px] opacity-90">{chk.detail}</p>
                      </div>
                    </div>
                  ))}
                </div>
              </div>

              {/* Operator note & Verifier note */}
              {selectedEntry.catatanOperator && (
                <div className="rounded border border-slate-200 bg-slate-50 p-3">
                  <p className="font-semibold text-slate-700">Catatan Operator:</p>
                  <p className="mt-0.5 text-slate-600">{selectedEntry.catatanOperator}</p>
                </div>
              )}

              {/* History */}
              {(verificationHistory.length > 0 || auditHistory.length > 0) && (
                <div>
                  <h4 className="mb-2 flex items-center gap-1.5 font-bold text-slate-900">
                    <History className="h-3.5 w-3.5" /> Riwayat Pengajuan & Verifikasi
                  </h4>
                  {verificationHistory.length > 0 && (
                    <ul className="mb-2 space-y-1.5">
                      {verificationHistory.map((h) => (
                        <li
                          key={h.id}
                          className={`rounded border px-3 py-2 ${
                            h.decision === 'Disetujui' ? 'border-emerald-200 bg-emerald-50/50' : 'border-red-200 bg-red-50/60'
                          }`}
                        >
                          <p className="font-semibold text-slate-900">
                            {h.decision} oleh {h.verifierName}
                            <span className="ml-1 font-normal text-slate-500">· {formatDateTimeID(h.createdAt)}</span>
                          </p>
                          {h.notes && <p className="mt-0.5 text-slate-700">{h.notes}</p>}
                        </li>
                      ))}
                    </ul>
                  )}
                  {auditHistory.length > 0 && (
                    <ol className="max-h-48 space-y-1 overflow-y-auto rounded border border-slate-200 p-2">
                      {[...auditHistory].reverse().map((h) => (
                        <li key={h.id} className="flex gap-2 text-[11px]">
                          <span className="shrink-0 font-tabular text-slate-500">{formatDateTimeID(h.timestamp)}</span>
                          <span className="text-slate-800">
                            <span className="font-semibold">{h.action}</span> oleh {h.userName}
                            {h.notes ? <span className="text-slate-500"> ({h.notes})</span> : null}
                          </span>
                        </li>
                      ))}
                    </ol>
                  )}
                </div>
              )}

              <div>
                <label
                  htmlFor="verifier-note"
                  className="mb-1.5 block font-bold text-slate-800"
                >
                  Catatan Verifikator {canVerify ? '(Wajib diisi bila mengembalikan data)' : ''}
                </label>
                <textarea
                  id="verifier-note"
                  rows={3}
                  disabled={!canVerify}
                  value={verifierNotes}
                  onChange={(e) => {
                    setVerifierNotes(e.target.value);
                    setNoteError('');
                  }}
                  placeholder="Tuliskan catatan hasil verifikasi atau poin perbaikan yang diperlukan..."
                  className="w-full rounded-md border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:border-blue-600 focus:outline-none disabled:bg-slate-100"
                />
                {noteError && <p className="mt-1 text-xs font-medium text-red-600">{noteError}</p>}
                {verifyError && (
                  <p className="mt-2 rounded border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                    {verifyError}
                  </p>
                )}
              </div>
            </div>
          );
        })()}
      </Modal>

      <ConfirmDialog
        open={confirmApproveOpen}
        onClose={() => setConfirmApproveOpen(false)}
        onConfirm={handleConfirmApprove}
        title="Konfirmasi Persetujuan Data Anggaran"
        description="Data yang disetujui akan masuk ke dalam rekapitulasi dan laporan resmi RAPBD/RKA Perubahan 2026 serta tidak dapat diubah langsung oleh operator. Lanjutkan persetujuan?"
        confirmLabel="Ya, Setujui Data"
        variant="success"
      />
    </div>
  );
}
