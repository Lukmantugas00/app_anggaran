import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { api, errorMessage, fetchAllPages, getToken, setToken, setUnauthorizedHandler } from '../lib/api';
import {
  BudgetEntryInput,
  DEFAULT_CONFIG,
  DashboardSummary,
  mapActivityLog,
  mapBudgetEntry,
  mapDashboardSummary,
  mapIndikator,
  mapKegiatan,
  mapNotification,
  mapOpd,
  mapPeriod,
  mapPrioritas,
  mapProgram,
  mapSettings,
  mapSubkegiatan,
  mapTahun,
  mapUser,
  toBudgetPayload,
  toSettingsPayload,
} from '../lib/mappers';
import { ROLE_LANDING_ROUTE, canAccessRouteWith } from '../lib/permissions';
import {
  ActiveRoute,
  ActivityLog,
  AppConfig,
  AppNotification,
  AutoCheckResult,
  BudgetEntry,
  MasterEntityType,
  MasterIndikatorItem,
  MasterKegiatanItem,
  MasterOpdItem,
  MasterPrioritasItem,
  MasterProgramItem,
  MasterSubkegiatanItem,
  SubmissionPeriod,
  TahunAnggaranItem,
  UserAccount,
  UserRole,
} from '../types/budget';

type Json = Record<string, any>;

export type AuthStatus = 'checking' | 'anonymous' | 'authenticated';
export type DataStatus = 'idle' | 'loading' | 'ready' | 'error';

export interface SubmissionCheck {
  canSubmit: boolean;
  /** API field → messages, e.g. { details: ['Rincian anggaran minimal satu baris...'] } */
  issues: Record<string, string[]>;
  period: { tahap: string; mulai: string; selesai: string } | null;
}

export interface EntryHistoryItem {
  id: string;
  timestamp: string;
  userName: string;
  userRole: string;
  action: string;
  detail: string;
  oldValues: Record<string, unknown> | null;
  newValues: Record<string, unknown> | null;
  notes: string | null;
}

interface AppContextValue {
  config: AppConfig;
  /** Persists configuration to the backend (ADMIN only). */
  updateConfig: (patch: Partial<AppConfig>) => Promise<void>;
  updateProfile: (body: Record<string, string | null>) => Promise<void>;
  /** Switches the fiscal year being viewed in this browser only. */
  setViewFiscalYear: (year: string) => void;

  authStatus: AuthStatus;
  sessionNotice: string | null;
  clearSessionNotice: () => void;
  currentUser: UserAccount | null;
  permissions: string[];
  hasPermission: (permission: string) => boolean;
  login: (identifier: string, password: string) => Promise<{ ok: boolean; error?: string }>;
  logout: () => Promise<void>;

  dataStatus: DataStatus;
  dataError: string | null;
  reloadData: () => Promise<void>;

  activeRoute: ActiveRoute;
  setActiveRoute: (route: ActiveRoute) => void;
  editingEntryId: string | null;
  setEditingEntryId: (id: string | null) => void;
  focusedRecordId: string | null;
  setFocusedRecordId: (id: string | null) => void;
  startNewEntry: () => void;
  startEditEntry: (id: string) => void;

  // Master data (read from API)
  users: UserAccount[];
  saveUser: (payload: Json, id?: string | null) => Promise<void>;
  deleteUser: (id: string) => Promise<void>;
  tahunAnggaran: TahunAnggaranItem[];
  opdList: MasterOpdItem[];
  prioritasNasional: MasterPrioritasItem[];
  prioritasProvinsi: MasterPrioritasItem[];
  prioritasKabupaten: MasterPrioritasItem[];
  programList: MasterProgramItem[];
  kegiatanList: MasterKegiatanItem[];
  subkegiatanList: MasterSubkegiatanItem[];
  indikatorList: MasterIndikatorItem[];
  saveMasterItem: (entity: MasterEntityType, payload: Json, id?: string | null) => Promise<void>;
  deleteMasterItem: (entity: MasterEntityType, id: string) => Promise<void>;

  // Budget & operations (lists are paged by the server; see lib/useBudgetEntriesPage)
  /** Increments after every budget mutation so open pages reload their server data. */
  budgetVersion: number;
  /** Creates or updates a draft (the server recalculates rincian & totals). */
  saveBudgetDraft: (payload: BudgetEntryInput, existingId?: string | null) => Promise<BudgetEntry>;
  /** Draft/Dikembalikan → Diajukan; throws ApiError with field issues when not allowed. */
  submitBudgetEntry: (id: string) => Promise<BudgetEntry>;
  checkSubmission: (id: string) => Promise<SubmissionCheck>;
  fetchEntryHistory: (id: string) => Promise<EntryHistoryItem[]>;
  /** Call after a server-side Excel import was confirmed so pages, summary and logs reload. */
  notifyBudgetImported: () => void;
  deleteBudgetEntry: (id: string) => Promise<void>;
  verifyBudgetEntry: (id: string, decision: 'Disetujui' | 'Dikembalikan', notes: string) => Promise<void>;
  runAutoCheck: (entry: BudgetEntry) => AutoCheckResult;
  dashboardSummary: DashboardSummary | null;

  logs: ActivityLog[];
  refreshLogs: () => Promise<void>;
  openActivityRecord: (log: ActivityLog) => void;
  notifications: AppNotification[];
  markNotificationRead: (id: string) => Promise<void>;
  markAllNotificationsRead: () => Promise<void>;
  openNotificationRecord: (notification: AppNotification) => void;
  periods: SubmissionPeriod[];
  savePeriod: (payload: Json, id?: string | null) => Promise<void>;
  deletePeriod: (id: string) => Promise<void>;

  canAccessRoute: (route: ActiveRoute) => boolean;
}

const AppContext = createContext<AppContextValue | undefined>(undefined);

const MASTER_ENDPOINTS: Record<MasterEntityType, string> = {
  'tahun-anggaran': '/master/tahun-anggaran',
  'prioritas-nasional': '/master/prioritas-nasional',
  'prioritas-provinsi': '/master/prioritas-provinsi',
  'prioritas-kabupaten': '/master/prioritas-kabupaten',
  program: '/master/programs',
  kegiatan: '/master/kegiatans',
  subkegiatan: '/master/subkegiatans',
  indikator: '/master/indikators',
  opd: '/master/opds',
};

const NOTIFICATION_POLL_MS = 60_000;

const getRouteFromUrl = (): ActiveRoute | null => {
  if (typeof window === 'undefined') return null;
  const params = new URLSearchParams(window.location.search);
  const r = params.get('route');
  return r ? (r as ActiveRoute) : null;
};

export function AppProvider({ children }: { children: React.ReactNode }) {
  const [config, setConfig] = useState<AppConfig>(DEFAULT_CONFIG);
  const [authStatus, setAuthStatus] = useState<AuthStatus>(() => (getToken() ? 'checking' : 'anonymous'));
  const [sessionNotice, setSessionNotice] = useState<string | null>(null);
  const [currentUser, setCurrentUser] = useState<UserAccount | null>(null);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [dataStatus, setDataStatus] = useState<DataStatus>('idle');
  const [dataError, setDataError] = useState<string | null>(null);

  const [activeRoute, setActiveRouteState] = useState<ActiveRoute>(() => getRouteFromUrl() || 'dashboard');
  const [editingEntryId, setEditingEntryId] = useState<string | null>(null);
  const [focusedRecordId, setFocusedRecordId] = useState<string | null>(null);

  const [users, setUsers] = useState<UserAccount[]>([]);
  const [tahunAnggaran, setTahunAnggaran] = useState<TahunAnggaranItem[]>([]);
  const [opdList, setOpdList] = useState<MasterOpdItem[]>([]);
  const [prioritasNasionalRaw, setPrioritasNasional] = useState<MasterPrioritasItem[]>([]);
  const [prioritasProvinsiRaw, setPrioritasProvinsi] = useState<MasterPrioritasItem[]>([]);
  const [prioritasKabupatenRaw, setPrioritasKabupaten] = useState<MasterPrioritasItem[]>([]);
  const [programList, setProgramList] = useState<MasterProgramItem[]>([]);
  const [kegiatanList, setKegiatanList] = useState<MasterKegiatanItem[]>([]);
  const [subkegiatanList, setSubkegiatanList] = useState<MasterSubkegiatanItem[]>([]);
  const [indikatorList, setIndikatorList] = useState<MasterIndikatorItem[]>([]);

  const [budgetVersion, setBudgetVersion] = useState(0);
  const [dashboardSummary, setDashboardSummary] = useState<DashboardSummary | null>(null);
  const [logs, setLogs] = useState<ActivityLog[]>([]);
  const [notifications, setNotifications] = useState<AppNotification[]>([]);
  const [periods, setPeriods] = useState<SubmissionPeriod[]>([]);

  const permissionsRef = useRef<string[]>([]);
  permissionsRef.current = permissions;
  const viewYearRef = useRef<string | null>(null);

  useEffect(() => {
    document.title = `${config.appName} · ${config.appSubtitle}`;
  }, [config.appName, config.appSubtitle]);

  const hasPermission = useCallback((p: string) => permissions.includes(p), [permissions]);
  const canAccessRoute = useCallback(
    (route: ActiveRoute) => canAccessRouteWith(route, permissions),
    [permissions]
  );

  const setActiveRoute = useCallback((route: ActiveRoute) => {
    setActiveRouteState(route);
    if (typeof window !== 'undefined') {
      const url = new URL(window.location.href);
      url.searchParams.set('route', route);
      window.history.replaceState({}, '', url.toString());
    }
  }, []);

  useEffect(() => {
    const handlePopState = () => {
      const urlRoute = getRouteFromUrl();
      if (urlRoute) setActiveRouteState(urlRoute);
    };
    window.addEventListener('popstate', handlePopState);
    return () => window.removeEventListener('popstate', handlePopState);
  }, []);

  // ---------------------------------------------------------------- loaders
  const has = (p: string) => permissionsRef.current.includes(p);

  const loadMaster = useCallback(async (entity: MasterEntityType) => {
    const rows = await fetchAllPages<Json>(MASTER_ENDPOINTS[entity]);
    switch (entity) {
      case 'tahun-anggaran':
        setTahunAnggaran(rows.map(mapTahun).sort((a, b) => b.tahun.localeCompare(a.tahun)));
        break;
      case 'prioritas-nasional':
        setPrioritasNasional(rows.map((r) => mapPrioritas(r)).reverse());
        break;
      case 'prioritas-provinsi':
        setPrioritasProvinsi(rows.map((r) => mapPrioritas(r, 'prioritas_nasional_id')).reverse());
        break;
      case 'prioritas-kabupaten':
        setPrioritasKabupaten(rows.map((r) => mapPrioritas(r, 'prioritas_provinsi_id')).reverse());
        break;
      case 'program':
        setProgramList(rows.map(mapProgram).reverse());
        break;
      case 'kegiatan':
        setKegiatanList(rows.map(mapKegiatan).reverse());
        break;
      case 'subkegiatan':
        setSubkegiatanList(rows.map(mapSubkegiatan).reverse());
        break;
      case 'indikator':
        setIndikatorList(rows.map(mapIndikator).reverse());
        break;
      case 'opd':
        setOpdList(rows.map(mapOpd).reverse());
        break;
    }
  }, []);

  const refreshSummary = useCallback(async (year?: string) => {
    const tahun = year || viewYearRef.current || undefined;
    const res = await api.get<{ data: Json }>('/dashboard/summary', { tahun });
    setDashboardSummary(mapDashboardSummary(res.data));
  }, []);

  const refreshLogs = useCallback(async () => {
    if (!has('activity_log.view')) {
      setLogs([]);
      return;
    }
    const res = await api.get<{ data: Json[] }>('/activity-logs', { per_page: 100 });
    setLogs(res.data.map(mapActivityLog));
  }, []);

  const refreshNotifications = useCallback(async () => {
    const res = await api.get<{ data: Json[] }>('/notifications', { per_page: 50 });
    setNotifications(res.data.map(mapNotification));
  }, []);

  const loadUsers = useCallback(async () => {
    if (!has('user.manage')) return setUsers([]);
    setUsers((await fetchAllPages<Json>('/users')).map(mapUser));
  }, []);

  const loadPeriods = useCallback(async () => {
    setPeriods((await fetchAllPages<Json>('/master/submission-periods')).map(mapPeriod));
  }, []);

  const loadAll = useCallback(async () => {
    setDataStatus('loading');
    setDataError(null);
    try {
      const settings = await api.get<{ data: Json }>('/settings');
      const nextConfig = mapSettings(settings.data);
      if (viewYearRef.current) nextConfig.fiscalYear = viewYearRef.current;
      setConfig(nextConfig);

      await Promise.all([
        ...(Object.keys(MASTER_ENDPOINTS) as MasterEntityType[]).map((e) => loadMaster(e)),
        refreshSummary(nextConfig.fiscalYear),
        refreshLogs(),
        refreshNotifications(),
        loadUsers(),
        loadPeriods(),
      ]);
      setDataStatus('ready');
    } catch (err) {
      setDataError(errorMessage(err, 'Gagal memuat data dari server.'));
      setDataStatus('error');
    }
  }, [
    loadMaster,
    refreshSummary,
    refreshLogs,
    refreshNotifications,
    loadUsers,
    loadPeriods,
  ]);

  // ------------------------------------------------------------------ auth
  const resetState = useCallback(() => {
    setCurrentUser(null);
    setPermissions([]);
    setEditingEntryId(null);
    setFocusedRecordId(null);
    setUsers([]);
    setBudgetVersion(0);
    setDashboardSummary(null);
    setLogs([]);
    setNotifications([]);
    setDataStatus('idle');
    setDataError(null);
    viewYearRef.current = null;
  }, []);

  /**
   * `fromLogin`: a fresh sign-in always lands on the role's dashboard; a restored
   * session (page reload) keeps the page in the URL when the role may open it.
   */
  const startSession = useCallback(
    (userJson: Json, perms: string[], fromLogin = false) => {
      const user = mapUser(userJson);
      permissionsRef.current = perms;
      setPermissions(perms);
      setCurrentUser(user);
      setAuthStatus('authenticated');
      const urlRoute = fromLogin ? null : getRouteFromUrl();
      const target =
        urlRoute && canAccessRouteWith(urlRoute, perms) ? urlRoute : ROLE_LANDING_ROUTE[user.role] || 'dashboard';
      setActiveRoute(target);
      void loadAll();
    },
    [loadAll, setActiveRoute]
  );

  useEffect(() => {
    setUnauthorizedHandler(() => {
      resetState();
      setAuthStatus('anonymous');
      setSessionNotice('Sesi Anda telah berakhir atau tidak valid. Silakan masuk kembali.');
    });
    return () => setUnauthorizedHandler(null);
  }, [resetState]);

  // Restore an existing session on first load.
  useEffect(() => {
    if (!getToken()) return;
    let cancelled = false;
    api
      .get<{ user: Json; permissions: string[] }>('/me')
      .then((res) => {
        if (!cancelled) startSession(res.user, res.permissions);
      })
      .catch((err) => {
        if (cancelled) return;
        setToken(null);
        setAuthStatus('anonymous');
        setSessionNotice(errorMessage(err, 'Sesi tidak dapat dipulihkan. Silakan masuk kembali.'));
      });
    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // Identitas instansi untuk halaman login, sebelum ada sesi.
  useEffect(() => {
    if (currentUser) return;
    api
      .get<{ data: Json }>('/settings/public')
      .then((res) => setConfig(mapSettings(res.data)))
      .catch(() => undefined);
  }, [currentUser]);

  // Keep notifications fresh while logged in.
  useEffect(() => {
    if (authStatus !== 'authenticated') return;
    const timer = window.setInterval(() => {
      refreshNotifications().catch(() => undefined);
    }, NOTIFICATION_POLL_MS);
    return () => window.clearInterval(timer);
  }, [authStatus, refreshNotifications]);

  const login = useCallback(
    async (identifier: string, password: string) => {
      if (!identifier.trim() || !password.trim()) {
        return { ok: false, error: 'Email/username dan kata sandi wajib diisi.' };
      }
      try {
        const res = await api.post<{ user: Json; permissions: string[]; token: string }>('/login', {
          identifier: identifier.trim(),
          password,
        });
        setToken(res.token);
        setSessionNotice(null);
        startSession(res.user, res.permissions, true);
        return { ok: true };
      } catch (err) {
        return { ok: false, error: errorMessage(err, 'Gagal masuk ke sistem.') };
      }
    },
    [startSession]
  );

  const logout = useCallback(async () => {
    try {
      if (getToken()) await api.post('/logout');
    } catch {
      // Token may already be invalid; local logout proceeds regardless.
    }
    setToken(null);
    resetState();
    setActiveRoute('dashboard');
    setAuthStatus('anonymous');
  }, [resetState, setActiveRoute]);

  const updateProfile = useCallback(async (body: Record<string, string | null>) => {
    const res = await api.put<{ user: Json }>('/me/profile', body);
    setCurrentUser(mapUser(res.user));
  }, []);

  // ---------------------------------------------------------------- config
  const updateConfig = useCallback(async (patch: Partial<AppConfig>) => {
    const res = await api.put<{ data: Json }>('/settings', toSettingsPayload(patch));
    const next = mapSettings(res.data);
    viewYearRef.current = null;
    setConfig(next);
    await Promise.all([refreshLogs(), refreshSummary(next.fiscalYear)]);
  }, [refreshLogs, refreshSummary]);

  const setViewFiscalYear = useCallback(
    (year: string) => {
      viewYearRef.current = year;
      setConfig((prev) => ({ ...prev, fiscalYear: year }));
      refreshSummary(year).catch(() => undefined);
    },
    [refreshSummary]
  );

  // ----------------------------------------------------------- master data
  const saveMasterItem = useCallback(
    async (entity: MasterEntityType, payload: Json, id?: string | null) => {
      const path = MASTER_ENDPOINTS[entity];
      if (id) await api.put(`${path}/${id}`, payload);
      else await api.post(path, payload);
      await Promise.all([loadMaster(entity), refreshLogs()]);
    },
    [loadMaster, refreshLogs]
  );

  const deleteMasterItem = useCallback(
    async (entity: MasterEntityType, id: string) => {
      await api.delete(`${MASTER_ENDPOINTS[entity]}/${id}`);
      await Promise.all([loadMaster(entity), refreshLogs()]);
    },
    [loadMaster, refreshLogs]
  );

  const saveUser = useCallback(
    async (payload: Json, id?: string | null) => {
      if (id) await api.put(`/users/${id}`, payload);
      else await api.post('/users', payload);
      await Promise.all([loadUsers(), refreshLogs()]);
    },
    [loadUsers, refreshLogs]
  );

  const deleteUser = useCallback(
    async (id: string) => {
      await api.delete(`/users/${id}`);
      await Promise.all([loadUsers(), refreshLogs()]);
    },
    [loadUsers, refreshLogs]
  );

  const savePeriod = useCallback(
    async (payload: Json, id?: string | null) => {
      if (id) await api.put(`/master/submission-periods/${id}`, payload);
      else await api.post('/master/submission-periods', payload);
      await loadPeriods();
    },
    [loadPeriods]
  );

  const deletePeriod = useCallback(
    async (id: string) => {
      await api.delete(`/master/submission-periods/${id}`);
      await loadPeriods();
    },
    [loadPeriods]
  );

  // ----------------------------------------------------------- budget data
  const afterBudgetChange = useCallback(() => {
    setBudgetVersion((v) => v + 1);
    Promise.all([refreshSummary(), refreshLogs(), refreshNotifications()]).catch(() => undefined);
  }, [refreshSummary, refreshLogs, refreshNotifications]);

  const saveBudgetDraft = useCallback(
    async (payload: BudgetEntryInput, existingId?: string | null) => {
      const body = toBudgetPayload(payload);
      const saved = existingId
        ? await api.put<{ data: Json }>(`/budget-entries/${existingId}`, body)
        : await api.post<{ data: Json }>('/budget-entries', body);
      // Names typed in Bagian B may have created master records; load them before the entry is shown.
      await Promise.all((['program', 'kegiatan', 'subkegiatan', 'indikator'] as const).map((e) => loadMaster(e))).catch(
        () => undefined
      );
      afterBudgetChange();
      return mapBudgetEntry(saved.data);
    },
    [afterBudgetChange, loadMaster]
  );

  const submitBudgetEntry = useCallback(
    async (id: string) => {
      try {
        const res = await api.post<{ data: Json }>(`/budget-entries/${id}/submit`);
        return mapBudgetEntry(res.data);
      } finally {
        afterBudgetChange();
      }
    },
    [afterBudgetChange]
  );

  const checkSubmission = useCallback(async (id: string): Promise<SubmissionCheck> => {
    const res = await api.get<{ data: Json }>(`/budget-entries/${id}/submission-check`);
    return {
      canSubmit: Boolean(res.data.can_submit),
      issues: (res.data.issues as Record<string, string[]>) || {},
      period: res.data.period
        ? {
            tahap: String(res.data.period.tahap),
            mulai: String(res.data.period.mulai).slice(0, 10),
            selesai: String(res.data.period.selesai).slice(0, 10),
          }
        : null,
    };
  }, []);

  const fetchEntryHistory = useCallback(async (id: string): Promise<EntryHistoryItem[]> => {
    const res = await api.get<{ data: Json[] }>(`/budget-entries/${id}/history`);
    return res.data.map((l) => ({
      id: String(l.id),
      timestamp: String(l.timestamp),
      userName: String(l.user_name ?? ''),
      userRole: String(l.user_role ?? ''),
      action: String(l.action ?? ''),
      detail: String(l.detail ?? ''),
      oldValues: (l.old_values as Record<string, unknown>) ?? null,
      newValues: (l.new_values as Record<string, unknown>) ?? null,
      notes: l.notes ? String(l.notes) : null,
    }));
  }, []);

  const notifyBudgetImported = afterBudgetChange;

  const deleteBudgetEntry = useCallback(
    async (id: string) => {
      await api.delete(`/budget-entries/${id}`);
      afterBudgetChange();
    },
    [afterBudgetChange]
  );

  const verifyBudgetEntry = useCallback(
    async (id: string, decision: 'Disetujui' | 'Dikembalikan', notes: string) => {
      await api.post<{ data: Json }>(`/budget-entries/${id}/verify`, { decision, notes });
      afterBudgetChange();
    },
    [afterBudgetChange]
  );

  /**
   * Completeness checks shown to verifiers. These mirror the backend submit
   * rules (priorities, hierarchy, mandatory RAPBD values) and only flag large
   * deltas; they do not compute or alter any budget amount.
   */
  const runAutoCheck = useCallback((entry: BudgetEntry): AutoCheckResult => {
    const hasPriorities =
      Boolean(entry.prioritasNasionalId) && Boolean(entry.prioritasProvinsiId) && Boolean(entry.prioritasKabupatenId);
    const hasHierarchyAndIndicators =
      Boolean(entry.programId) &&
      Boolean(entry.indikatorProgramId) &&
      Boolean(entry.kegiatanId) &&
      Boolean(entry.indikatorKegiatanId) &&
      Boolean(entry.subkegiatanId) &&
      Boolean(entry.indikatorSubkegiatanId);
    const hasPerubahanFilled =
      entry.rapbdPerubahan.program !== null &&
      entry.rapbdPerubahan.kegiatan !== null &&
      entry.rapbdPerubahan.subkegiatan !== null;
    const subDiffPct =
      entry.rapbdPerubahan.subkegiatan !== null && entry.kuaPpas.subkegiatan > 0
        ? Math.abs((entry.rapbdPerubahan.subkegiatan - entry.kuaPpas.subkegiatan) / entry.kuaPpas.subkegiatan) * 100
        : 0;
    const hasExtremeDelta = subDiffPct > 50;

    const checks: AutoCheckResult['checks'] = [
      {
        id: 'chk-prio',
        label: 'Kelengkapan Prioritas Nasional, Provinsi & Kabupaten',
        status: hasPriorities ? 'lolos' : 'gagal',
        detail: hasPriorities
          ? 'Ketiga tingkat prioritas pembangunan terisi lengkap.'
          : 'Terdapat tingkat prioritas yang belum dipilih.',
      },
      {
        id: 'chk-ind',
        label: 'Kesesuaian Program, Kegiatan, Subkegiatan & Indikator',
        status: hasHierarchyAndIndicators ? 'lolos' : 'gagal',
        detail: hasHierarchyAndIndicators
          ? 'Seluruh hierarki dan indikator Program/Kegiatan/Sub Kegiatan terhubung dengan master data.'
          : 'Hierarki atau indikator Program/Kegiatan/Sub Kegiatan belum lengkap.',
      },
      {
        id: 'chk-pagu',
        label: 'Kewajiban Pengisian Pagu RAPBD/RKA Perubahan',
        status: hasPerubahanFilled ? 'lolos' : 'gagal',
        detail: hasPerubahanFilled
          ? 'Pagu RAPBD/RKA Perubahan terisi pada level Program, Kegiatan, dan Subkegiatan.'
          : 'Pagu RAPBD/RKA Perubahan wajib diisi meskipun nilainya tetap sama dengan KUA PPAS.',
      },
      {
        id: 'chk-delta',
        label: 'Kewajaran Perubahan Pagu Subkegiatan (>50% memerlukan catatan)',
        status: hasExtremeDelta ? 'peringatan' : 'lolos',
        detail: hasExtremeDelta
          ? `Perubahan pagu Subkegiatan mencapai ${subDiffPct.toFixed(1)}%. Verifikator disarankan memeriksa alasan teknis.`
          : `Perubahan pagu Subkegiatan sebesar ${subDiffPct.toFixed(1)}% berada dalam batas wajar.`,
      },
    ];
    return { passed: checks.every((c) => c.status !== 'gagal'), checks };
  }, []);

  // --------------------------------------------------------- notifications
  const markNotificationRead = useCallback(async (id: string) => {
    setNotifications((prev) => prev.map((n) => (n.id === id ? { ...n, read: true } : n)));
    try {
      await api.post(`/notifications/${id}/mark-read`);
    } catch {
      refreshNotifications().catch(() => undefined);
    }
  }, [refreshNotifications]);

  const markAllNotificationsRead = useCallback(async () => {
    setNotifications((prev) => prev.map((n) => ({ ...n, read: true })));
    try {
      await api.post('/notifications/mark-all-read');
    } catch {
      refreshNotifications().catch(() => undefined);
    }
  }, [refreshNotifications]);

  const resolveRecordRoute = (preferred?: ActiveRoute, hasRecord = false): ActiveRoute => {
    if (preferred && canAccessRoute(preferred)) return preferred;
    if (hasRecord && canAccessRoute('data-list')) return 'data-list';
    if (canAccessRoute('verif-pengajuan')) return 'verif-pengajuan';
    if (canAccessRoute('data-list')) return 'data-list';
    return 'dashboard';
  };

  const openNotificationRecord = (notification: AppNotification) => {
    void markNotificationRead(notification.id);
    if (notification.recordId) setFocusedRecordId(notification.recordId);
    setActiveRoute(resolveRecordRoute(notification.targetRoute));
  };

  const openActivityRecord = (log: ActivityLog) => {
    if (log.recordId && log.module === 'Pengelolaan Data') {
      setFocusedRecordId(log.recordId);
    }
    setActiveRoute(resolveRecordRoute(log.targetRoute, Boolean(log.recordId)));
  };

  const startNewEntry = () => {
    setEditingEntryId(null);
    setActiveRoute('data-input');
  };

  const startEditEntry = (id: string) => {
    setEditingEntryId(id);
    setActiveRoute('data-input');
  };

  // Parent labels for the priority hierarchy (shown in master tables).
  const prioritasNasional = prioritasNasionalRaw;
  const prioritasProvinsi = useMemo(
    () =>
      prioritasProvinsiRaw.map((p) => ({
        ...p,
        parentLabel: prioritasNasionalRaw.find((n) => n.id === p.parentId)?.kode,
      })),
    [prioritasProvinsiRaw, prioritasNasionalRaw]
  );
  const prioritasKabupaten = useMemo(
    () =>
      prioritasKabupatenRaw.map((p) => ({
        ...p,
        parentLabel: prioritasProvinsiRaw.find((n) => n.id === p.parentId)?.kode,
      })),
    [prioritasKabupatenRaw, prioritasProvinsiRaw]
  );

  const value: AppContextValue = {
    config,
    updateConfig,
    updateProfile,
    setViewFiscalYear,
    authStatus,
    sessionNotice,
    clearSessionNotice: () => setSessionNotice(null),
    currentUser,
    permissions,
    hasPermission,
    login,
    logout,
    dataStatus,
    dataError,
    reloadData: loadAll,
    activeRoute,
    setActiveRoute,
    editingEntryId,
    setEditingEntryId,
    focusedRecordId,
    setFocusedRecordId,
    startNewEntry,
    startEditEntry,
    users,
    saveUser,
    deleteUser,
    tahunAnggaran,
    opdList,
    prioritasNasional,
    prioritasProvinsi,
    prioritasKabupaten,
    programList,
    kegiatanList,
    subkegiatanList,
    indikatorList,
    saveMasterItem,
    deleteMasterItem,
    budgetVersion,
    saveBudgetDraft,
    submitBudgetEntry,
    checkSubmission,
    fetchEntryHistory,
    notifyBudgetImported,
    deleteBudgetEntry,
    verifyBudgetEntry,
    runAutoCheck,
    dashboardSummary,
    logs,
    refreshLogs,
    openActivityRecord,
    notifications,
    markNotificationRead,
    markAllNotificationsRead,
    openNotificationRecord,
    periods,
    savePeriod,
    deletePeriod,
    canAccessRoute,
  };

  return <AppContext.Provider value={value}>{children}</AppContext.Provider>;
}

export function useApp() {
  const ctx = useContext(AppContext);
  if (!ctx) {
    throw new Error('useApp must be used inside AppProvider');
  }
  return ctx;
}
