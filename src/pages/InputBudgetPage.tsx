import { statusLabel } from '../lib/status';
import React, { useEffect, useMemo, useState } from 'react';
import {
  AlertCircle,
  ArrowLeft,
  ArrowRight,
  CheckCircle2,
  ClipboardCheck,
  CopyCheck,
  Info,
  RotateCcw,
  Save,
  Send,
  Sparkles,
} from 'lucide-react';
import { ConfirmDialog } from '../components/ui/ConfirmDialog';
import { CurrencyInput } from '../components/ui/CurrencyInput';
import { SearchableSelect } from '../components/ui/SearchableSelect';
import { BudgetDetailEditor, DetailRow, newDetailRow } from '../components/BudgetDetailEditor';
import { SubmissionCheck, useApp } from '../context/AppContext';
import { sumJumlah, validateDetailRow } from '../lib/budgetCalc';
import { errorMessage, fieldErrors } from '../lib/api';
import { BUDGET_FIELD_TO_FORM, detailErrorKey } from '../lib/mappers';
import { fetchBudgetEntry } from '../lib/useBudgetEntriesPage';
import { BudgetEntry, BudgetEntryDetail } from '../types/budget';
import { calculateDiffAndPct, formatPercentage, formatRupiah } from '../utils/format';
import { VERIFICATION_MENU_ENABLED } from '../lib/permissions';

interface LocalDraftSnapshot {
  savedAt: string;
  step: 1 | 2 | 3;
  opdId: string;
  prioritasNasionalId: string;
  prioritasProvinsiId: string;
  prioritasKabupatenId: string;
  programNama: string;
  indikatorProgramNama: string;
  kegiatanNama: string;
  indikatorKegiatanNama: string;
  subkegiatanNama: string;
  indikatorSubkegiatanNama: string;
  kuaProgram: number | null;
  kuaKegiatan: number | null;
  kuaSubkegiatan: number | null;
  perProgram: number | null;
  perKegiatan: number | null;
  perSubkegiatan: number | null;
  sumberDana: string;
  pelaksanaOpd: string;
  catatanOperator: string;
  details?: Omit<DetailRow, 'key'>[];
}

const toDetailRows = (details?: BudgetEntryDetail[]): DetailRow[] =>
  (details ?? []).map((d) => ({
    ...newDetailRow(),
    uraian: d.uraian,
    volume: d.volume,
    satuan: d.satuan,
    hargaSatuan: d.hargaSatuan,
    keterangan: d.keterangan,
  }));

/** Labels for submission-check issues that are not tied to a single form field. */
const ISSUE_LABELS: Record<string, string> = {
  periode: 'Periode pengajuan',
  status: 'Status data',
  created_by: 'Kepemilikan draft',
  details: 'Rincian anggaran',
  rapbd_subkegiatan: 'Pagu RAPBD Subkegiatan',
  rapbd_program: 'Pagu RAPBD Program',
  rapbd_kegiatan: 'Pagu RAPBD Kegiatan',
  indikator_program_id: 'Indikator Program',
  indikator_kegiatan_id: 'Indikator Kegiatan',
  indikator_subkegiatan_id: 'Indikator Subkegiatan',
  catatan_operator: 'Catatan operator',
  opd_id: 'SKPD',
  tahun: 'Tahun anggaran',
};

const SUMBER_DANA_PRESETS = [
  'Dana Alokasi Umum (DAU)',
  'Pendapatan Asli Daerah (PAD)',
  'DAU & PAD',
  'DAK Fisik Pendidikan & DAU',
  'DAK Fisik Kesehatan & DBHCHT',
  'DAK Non-Fisik BOK & PAD',
  'DAU Infrastruktur & Dana Bagi Hasil',
  'APBD Murni & Perubahan',
];

export function InputBudgetPage() {
  const {
    config,
    currentUser,
    editingEntryId,
    setEditingEntryId,
    saveBudgetDraft,
    submitBudgetEntry,
    checkSubmission,
    setActiveRoute,
    opdList,
    prioritasNasional,
    prioritasProvinsi,
    prioritasKabupaten,
    programList,
    kegiatanList,
    subkegiatanList,
    indikatorList,
  } = useApp();

  // The entry being edited is loaded from the server (lists are paged, so it may not be in memory).
  const [existingEntry, setExistingEntry] = useState<BudgetEntry | null>(null);
  const [entryLoadError, setEntryLoadError] = useState<string | null>(null);
  const [loadingEntry, setLoadingEntry] = useState(false);
  useEffect(() => {
    if (!editingEntryId) {
      setExistingEntry(null);
      setEntryLoadError(null);
      return;
    }
    let cancelled = false;
    setLoadingEntry(true);
    setEntryLoadError(null);
    fetchBudgetEntry(editingEntryId)
      .then((entry) => {
        if (!cancelled) setExistingEntry(entry);
      })
      .catch((err) => {
        if (!cancelled) setEntryLoadError(errorMessage(err, 'Data yang akan diedit gagal dimuat.'));
      })
      .finally(() => {
        if (!cancelled) setLoadingEntry(false);
      });
    return () => {
      cancelled = true;
    };
  }, [editingEntryId]);

  const [step, setStep] = useState<1 | 2 | 3>(1);

  // Bagian A
  const [opdId, setOpdId] = useState(
    currentUser?.opdId || (currentUser?.role === 'OPERATOR' ? '' : opdList[0]?.id || '')
  );
  const [prioritasNasionalId, setPrioritasNasionalId] = useState('');
  const [prioritasProvinsiId, setPrioritasProvinsiId] = useState('');
  const [prioritasKabupatenId, setPrioritasKabupatenId] = useState('');

  // Bagian B
  const [programNama, setProgramNama] = useState('');
  const [indikatorProgramNama, setIndikatorProgramNama] = useState('');
  const [kegiatanNama, setKegiatanNama] = useState('');
  const [indikatorKegiatanNama, setIndikatorKegiatanNama] = useState('');
  const [subkegiatanNama, setSubkegiatanNama] = useState('');
  const [indikatorSubkegiatanNama, setIndikatorSubkegiatanNama] = useState('');

  // Bagian C
  const [kuaProgram, setKuaProgram] = useState<number | null>(null);
  const [kuaKegiatan, setKuaKegiatan] = useState<number | null>(null);
  const [kuaSubkegiatan, setKuaSubkegiatan] = useState<number | null>(null);

  const [perProgram, setPerProgram] = useState<number | null>(null);
  const [perKegiatan, setPerKegiatan] = useState<number | null>(null);
  const [details, setDetails] = useState<DetailRow[]>([]);
  /** Pagu RAPBD Subkegiatan = total rincian (preview only; the server recalculates on save). */
  const perSubkegiatan = useMemo(() => sumJumlah(details), [details]);

  const [sumberDana, setSumberDana] = useState('');
  const [pelaksanaOpd, setPelaksanaOpd] = useState('');
  const [catatanOperator, setCatatanOperator] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [feedbackMsg, setFeedbackMsg] = useState<string | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  /** Id of a new entry already saved in this session, so a retry updates it instead of creating another. */
  const [savedEntryId, setSavedEntryId] = useState<string | null>(null);
  const [checkResult, setCheckResult] = useState<SubmissionCheck | null>(null);
  const [checking, setChecking] = useState(false);

  /** Operators may only propose for their own SKPD (enforced again by the API). */
  const isOperator = currentUser?.role === 'OPERATOR';
  const selectableOpd = useMemo(
    () => (isOperator && currentUser?.opdId ? opdList.filter((o) => o.id === currentUser.opdId) : opdList),
    [isOperator, currentUser?.opdId, opdList]
  );
  const [confirmSubmitOpen, setConfirmSubmitOpen] = useState(false);

  // Auto-cascade cues
  const [autoFillHintA, setAutoFillHintA] = useState<string | null>(null);
  const [pendingRecovery, setPendingRecovery] = useState<LocalDraftSnapshot | null>(null);
  const [lastAutoSavedTime, setLastAutoSavedTime] = useState<string | null>(null);

  const localDraftKey = `rapbd_wip_${config.fiscalYear}_${currentUser?.id || 'anon'}`;

  // Hydrate when editing existing entry or check local draft for new entry
  useEffect(() => {
    setAutoFillHintA(null);

    if (existingEntry) {
      const matchedOpd = opdList.find((o) => o.id === existingEntry.opdId);
      setOpdId(existingEntry.opdId);
      setPrioritasNasionalId(existingEntry.prioritasNasionalId);
      setPrioritasProvinsiId(existingEntry.prioritasProvinsiId);
      setPrioritasKabupatenId(existingEntry.prioritasKabupatenId);
      setProgramNama(programList.find((m) => m.id === existingEntry.programId)?.nama || '');
      setIndikatorProgramNama(indikatorList.find((m) => m.id === existingEntry.indikatorProgramId)?.nama || '');
      setKegiatanNama(kegiatanList.find((m) => m.id === existingEntry.kegiatanId)?.nama || '');
      setIndikatorKegiatanNama(indikatorList.find((m) => m.id === existingEntry.indikatorKegiatanId)?.nama || '');
      setSubkegiatanNama(subkegiatanList.find((m) => m.id === existingEntry.subkegiatanId)?.nama || '');
      setIndikatorSubkegiatanNama(indikatorList.find((m) => m.id === existingEntry.indikatorSubkegiatanId)?.nama || '');
      setKuaProgram(existingEntry.kuaPpas.program);
      setKuaKegiatan(existingEntry.kuaPpas.kegiatan);
      setKuaSubkegiatan(existingEntry.kuaPpas.subkegiatan);
      setPerProgram(existingEntry.rapbdPerubahan.program);
      setPerKegiatan(existingEntry.rapbdPerubahan.kegiatan);
      setDetails(toDetailRows(existingEntry.details));
      setSavedEntryId(null);
      setCheckResult(null);
      setSumberDana(existingEntry.sumberDana || '');
      setPelaksanaOpd(existingEntry.pelaksanaOpd || matchedOpd?.nama || '');
      setCatatanOperator(existingEntry.catatanOperator || '');
      setStep(1);
      setErrors({});
      setPendingRecovery(null);
    } else {
      const defaultOpdId = currentUser?.opdId || (isOperator ? '' : opdList[0]?.id || '');
      const defaultOpdObj = opdList.find((o) => o.id === defaultOpdId);
      setOpdId(defaultOpdId);
      setPrioritasNasionalId('');
      setPrioritasProvinsiId('');
      setPrioritasKabupatenId('');
      setProgramNama('');
      setIndikatorProgramNama('');
      setKegiatanNama('');
      setIndikatorKegiatanNama('');
      setSubkegiatanNama('');
      setIndikatorSubkegiatanNama('');
      setKuaProgram(null);
      setKuaKegiatan(null);
      setKuaSubkegiatan(null);
      setPerProgram(null);
      setPerKegiatan(null);
      setDetails([]);
      setSavedEntryId(null);
      setCheckResult(null);
      setSumberDana('');
      setPelaksanaOpd(defaultOpdObj?.nama || '');
      setCatatanOperator('');
      setStep(1);
      setErrors({});

      if (config.autoSaveDraft && typeof window !== 'undefined') {
        try {
          const raw = window.localStorage.getItem(localDraftKey);
          if (raw) {
            const parsed = JSON.parse(raw) as LocalDraftSnapshot;
            const hasContent =
              Boolean(parsed.prioritasNasionalId) ||
              Boolean(parsed.prioritasKabupatenId) ||
              Boolean(parsed.programNama) ||
              Boolean(parsed.subkegiatanNama) ||
              parsed.kuaSubkegiatan !== null ||
              Boolean(parsed.catatanOperator);
            if (hasContent) {
              setPendingRecovery(parsed);
            }
          }
        } catch {
          setPendingRecovery(null);
        }
      }
    }
  }, [existingEntry, currentUser?.opdId, opdList, config.autoSaveDraft, localDraftKey]);

  // Persist local WIP draft automatically when typing for new entries
  useEffect(() => {
    if (existingEntry || !config.autoSaveDraft || typeof window === 'undefined') return;
    const hasContent =
      Boolean(prioritasNasionalId) ||
      Boolean(prioritasProvinsiId) ||
      Boolean(prioritasKabupatenId) ||
      Boolean(programNama) ||
      Boolean(kegiatanNama) ||
      Boolean(subkegiatanNama) ||
      kuaProgram !== null ||
      kuaKegiatan !== null ||
      kuaSubkegiatan !== null ||
      perProgram !== null ||
      perKegiatan !== null ||
      details.length > 0 ||
      Boolean(sumberDana.trim()) ||
      Boolean(catatanOperator.trim());

    if (!hasContent) return;

    const nowIso = new Date().toISOString();
    const snapshot: LocalDraftSnapshot = {
      savedAt: nowIso,
      step,
      opdId,
      prioritasNasionalId,
      prioritasProvinsiId,
      prioritasKabupatenId,
      programNama,
      indikatorProgramNama,
      kegiatanNama,
      indikatorKegiatanNama,
      subkegiatanNama,
      indikatorSubkegiatanNama,
      kuaProgram,
      kuaKegiatan,
      kuaSubkegiatan,
      perProgram,
      perKegiatan,
      perSubkegiatan,
      sumberDana,
      pelaksanaOpd,
      catatanOperator,
      details: details.map(({ key: _key, ...rest }) => rest),
    };

    try {
      window.localStorage.setItem(localDraftKey, JSON.stringify(snapshot));
      const d = new Date(nowIso);
      const hh = String(d.getHours()).padStart(2, '0');
      const mm = String(d.getMinutes()).padStart(2, '0');
      setLastAutoSavedTime(`${hh}:${mm}`);
    } catch {
      // Ignore storage quota errors cleanly
    }
  }, [
    existingEntry,
    config.autoSaveDraft,
    localDraftKey,
    step,
    opdId,
    prioritasNasionalId,
    prioritasProvinsiId,
    prioritasKabupatenId,
    programNama,
    indikatorProgramNama,
    kegiatanNama,
    indikatorKegiatanNama,
    subkegiatanNama,
    indikatorSubkegiatanNama,
    kuaProgram,
    kuaKegiatan,
    kuaSubkegiatan,
    perProgram,
    perKegiatan,
    perSubkegiatan,
    details,
    sumberDana,
    pelaksanaOpd,
    catatanOperator,
  ]);

  // Cascading dropdowns: only active master data of the fiscal year, strictly following
  // the parent selection (the API enforces the same rules on save).
  const fiscalYear = config.fiscalYear;
  const inYear = <T extends { tahun: string }>(x: T) => x.tahun === fiscalYear;
  const isActive = <T extends { status?: string }>(x: T) => !x.status || x.status === 'Aktif';

  const provinsiOptions = useMemo(
    () =>
      prioritasNasionalId
        ? prioritasProvinsi
            .filter((p) => inYear(p) && isActive(p) && (!p.parentId || p.parentId === prioritasNasionalId))
            .map((p) => ({ value: p.id, code: p.kode, label: p.nama, sublabel: p.deskripsi }))
        : [],
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [prioritasProvinsi, prioritasNasionalId, fiscalYear]
  );

  // Kabupaten may be picked first (it fills Provinsi & Nasional upward), so without a
  // Provinsi every valid Kabupaten whose chain is complete is offered.
  const kabupatenOptions = useMemo(() => {
    const validPp = new Set(
      prioritasProvinsi
        .filter((p) => inYear(p) && isActive(p) && (!prioritasNasionalId || !p.parentId || p.parentId === prioritasNasionalId))
        .map((p) => p.id)
    );
    return prioritasKabupaten
      .filter((p) => inYear(p) && isActive(p))
      .filter((p) => !p.parentId || (prioritasProvinsiId ? p.parentId === prioritasProvinsiId : validPp.has(p.parentId)))
      .map((p) => ({ value: p.id, code: p.kode, label: p.nama, sublabel: p.deskripsi }));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [prioritasKabupaten, prioritasProvinsi, prioritasProvinsiId, prioritasNasionalId, fiscalYear]);

  /** Bagian B is typed by name and stored under the chosen SKPD. */
  const handleSelectOpd = (val: string) => setOpdId(val);

  // Deltas
  const deltaProgram = calculateDiffAndPct(kuaProgram ?? 0, perProgram);
  const deltaKegiatan = calculateDiffAndPct(kuaKegiatan ?? 0, perKegiatan);
  const deltaSubkegiatan = calculateDiffAndPct(kuaSubkegiatan ?? 0, perSubkegiatan);
  // NOTE: catatan dibuat opsional dulu. Aktifkan kembali bila kebijakan wajib-catatan dipakai.
  // const requiresSubkegNote =
  //   config.requireChangeNoteOnDiff &&
  //   deltaSubkegiatan.pct !== null &&
  //   Math.abs(deltaSubkegiatan.pct) > 50;
  const requiresSubkegNote = false;

  const handleRestoreDraft = () => {
    if (!pendingRecovery) return;
    setOpdId(pendingRecovery.opdId);
    setPrioritasNasionalId(pendingRecovery.prioritasNasionalId);
    setPrioritasProvinsiId(pendingRecovery.prioritasProvinsiId);
    setPrioritasKabupatenId(pendingRecovery.prioritasKabupatenId);
    setProgramNama(pendingRecovery.programNama ?? '');
    setIndikatorProgramNama(pendingRecovery.indikatorProgramNama ?? '');
    setKegiatanNama(pendingRecovery.kegiatanNama ?? '');
    setIndikatorKegiatanNama(pendingRecovery.indikatorKegiatanNama ?? '');
    setSubkegiatanNama(pendingRecovery.subkegiatanNama ?? '');
    setIndikatorSubkegiatanNama(pendingRecovery.indikatorSubkegiatanNama ?? '');
    setKuaProgram(pendingRecovery.kuaProgram);
    setKuaKegiatan(pendingRecovery.kuaKegiatan);
    setKuaSubkegiatan(pendingRecovery.kuaSubkegiatan);
    setPerProgram(pendingRecovery.perProgram);
    setPerKegiatan(pendingRecovery.perKegiatan);
    setDetails((pendingRecovery.details ?? []).map((d) => ({ ...d, key: newDetailRow().key })));
    setSumberDana(pendingRecovery.sumberDana);
    setPelaksanaOpd(pendingRecovery.pelaksanaOpd);
    setCatatanOperator(pendingRecovery.catatanOperator);
    setStep(pendingRecovery.step);
    setPendingRecovery(null);
    setFeedbackMsg('Ketikan draft lokal sebelumnya berhasil dipulihkan.');
  };

  const handleDiscardLocalDraft = () => {
    setPendingRecovery(null);
    setLastAutoSavedTime(null);
    if (typeof window !== 'undefined') {
      window.localStorage.removeItem(localDraftKey);
    }
  };

  // Two-way auto-cascade handlers
  const handleSelectProvinsi = (val: string) => {
    setPrioritasProvinsiId(val);
    // A priority without a parent is independent, so the other choice is kept.
    if (prioritasKabupaten.find((p) => p.id === prioritasKabupatenId)?.parentId) setPrioritasKabupatenId('');
    if (!val) {
      setAutoFillHintA(null);
      return;
    }
    const ppObj = prioritasProvinsi.find((p) => p.id === val);
    if (ppObj?.parentId) {
      setPrioritasNasionalId(ppObj.parentId);
      setAutoFillHintA('Prioritas Nasional terisi otomatis sesuai Prioritas Provinsi terpilih.');
    }
  };

  const handleSelectKabupaten = (val: string) => {
    setPrioritasKabupatenId(val);
    if (!val) {
      setAutoFillHintA(null);
      return;
    }
    const pkObj = prioritasKabupaten.find((p) => p.id === val);
    if (pkObj?.parentId) {
      const ppObj = prioritasProvinsi.find((p) => p.id === pkObj.parentId);
      if (ppObj) {
        setPrioritasProvinsiId(ppObj.id);
        if (ppObj.parentId) {
          setPrioritasNasionalId(ppObj.parentId);
        }
        setAutoFillHintA(
          'Prioritas Nasional & Provinsi di atasnya terisi otomatis dari Prioritas Kabupaten terpilih.'
        );
      }
    }
  };

  const validateStep1 = () => {
    const next: Record<string, string> = {};
    if (config.opdEnabled && !opdId) next.opdId = 'SKPD pengusul wajib dipilih.';
    if (!prioritasNasionalId) next.prioritasNasionalId = 'Prioritas Nasional wajib dipilih.';
    if (!prioritasProvinsiId) next.prioritasProvinsiId = 'Prioritas Provinsi wajib dipilih.';
    if (!prioritasKabupatenId) next.prioritasKabupatenId = 'Prioritas Kabupaten wajib dipilih.';
    setErrors(next);
    return Object.keys(next).length === 0;
  };

  const validateStep2 = () => {
    const next: Record<string, string> = {};
    if (!programNama.trim()) next.programId = 'Program wajib diisi.';
    if (!indikatorProgramNama.trim()) next.indikatorProgramId = 'Indikator Program wajib diisi.';
    if (!kegiatanNama.trim()) next.kegiatanId = 'Kegiatan wajib diisi.';
    if (!indikatorKegiatanNama.trim()) next.indikatorKegiatanId = 'Indikator Kegiatan wajib diisi.';
    if (!subkegiatanNama.trim()) next.subkegiatanId = 'Subkegiatan wajib diisi.';
    if (!indikatorSubkegiatanNama.trim()) next.indikatorSubkegiatanId = 'Indikator Subkegiatan wajib diisi.';
    setErrors(next);
    return Object.keys(next).length === 0;
  };

  const validateStep3 = (isDraft: boolean) => {
    const next: Record<string, string> = {};
    if (kuaProgram === null || kuaProgram < 0) next.kuaProgram = 'Pagu KUA PPAS Program wajib diisi (>= 0).';
    if (kuaKegiatan === null || kuaKegiatan < 0) next.kuaKegiatan = 'Pagu KUA PPAS Kegiatan wajib diisi (>= 0).';
    if (kuaSubkegiatan === null || kuaSubkegiatan < 0) next.kuaSubkegiatan = 'Pagu KUA PPAS Subkegiatan wajib diisi (>= 0).';
    details.forEach((row, idx) => {
      Object.entries(validateDetailRow(row)).forEach(([field, message]) => {
        if (message) next[`details.${idx}.${field}`] = message;
      });
    });

    if (!isDraft) {
      if (perProgram === null || perProgram < 0) {
        next.perProgram = 'Pagu RAPBD/RKA Perubahan Program wajib diisi (meskipun nilainya tetap sama).';
      }
      if (perKegiatan === null || perKegiatan < 0) {
        next.perKegiatan = 'Pagu RAPBD/RKA Perubahan Kegiatan wajib diisi (meskipun nilainya tetap sama).';
      }
      if (details.length === 0) {
        next.details = 'Rincian anggaran minimal satu baris sebelum pengajuan.';
      }
      if (requiresSubkegNote && !catatanOperator.trim()) {
        next.catatanOperator =
          'Perubahan pagu Subkegiatan melebihi 50%. Mohon isi alasan teknis perubahan untuk verifikator.';
      }
    }
    setErrors(next);
    return Object.keys(next).length === 0;
  };

  const handleNext = () => {
    if (step === 1 && validateStep1()) {
      setStep(2);
    } else if (step === 2 && validateStep2()) {
      setStep(3);
    }
  };

  const handleBack = () => {
    setErrors({});
    if (step === 3) setStep(2);
    else if (step === 2) setStep(1);
  };

  const copyAllKuaToPerubahan = () => {
    if (kuaProgram !== null) setPerProgram(kuaProgram);
    if (kuaKegiatan !== null) setPerKegiatan(kuaKegiatan);
    setErrors((prev) => {
      const next = { ...prev };
      delete next.perProgram;
      delete next.perKegiatan;
      delete next.perSubkegiatan;
      return next;
    });
  };

  /** Shows API validation errors next to their fields and jumps to the step that holds them. */
  const applyFieldErrors = (apiErrors: Record<string, string>) => {
    const mapped: Record<string, string> = {};
    Object.entries(apiErrors).forEach(([field, msg]) => {
      mapped[detailErrorKey(field) || BUDGET_FIELD_TO_FORM[field] || field] = msg;
    });
    if (Object.keys(mapped).length === 0) return;
    setErrors(mapped);
    const stepA = ['opdId', 'prioritasNasionalId', 'prioritasProvinsiId', 'prioritasKabupatenId'];
    const stepB = ['programId', 'indikatorProgramId', 'kegiatanId', 'indikatorKegiatanId', 'subkegiatanId', 'indikatorSubkegiatanId'];
    if (Object.keys(mapped).some((k) => stepA.includes(k))) setStep(1);
    else if (Object.keys(mapped).some((k) => stepB.includes(k))) setStep(2);
    else setStep(3);
  };

  /** Saves the form as a draft (create once, then update the same record). */
  const persistDraft = async (): Promise<BudgetEntry> => {
    const matchedOpd = opdList.find((o) => o.id === opdId);
    const saved = await saveBudgetDraft(
      {
        tahun: config.fiscalYear,
        opdId,
        prioritasNasionalId,
        prioritasProvinsiId,
        prioritasKabupatenId,
        programId: '',
        indikatorProgramId: '',
        kegiatanId: '',
        indikatorKegiatanId: '',
        subkegiatanId: '',
        indikatorSubkegiatanId: '',
        namaBagianB: {
          program_nama: programNama,
          indikator_program_nama: indikatorProgramNama,
          kegiatan_nama: kegiatanNama,
          indikator_kegiatan_nama: indikatorKegiatanNama,
          subkegiatan_nama: subkegiatanNama,
          indikator_subkegiatan_nama: indikatorSubkegiatanNama,
        },
        kuaPpas: {
          program: kuaProgram ?? 0,
          kegiatan: kuaKegiatan ?? 0,
          subkegiatan: kuaSubkegiatan ?? 0,
        },
        rapbdPerubahan: {
          program: perProgram,
          kegiatan: perKegiatan,
          subkegiatan: perSubkegiatan,
        },
        sumberDana: sumberDana.trim() || undefined,
        pelaksanaOpd: pelaksanaOpd.trim() || matchedOpd?.nama || undefined,
        catatanOperator,
        status: 'Draft',
        details: details.map(({ key: _key, ...row }) => ({ ...row, jumlah: null })),
      },
      editingEntryId ?? savedEntryId
    );
    if (!editingEntryId) {
      setSavedEntryId(saved.id);
      if (typeof window !== 'undefined') window.localStorage.removeItem(localDraftKey);
    }
    setPendingRecovery(null);
    return saved;
  };

  const showCheckResult = (check: SubmissionCheck) => {
    setCheckResult(check);
    const firstMessages: Record<string, string> = {};
    Object.entries(check.issues).forEach(([field, messages]) => {
      firstMessages[field] = messages[0] ?? '';
    });
    applyFieldErrors(firstMessages);
  };

  const commitSave = async (targetStatus: 'Draft' | 'Diajukan') => {
    if (saving) return;
    setSaving(true);
    setSaveError(null);
    setFeedbackMsg(null);
    setCheckResult(null);
    try {
      const saved = await persistDraft();

      if (targetStatus === 'Diajukan') {
        const check = await checkSubmission(saved.id);
        if (!check.canSubmit) {
          showCheckResult(check);
          setSaveError(
            `Data #${saved.nomorUrut} tersimpan sebagai Draft, tetapi belum dapat diajukan. Periksa daftar kelengkapan di bawah.`
          );
          return;
        }
        await submitBudgetEntry(saved.id);
      }

      setEditingEntryId(null);
      setFeedbackMsg(
        targetStatus === 'Draft'
          ? `Data #${saved.nomorUrut} berhasil disimpan sebagai Draft.`
          : VERIFICATION_MENU_ENABLED
          ? `Data #${saved.nomorUrut} berhasil diajukan untuk verifikasi.`
          : `Data #${saved.nomorUrut} berhasil disimpan.`
      );
      setTimeout(() => {
        setActiveRoute(targetStatus === 'Draft' ? 'data-draft' : 'data-list');
      }, 900);
    } catch (err) {
      applyFieldErrors(fieldErrors(err));
      setSaveError(errorMessage(err, 'Data gagal disimpan ke server.'));
    } finally {
      setSaving(false);
    }
  };

  /** "Periksa Kelengkapan": saves the draft, then asks the server whether it may be submitted. */
  const handleCheckCompleteness = async () => {
    if (checking || saving) return;
    if (!validateStep1() || !validateStep2() || !validateStep3(true)) return;
    setChecking(true);
    setSaveError(null);
    setFeedbackMsg(null);
    try {
      const saved = await persistDraft();
      const check = await checkSubmission(saved.id);
      showCheckResult(check);
      if (check.canSubmit) {
        setErrors({});
        setFeedbackMsg(`Data #${saved.nomorUrut} tersimpan dan lengkap, siap diajukan.`);
      }
    } catch (err) {
      applyFieldErrors(fieldErrors(err));
      setSaveError(errorMessage(err, 'Pemeriksaan kelengkapan gagal.'));
    } finally {
      setChecking(false);
    }
  };

  const handleSaveDraft = () => {
    // Allow saving draft once Bagian A & B or minimal fields are valid
    if (!validateStep1() || !validateStep2() || !validateStep3(true)) {
      if (step === 3 && (!prioritasNasionalId || !programNama.trim())) {
        setFeedbackMsg('Lengkapi Bagian A dan Bagian B terlebih dahulu sebelum menyimpan draft.');
      }
      return;
    }
    void commitSave('Draft');
  };

  const handleRequestSubmit = () => {
    if (!validateStep1()) {
      setStep(1);
      return;
    }
    if (!validateStep2()) {
      setStep(2);
      return;
    }
    if (!validateStep3(false)) {
      return;
    }
    setConfirmSubmitOpen(true);
  };

  const steps = [
    { num: 1, title: 'Bagian A · Data Prioritas', subtitle: 'Nasional, Provinsi & Kabupaten' },
    { num: 2, title: 'Bagian B · Program & Kegiatan', subtitle: 'Program, Kegiatan, Subkegiatan & Indikator' },
    { num: 3, title: 'Bagian C · Data Anggaran', subtitle: 'Pagu KUA PPAS & RAPBD/RKA Perubahan' },
  ];

  return (
    <div className="mx-auto max-w-6xl space-y-5">
      {/* Page Title */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-xl font-bold text-slate-900">
            {existingEntry
              ? `Edit Data Anggaran #${existingEntry.nomorUrut}`
              : 'Input Data Anggaran RAPBD/RKA Perubahan'}
          </h1>
          <p className="mt-1 text-xs text-slate-500">
            Pengisian dilakukan bertahap dalam 3 bagian agar operator terhindar dari kesalahan penginputan.
          </p>
        </div>
        {existingEntry && (
          <button
            type="button"
            onClick={() => {
              setEditingEntryId(null);
              setActiveRoute('data-list');
            }}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            Batalkan Edit
          </button>
        )}
      </div>

      {feedbackMsg && (
        <div className="flex items-center gap-2.5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-900">
          <CheckCircle2 className="h-4 w-4 text-emerald-600 shrink-0" />
          <span>{feedbackMsg}</span>
        </div>
      )}

      {loadingEntry && (
        <div className="rounded-lg border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600">
          Memuat data yang akan diedit...
        </div>
      )}

      {entryLoadError && (
        <div className="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-900">
          <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
          <span>{entryLoadError}</span>
        </div>
      )}

      {saveError && (
        <div className="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-900">
          <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
          <span>{saveError}</span>
        </div>
      )}

      {existingEntry && existingEntry.status !== 'Draft' && existingEntry.status !== 'Dikembalikan' && (
        <div className="flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
          <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
          <span>
            Data berstatus {statusLabel(existingEntry.status)} tidak dapat diubah. Hanya Draft atau data Dikembalikan yang dapat
            diperbaiki.
          </span>
        </div>
      )}

      {existingEntry?.catatanVerifikator && existingEntry.status === 'Dikembalikan' && (
        <div className="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-900">
          <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
          <div>
            <p className="font-bold">Catatan Perbaikan dari Verifikator:</p>
            <p className="mt-0.5">{existingEntry.catatanVerifikator}</p>
          </div>
        </div>
      )}

      {/* Local Draft Auto-Recovery Prompt */}
      {pendingRecovery && !existingEntry && (
        <div className="flex flex-col gap-3 rounded-lg border border-blue-200 bg-blue-50/70 px-4 py-3 text-xs text-blue-950 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-start gap-2.5">
            <RotateCcw className="mt-0.5 h-4 w-4 shrink-0 text-blue-700" />
            <div>
              <p className="font-bold">Ditemukan ketikan draft lokal yang belum selesai</p>
              <p className="mt-0.5 text-blue-800">
                Tersimpan otomatis pada{' '}
                <span className="font-tabular font-semibold">
                  {new Date(pendingRecovery.savedAt).toLocaleTimeString('id-ID', {
                    hour: '2-digit',
                    minute: '2-digit',
                  })}
                </span>
                . Lanjutkan pengisian atau mulai dari awal.
              </p>
            </div>
          </div>
          <div className="flex items-center gap-2 shrink-0">
            <button
              type="button"
              onClick={handleDiscardLocalDraft}
              className="rounded-md border border-blue-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 whitespace-nowrap"
            >
              Mulai Baru
            </button>
            <button
              type="button"
              onClick={handleRestoreDraft}
              className="rounded-md bg-[#1D4ED8] px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-800 whitespace-nowrap"
            >
              Lanjutkan Ketikan
            </button>
          </div>
        </div>
      )}

      {/* Stepper Header */}
      <div className="grid grid-cols-1 gap-2 rounded-lg border border-slate-200 bg-white p-3 md:grid-cols-3">
        {steps.map((s) => {
          const active = step === s.num;
          const completed = step > s.num;
          return (
            <button
              key={s.num}
              type="button"
              onClick={() => {
                if (s.num < step) {
                  setStep(s.num as 1 | 2 | 3);
                } else if (s.num === 2 && step === 1 && validateStep1()) {
                  setStep(2);
                } else if (s.num === 3 && step === 2 && validateStep2()) {
                  setStep(3);
                }
              }}
              className={`flex items-center gap-3 rounded-md px-3.5 py-2.5 text-left transition-colors ${
                active
                  ? 'bg-[#0F213E] text-white'
                  : completed
                  ? 'bg-emerald-50 text-emerald-900 hover:bg-emerald-100/70'
                  : 'bg-slate-50 text-slate-600 hover:bg-slate-100'
              }`}
            >
              <span
                className={`flex h-7 w-7 shrink-0 items-center justify-center rounded text-xs font-bold tabular-nums ${
                  active
                    ? 'bg-[#1D4ED8] text-white'
                    : completed
                    ? 'bg-emerald-600 text-white'
                    : 'bg-slate-200 text-slate-700'
                }`}
              >
                {completed ? '✓' : s.num}
              </span>
              <div className="min-w-0">
                <p className="truncate text-xs font-bold">{s.title}</p>
                <p
                  className={`truncate text-[11px] ${
                    active ? 'text-slate-300' : completed ? 'text-emerald-700' : 'text-slate-400'
                  }`}
                >
                  {s.subtitle}
                </p>
              </div>
            </button>
          );
        })}
      </div>

      {/* Step Body */}
      <div className="rounded-lg border border-slate-200 bg-white p-5 sm:p-6">
        {step === 1 && (
          <div className="space-y-5">
            <div className="flex flex-col gap-2 border-b border-slate-100 pb-3 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <h2 className="text-base font-bold text-slate-900">BAGIAN A – DATA PRIORITAS</h2>
                <p className="mt-0.5 text-xs text-slate-500">
                  Pilih dari atas atau langsung pilih Prioritas Kabupaten agar Prioritas Provinsi & Nasional terisi otomatis.
                </p>
              </div>
              {lastAutoSavedTime && !existingEntry && (
                <span className="font-tabular text-[11px] text-slate-400 whitespace-nowrap">
                  Draft lokal tersimpan · {lastAutoSavedTime}
                </span>
              )}
            </div>

            {autoFillHintA && (
              <div className="flex items-center gap-2 rounded-md border border-blue-200 bg-blue-50/70 px-3 py-2 text-xs text-blue-900">
                <Sparkles className="h-3.5 w-3.5 shrink-0 text-blue-700" />
                <span>{autoFillHintA}</span>
              </div>
            )}

            {/* Identitas pengusulan */}
            <div className="grid grid-cols-1 gap-2 rounded-md border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 text-xs text-slate-700 sm:grid-cols-3">
              <p>
                <span className="text-slate-500">Tahun Anggaran:</span>{' '}
                <span className="font-tabular font-semibold text-slate-900">{config.fiscalYear}</span>
              </p>
              <p>
                <span className="text-slate-500">Pengguna Penginput:</span>{' '}
                <span className="font-semibold text-slate-900">{existingEntry?.createdBy || currentUser?.name}</span>
              </p>
              <p>
                <span className="text-slate-500">Status:</span>{' '}
                <span className="font-semibold text-slate-900">{existingEntry?.status || (savedEntryId ? 'Draft (tersimpan)' : 'Baru')}</span>
              </p>
            </div>

            {config.opdEnabled && (
              <SearchableSelect
                id="input-opd"
                label="Perangkat Daerah (SKPD) Pengusul"
                required
                options={selectableOpd.map((o) => ({
                  value: o.id,
                  label: o.nama,
                }))}
                value={opdId}
                onChange={(val) => {
                  handleSelectOpd(val);
                  const obj = opdList.find((o) => o.id === val);
                  if (obj && !pelaksanaOpd.trim()) {
                    setPelaksanaOpd(obj.nama);
                  }
                }}
                error={errors.opdId}
                hint="SKPD sesuai penugasan operator atau unit pengusul anggaran."
              />
            )}

            <SearchableSelect
              id="input-pn"
              label="Prioritas Nasional"
              required
              options={prioritasNasional.map((p) => ({
                value: p.id,
                code: p.kode,
                label: p.nama,
                sublabel: p.deskripsi,
              }))}
              value={prioritasNasionalId}
              onChange={(val) => {
                setPrioritasNasionalId(val);
                setPrioritasProvinsiId('');
                setPrioritasKabupatenId('');
                setAutoFillHintA(null);
              }}
              error={errors.prioritasNasionalId}
              hint={`Prioritas Nasional (PN) acuan RKP Tahun ${config.fiscalYear}.`}
            />

            <SearchableSelect
              id="input-pp"
              label="Prioritas Provinsi"
              required
              options={provinsiOptions}
              value={prioritasProvinsiId}
              onChange={handleSelectProvinsi}
              error={errors.prioritasProvinsiId}
              hint="Memilih Prioritas Provinsi akan otomatis mengisi Prioritas Nasional induknya."
            />

            <SearchableSelect
              id="input-pk"
              label="Prioritas Kabupaten"
              required
              options={kabupatenOptions}
              value={prioritasKabupatenId}
              onChange={handleSelectKabupaten}
              error={errors.prioritasKabupatenId}
              hint="Tip: Langsung pilih Prioritas Kabupaten bila ingin Prioritas Provinsi & Nasional terisi otomatis."
            />
          </div>
        )}

        {step === 2 && (
          <div className="space-y-5">
            <div className="flex flex-col gap-2 border-b border-slate-100 pb-3 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <h2 className="text-base font-bold text-slate-900">
                  BAGIAN B – DATA PROGRAM DAN KEGIATAN
                </h2>
                <p className="mt-0.5 text-xs text-slate-500">
                  Ketik sendiri sesuai dokumen SKPD Anda. Gunakan penulisan yang sama untuk Program/Kegiatan yang sama agar rekap tidak terpecah.
                </p>
              </div>
              {lastAutoSavedTime && !existingEntry && (
                <span className="font-tabular text-[11px] text-slate-400 whitespace-nowrap">
                  Draft lokal tersimpan · {lastAutoSavedTime}
                </span>
              )}
            </div>

            <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
              <div>
                <label htmlFor="input-program" className="mb-1.5 block text-xs font-semibold text-slate-700">
                  Uraian Program *
                </label>
                <textarea
                  id="input-program"
                  rows={2}
                  maxLength={255}
                  value={programNama}
                  onChange={(e) => setProgramNama(e.target.value)}
                  placeholder="Ketik uraian program..."
                  aria-invalid={Boolean(errors.programId)}
                  className={`w-full rounded-md border bg-white px-3 py-2 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600 ${errors.programId ? 'border-red-400' : 'border-slate-300'}`}
                />
                {errors.programId && <p className="mt-1 text-[11px] text-red-600">{errors.programId}</p>}
              </div>
              <div>
                <label htmlFor="input-indikatorProgram" className="mb-1.5 block text-xs font-semibold text-slate-700">
                  Indikator Program *
                </label>
                <textarea
                  id="input-indikatorProgram"
                  rows={2}
                  maxLength={255}
                  value={indikatorProgramNama}
                  onChange={(e) => setIndikatorProgramNama(e.target.value)}
                  placeholder="Ketik Indikator Program..."
                  aria-invalid={Boolean(errors.indikatorProgramId)}
                  className={`w-full rounded-md border bg-white px-3 py-2 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600 ${errors.indikatorProgramId ? 'border-red-400' : 'border-slate-300'}`}
                />
                {errors.indikatorProgramId && <p className="mt-1 text-[11px] text-red-600">{errors.indikatorProgramId}</p>}
              </div>
              <div>
                <label htmlFor="input-kegiatan" className="mb-1.5 block text-xs font-semibold text-slate-700">
                  Uraian Kegiatan *
                </label>
                <textarea
                  id="input-kegiatan"
                  rows={2}
                  maxLength={255}
                  value={kegiatanNama}
                  onChange={(e) => setKegiatanNama(e.target.value)}
                  placeholder="Ketik uraian kegiatan..."
                  aria-invalid={Boolean(errors.kegiatanId)}
                  className={`w-full rounded-md border bg-white px-3 py-2 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600 ${errors.kegiatanId ? 'border-red-400' : 'border-slate-300'}`}
                />
                {errors.kegiatanId && <p className="mt-1 text-[11px] text-red-600">{errors.kegiatanId}</p>}
              </div>
              <div>
                <label htmlFor="input-indikatorKegiatan" className="mb-1.5 block text-xs font-semibold text-slate-700">
                  Indikator Kegiatan *
                </label>
                <textarea
                  id="input-indikatorKegiatan"
                  rows={2}
                  maxLength={255}
                  value={indikatorKegiatanNama}
                  onChange={(e) => setIndikatorKegiatanNama(e.target.value)}
                  placeholder="Ketik Indikator Kegiatan..."
                  aria-invalid={Boolean(errors.indikatorKegiatanId)}
                  className={`w-full rounded-md border bg-white px-3 py-2 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600 ${errors.indikatorKegiatanId ? 'border-red-400' : 'border-slate-300'}`}
                />
                {errors.indikatorKegiatanId && <p className="mt-1 text-[11px] text-red-600">{errors.indikatorKegiatanId}</p>}
              </div>
              <div>
                <label htmlFor="input-subkegiatan" className="mb-1.5 block text-xs font-semibold text-slate-700">
                  Uraian Sub Kegiatan *
                </label>
                <textarea
                  id="input-subkegiatan"
                  rows={2}
                  maxLength={255}
                  value={subkegiatanNama}
                  onChange={(e) => setSubkegiatanNama(e.target.value)}
                  placeholder="Ketik uraian sub kegiatan..."
                  aria-invalid={Boolean(errors.subkegiatanId)}
                  className={`w-full rounded-md border bg-white px-3 py-2 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600 ${errors.subkegiatanId ? 'border-red-400' : 'border-slate-300'}`}
                />
                {errors.subkegiatanId && <p className="mt-1 text-[11px] text-red-600">{errors.subkegiatanId}</p>}
              </div>
              <div>
                <label htmlFor="input-indikatorSubkegiatan" className="mb-1.5 block text-xs font-semibold text-slate-700">
                  Indikator Subkegiatan *
                </label>
                <textarea
                  id="input-indikatorSubkegiatan"
                  rows={2}
                  maxLength={255}
                  value={indikatorSubkegiatanNama}
                  onChange={(e) => setIndikatorSubkegiatanNama(e.target.value)}
                  placeholder="Ketik Indikator Subkegiatan..."
                  aria-invalid={Boolean(errors.indikatorSubkegiatanId)}
                  className={`w-full rounded-md border bg-white px-3 py-2 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600 ${errors.indikatorSubkegiatanId ? 'border-red-400' : 'border-slate-300'}`}
                />
                {errors.indikatorSubkegiatanId && <p className="mt-1 text-[11px] text-red-600">{errors.indikatorSubkegiatanId}</p>}
              </div>
            </div>
          </div>
        )}

        {step === 3 && (
          <div className="space-y-5">
            <div className="flex flex-col gap-3 border-b border-slate-100 pb-3 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <h2 className="text-base font-bold text-slate-900">BAGIAN C – DATA ANGGARAN</h2>
              </div>
              <button
                type="button"
                onClick={copyAllKuaToPerubahan}
                className="inline-flex items-center gap-1.5 rounded-md border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-800 hover:bg-blue-100 whitespace-nowrap shrink-0"
              >
                <CopyCheck className="h-3.5 w-3.5" />
                <span>Salin Nilai KUA PPAS (Pagu Tetap)</span>
              </button>
            </div>

            {/* Budget Table */}
            <div className="gov-scrollbar overflow-x-auto rounded-lg border border-slate-200">
              <table className="w-full min-w-[780px] border-collapse text-left text-xs">
                <thead>
                  <tr className="border-b border-slate-200 bg-[#0F213E] text-white">
                    <th className="px-4 py-3 font-semibold w-52">Jenis Pagu</th>
                    <th className="px-4 py-3 font-semibold">Program</th>
                    <th className="px-4 py-3 font-semibold">Kegiatan</th>
                    <th className="px-4 py-3 font-semibold">Subkegiatan</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-200">
                  <tr>
                    <td className="bg-slate-50 px-4 py-4 align-top">
                      <p className="font-bold text-slate-900">KUA PPAS</p>
                    </td>
                    <td className="px-4 py-3 align-top">
                      <CurrencyInput
                        id="kua-program"
                        value={kuaProgram}
                        onChange={setKuaProgram}
                        error={errors.kuaProgram}
                      />
                    </td>
                    <td className="px-4 py-3 align-top">
                      <CurrencyInput
                        id="kua-kegiatan"
                        value={kuaKegiatan}
                        onChange={setKuaKegiatan}
                        error={errors.kuaKegiatan}
                      />
                    </td>
                    <td className="px-4 py-3 align-top">
                      <CurrencyInput
                        id="kua-subkegiatan"
                        value={kuaSubkegiatan}
                        onChange={setKuaSubkegiatan}
                        error={errors.kuaSubkegiatan}
                      />
                    </td>
                  </tr>

                  <tr>
                    <td className="bg-blue-50/40 px-4 py-4 align-top">
                      <p className="font-bold text-blue-900">RAPBD/RKA Perubahan *</p>
                    </td>
                    <td className="px-4 py-3 align-top">
                      <CurrencyInput
                        id="per-program"
                        value={perProgram}
                        onChange={setPerProgram}
                        error={errors.perProgram}
                        helperActionLabel={
                          kuaProgram !== null ? 'Sama dgn KUA PPAS' : undefined
                        }
                        onHelperAction={() =>
                          kuaProgram !== null && setPerProgram(kuaProgram)
                        }
                      />
                    </td>
                    <td className="px-4 py-3 align-top">
                      <CurrencyInput
                        id="per-kegiatan"
                        value={perKegiatan}
                        onChange={setPerKegiatan}
                        error={errors.perKegiatan}
                        helperActionLabel={
                          kuaKegiatan !== null ? 'Sama dgn KUA PPAS' : undefined
                        }
                        onHelperAction={() =>
                          kuaKegiatan !== null && setPerKegiatan(kuaKegiatan)
                        }
                      />
                    </td>
                    <td className="px-4 py-3 align-top">
                      <div
                        id="per-subkegiatan"
                        className={`rounded-md border px-3 py-2 text-right font-tabular text-sm font-semibold ${
                          errors.details || errors.perSubkegiatan
                            ? 'border-red-300 bg-red-50 text-red-800'
                            : 'border-blue-200 bg-blue-50 text-blue-900'
                        }`}
                      >
                        {perSubkegiatan === null ? '-' : formatRupiah(perSubkegiatan)}
                      </div>
                    </td>
                  </tr>

                  <tr className="bg-slate-50/70">
                    <td className="px-4 py-3 font-semibold text-slate-700">Selisih (Rp)</td>
                    <td className="px-4 py-3 text-right font-tabular font-semibold">
                      <span
                        className={
                          deltaProgram.diff === null
                            ? 'text-slate-400'
                            : deltaProgram.diff > 0
                            ? 'text-emerald-700'
                            : deltaProgram.diff < 0
                            ? 'text-red-700'
                            : 'text-slate-700'
                        }
                      >
                        {deltaProgram.diff === null
                          ? '-'
                          : `${deltaProgram.diff > 0 ? '+' : ''}${formatRupiah(deltaProgram.diff)}`}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right font-tabular font-semibold">
                      <span
                        className={
                          deltaKegiatan.diff === null
                            ? 'text-slate-400'
                            : deltaKegiatan.diff > 0
                            ? 'text-emerald-700'
                            : deltaKegiatan.diff < 0
                            ? 'text-red-700'
                            : 'text-slate-700'
                        }
                      >
                        {deltaKegiatan.diff === null
                          ? '-'
                          : `${deltaKegiatan.diff > 0 ? '+' : ''}${formatRupiah(deltaKegiatan.diff)}`}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right font-tabular font-semibold">
                      <span
                        className={
                          deltaSubkegiatan.diff === null
                            ? 'text-slate-400'
                            : deltaSubkegiatan.diff > 0
                            ? 'text-emerald-700'
                            : deltaSubkegiatan.diff < 0
                            ? 'text-red-700'
                            : 'text-slate-700'
                        }
                      >
                        {deltaSubkegiatan.diff === null
                          ? '-'
                          : `${deltaSubkegiatan.diff > 0 ? '+' : ''}${formatRupiah(deltaSubkegiatan.diff)}`}
                      </span>
                    </td>
                  </tr>

                  <tr className="bg-slate-50/70">
                    <td className="px-4 py-3 font-semibold text-slate-700">Persentase Perubahan</td>
                    <td className="px-4 py-3 text-right font-tabular font-semibold text-slate-800">
                      {formatPercentage(deltaProgram.pct)}
                    </td>
                    <td className="px-4 py-3 text-right font-tabular font-semibold text-slate-800">
                      {formatPercentage(deltaKegiatan.pct)}
                    </td>
                    <td className="px-4 py-3 text-right font-tabular font-semibold text-slate-800">
                      {formatPercentage(deltaSubkegiatan.pct)}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            {/* Rincian anggaran (jumlah = volume × harga satuan; dihitung ulang server) */}
            <BudgetDetailEditor
              rows={details}
              onChange={(rows) => {
                setDetails(rows);
                if (errors.details) {
                  setErrors((prev) => {
                    const next = { ...prev };
                    delete next.details;
                    return next;
                  });
                }
              }}
              errors={errors}
              defaultSatuan=""
              disabled={saving || checking}
            />

            {/* Metadata Sumber Dana & Pelaksana SKPD (Sumber Dana disembunyikan sementara, kode dipertahankan) */}
            <div className="grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-slate-50/70 p-4">
              {false && (
                <div>
                  <label htmlFor="sumber-dana-input" className="mb-1.5 block text-xs font-semibold text-slate-700">
                    Sumber Dana
                  </label>
                  <input
                    id="sumber-dana-input"
                    type="text"
                    list="sumber-dana-presets"
                    value={sumberDana}
                    onChange={(e) => setSumberDana(e.target.value)}
                    placeholder="Pilih atau ketik (mis. DAK Fisik, DAU, PAD)..."
                    className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100"
                  />
                  <datalist id="sumber-dana-presets">
                    {SUMBER_DANA_PRESETS.map((preset) => (
                      <option key={preset} value={preset} />
                    ))}
                  </datalist>
                </div>
              )}
              <div>
                <label htmlFor="pelaksana-opd-input" className="mb-1.5 block text-xs font-semibold text-slate-700">
                  Pelaksana SKPD / Bidang Teknis
                </label>
                <input
                  id="pelaksana-opd-input"
                  type="text"
                  value={pelaksanaOpd}
                  onChange={(e) => setPelaksanaOpd(e.target.value)}
                  placeholder="Contoh: Bidang Pembinaan SD, Dinas Pendidikan"
                  className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100"
                />
              </div>
            </div>

            {/* Operator Notes */}
            <div>
              <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                <label htmlFor="catatan-op" className="block text-xs font-semibold text-slate-700">
                  {requiresSubkegNote ? 'Catatan' : 'Catatan (opsional)'}
                  {requiresSubkegNote && <span className="ml-1 text-red-600">*</span>}
                </label>
              </div>
              <textarea
                id="catatan-op"
                rows={3}
                value={catatanOperator}
                onChange={(e) => {
                  setCatatanOperator(e.target.value);
                  if (errors.catatanOperator) {
                    setErrors((prev) => {
                      const next = { ...prev };
                      delete next.catatanOperator;
                      return next;
                    });
                  }
                }}
                placeholder="Alasan penyesuaian pagu"
                className={`w-full rounded-md border px-3 py-2 text-xs text-slate-900 focus:outline-none focus:ring-2 ${
                  errors.catatanOperator
                    ? 'border-red-400 focus:border-red-500 focus:ring-red-200'
                    : 'border-slate-300 focus:border-blue-600 focus:ring-blue-100'
                }`}
              />
              {errors.catatanOperator && (
                <p className="mt-1 text-xs font-medium text-red-600">{errors.catatanOperator}</p>
              )}
            </div>
          </div>
        )}

        {checkResult && (
          <div
            className={`mt-6 rounded-lg border px-4 py-3 text-xs ${
              checkResult.canSubmit ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-950'
            }`}
          >
            <p className="flex items-center gap-2 font-bold">
              <ClipboardCheck className="h-4 w-4 shrink-0" />
              {checkResult.canSubmit ? 'Hasil Pemeriksaan: Lengkap, siap diajukan' : 'Hasil Pemeriksaan: Belum dapat diajukan'}
            </p>
            <p className="mt-1">
              Periode pengajuan:{' '}
              {checkResult.period
                ? `${checkResult.period.tahap} (${checkResult.period.mulai} s.d. ${checkResult.period.selesai})`
                : 'tidak ada periode yang sedang dibuka'}
            </p>
            {!checkResult.canSubmit && (
              <ul className="mt-2 list-disc space-y-0.5 pl-5">
                {Object.entries(checkResult.issues).map(([field, messages]) => (
                  <li key={field}>
                    <span className="font-semibold">{ISSUE_LABELS[field] || field}:</span> {messages.join(' ')}
                  </li>
                ))}
              </ul>
            )}
          </div>
        )}

        {/* Navigation & Action Footer */}
        <div className="mt-7 flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between">
          <div>
            {step > 1 && (
              <button
                type="button"
                onClick={handleBack}
                className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
              >
                <ArrowLeft className="h-3.5 w-3.5" />
                <span>Kembali</span>
              </button>
            )}
          </div>

          <div className="flex flex-wrap items-center gap-2.5">
            {step === 3 && (
              <button
                type="button"
                onClick={() => void handleCheckCompleteness()}
                disabled={saving || checking}
                className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
              >
                <ClipboardCheck className="h-3.5 w-3.5" />
                <span>{checking ? 'Memeriksa...' : 'Periksa Kelengkapan'}</span>
              </button>
            )}

            {step === 3 && (
              <button
                type="button"
                onClick={handleSaveDraft}
                disabled={saving}
                className="inline-flex items-center gap-1.5 rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-xs font-semibold text-amber-900 hover:bg-amber-100 disabled:cursor-not-allowed disabled:opacity-60"
              >
                <Save className="h-3.5 w-3.5" />
                <span>{saving ? 'Menyimpan...' : 'Simpan sebagai Draft'}</span>
              </button>
            )}

            {step < 3 ? (
              <button
                type="button"
                onClick={handleNext}
                className="inline-flex items-center gap-1.5 rounded-md bg-[#1D4ED8] px-5 py-2 text-xs font-semibold text-white hover:bg-blue-800"
              >
                <span>Lanjut ke Bagian {step === 1 ? 'B' : 'C'}</span>
                <ArrowRight className="h-3.5 w-3.5" />
              </button>
            ) : (
              <button
                type="button"
                onClick={handleRequestSubmit}
                disabled={saving}
                className="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-5 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-60"
              >
                <Send className="h-3.5 w-3.5" />
                <span>{saving ? 'Mengirim...' : VERIFICATION_MENU_ENABLED ? 'Ajukan Verifikasi' : 'Simpan Final'}</span>
              </button>
            )}
          </div>
        </div>
      </div>

      <ConfirmDialog
        open={confirmSubmitOpen}
        onClose={() => setConfirmSubmitOpen(false)}
        onConfirm={() => void commitSave('Diajukan')}
        title={VERIFICATION_MENU_ENABLED ? 'Konfirmasi Pengajuan Verifikasi' : 'Konfirmasi Simpan Final'}
        description={`Pastikan seluruh prioritas, indikator, serta nominal pagu KUA PPAS dan RAPBD/RKA Perubahan telah sesuai. ${VERIFICATION_MENU_ENABLED ? 'Data yang diajukan akan masuk ke antrean pemeriksaan verifikator.' : 'Data yang disimpan final langsung masuk rekapitulasi dan tidak dapat diubah lagi.'}`}
        confirmLabel={VERIFICATION_MENU_ENABLED ? 'Ya, Ajukan Sekarang' : 'Ya, Simpan Final'}
        variant="success"
      />
    </div>
  );
}
