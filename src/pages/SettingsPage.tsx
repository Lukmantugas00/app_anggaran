import React, { useMemo, useState } from 'react';
import {
  AlertCircle,
  CheckCircle2,
  Edit2,
  Plus,
  Save,
  Search,
  Trash2,
} from 'lucide-react';
import { ConfirmDialog } from '../components/ui/ConfirmDialog';
import { Modal } from '../components/ui/Modal';
import { StatusBadge } from '../components/ui/StatusBadge';
import { useApp } from '../context/AppContext';
import { errorMessage, fieldErrors } from '../lib/api';
import { ActiveRoute, SubmissionPeriod, UserAccount, UserRole } from '../types/budget';
import { formatDateTimeID } from '../utils/format';

export type SettingsSubView = 'pengguna' | 'periode' | 'log' | 'konfigurasi';

interface SettingsPageProps {
  subView: SettingsSubView;
  onChangeSubView: (view: SettingsSubView) => void;
}

const LOG_PAGE_SIZE = 15;

export function SettingsPage({ subView, onChangeSubView }: SettingsPageProps) {
  const {
    config,
    updateConfig,
    currentUser,
    users,
    saveUser: saveUserToApi,
    deleteUser,
    opdList,
    periods,
    savePeriod,
    deletePeriod,
    logs,
    tahunAnggaran,
    canAccessRoute,
  } = useApp();

  const [pageError, setPageError] = useState('');
  const [pageNotice, setPageNotice] = useState('');
  const [busyPeriodId, setBusyPeriodId] = useState<string | null>(null);
  const [userFormError, setUserFormError] = useState('');
  const [userSaving, setUserSaving] = useState(false);
  const [uUsername, setUUsername] = useState('');
  const [uPassword, setUPassword] = useState('');
  const [cfgError, setCfgError] = useState('');
  const [cfgSaving, setCfgSaving] = useState(false);

  // Edit period schedule (Pengajuan hanya bila status Dibuka dan hari ini dalam rentang tanggal)
  const [editPeriod, setEditPeriod] = useState<SubmissionPeriod | null>(null);
  const [creatingPeriod, setCreatingPeriod] = useState(false);
  const [pTahap, setPTahap] = useState('');
  const [pMulai, setPMulai] = useState('');
  const [pSelesai, setPSelesai] = useState('');
  const [pStatus, setPStatus] = useState<SubmissionPeriod['status']>('Dibuka');
  const [pKeterangan, setPKeterangan] = useState('');
  const [periodFormError, setPeriodFormError] = useState('');
  const [periodSaving, setPeriodSaving] = useState(false);

  const periodModalOpen = editPeriod !== null || creatingPeriod;
  const closePeriodModal = () => {
    setEditPeriod(null);
    setCreatingPeriod(false);
  };

  const openCreatePeriod = () => {
    setEditPeriod(null);
    setCreatingPeriod(true);
    setPTahap('');
    setPMulai('');
    setPSelesai('');
    setPStatus('Akan Datang');
    setPKeterangan('');
    setPeriodFormError('');
  };

  const openEditPeriod = (per: SubmissionPeriod) => {
    setCreatingPeriod(false);
    setEditPeriod(per);
    setPTahap(per.tahap);
    setPMulai(per.mulai);
    setPSelesai(per.selesai);
    setPStatus(per.status);
    setPKeterangan(per.keterangan || '');
    setPeriodFormError('');
  };

  const handleSavePeriod = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!periodModalOpen || periodSaving) return;
    if (!pTahap.trim()) {
      setPeriodFormError('Nama tahap wajib diisi.');
      return;
    }
    if (periods.some((p) => p.id !== editPeriod?.id && p.tahap.trim().toLowerCase() === pTahap.trim().toLowerCase())) {
      setPeriodFormError(`Periode "${pTahap.trim()}" sudah ada.`);
      return;
    }
    if (!pMulai || !pSelesai) {
      setPeriodFormError('Tanggal mulai dan selesai wajib diisi.');
      return;
    }
    if (pSelesai < pMulai) {
      setPeriodFormError('Tanggal selesai tidak boleh sebelum tanggal mulai.');
      return;
    }
    setPeriodSaving(true);
    setPeriodFormError('');
    try {
      const payload = { tahap: pTahap.trim(), mulai: pMulai, selesai: pSelesai, status: pStatus, keterangan: pKeterangan || null };
      await savePeriod(payload, editPeriod?.id ?? null);
      setPageError('');
      setPageNotice(editPeriod ? `Jadwal ${pTahap.trim()} berhasil diperbarui.` : `Periode ${pTahap.trim()} berhasil ditambahkan.`);
      closePeriodModal();
    } catch (err) {
      const msgs = Object.values(fieldErrors(err));
      setPeriodFormError(msgs.length ? msgs.join(' ') : errorMessage(err));
    } finally {
      setPeriodSaving(false);
    }
  };

  const todayIso = new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Jakarta' });
  const isPeriodActiveToday = (per: SubmissionPeriod) =>
    per.status === 'Dibuka' && per.mulai <= todayIso && todayIso <= per.selesai;

  // User modal state
  const [userModalOpen, setUserModalOpen] = useState(false);
  const [editingUser, setEditingUser] = useState<UserAccount | null>(null);
  const [uName, setUName] = useState('');
  const [uEmail, setUEmail] = useState('');
  const [uNip, setUNip] = useState('');
  const [uRole, setURole] = useState<UserRole>('OPERATOR');
  const [uOpdId, setUOpdId] = useState('');
  const [uStatus, setUStatus] = useState<'Aktif' | 'Nonaktif'>('Aktif');
  const [deleteUserId, setDeleteUserId] = useState<string | null>(null);

  // Log search
  const [logQuery, setLogQuery] = useState('');
  const [logPage, setLogPage] = useState(1);
  const [userQuery, setUserQuery] = useState('');
  const [userPage, setUserPage] = useState(1);

  // Config local form
  const [cfgAppName, setCfgAppName] = useState(config.appName);
  const [cfgSubtitle, setCfgSubtitle] = useState(config.appSubtitle);
  const [cfgInstansi, setCfgInstansi] = useState(config.instansiName);
  const [cfgYear, setCfgYear] = useState(config.fiscalYear);
  const [cfgOpdEnabled, setCfgOpdEnabled] = useState(config.opdEnabled);
  const [cfgAggRule, setCfgAggRule] = useState(config.budgetAggregationRule);
  const [cfgSavedBanner, setCfgSavedBanner] = useState(false);

  const openAddUser = () => {
    setEditingUser(null);
    setUName('');
    setUUsername('');
    setUPassword('');
    setUserFormError('');
    setUEmail('');
    setUNip('');
    setURole('OPERATOR');
    setUOpdId(opdList[0]?.id || '');
    setUStatus('Aktif');
    setUserModalOpen(true);
  };

  const openEditUser = (u: UserAccount) => {
    setEditingUser(u);
    setUName(u.name);
    setUUsername(u.username);
    setUPassword('');
    setUserFormError('');
    setUEmail(u.email);
    setUNip(u.nip);
    setURole(u.role);
    setUOpdId(u.opdId || '');
    setUStatus(u.status);
    setUserModalOpen(true);
  };

  const saveUser = async (e: React.FormEvent) => {
    e.preventDefault();
    if (userSaving) return;
    if (!uName.trim() || !uEmail.trim() || !uUsername.trim()) {
      setUserFormError('Nama, username, dan email wajib diisi.');
      return;
    }
    if (!editingUser && uPassword.length < 6) {
      setUserFormError('Kata sandi awal minimal 6 karakter.');
      return;
    }
    const payload: Record<string, unknown> = {
      name: uName.trim(),
      username: uUsername.trim(),
      email: uEmail.trim(),
      nip: uNip.trim() || null,
      role_id: uRole,
      opd_id: uOpdId ? Number(uOpdId) : null,
      status: uStatus,
    };
    if (uPassword) payload.password = uPassword;

    setUserSaving(true);
    setUserFormError('');
    try {
      await saveUserToApi(payload, editingUser?.id);
      setUserModalOpen(false);
      setPageError('');
      setPageNotice(editingUser ? `Akun ${uName} berhasil diperbarui.` : `Akun ${uName} berhasil ditambahkan.`);
    } catch (err) {
      const msgs = Object.values(fieldErrors(err));
      setUserFormError(msgs.length ? msgs.join(' ') : errorMessage(err));
    } finally {
      setUserSaving(false);
    }
  };

  const handleDeleteUser = async (id: string) => {
    setPageError('');
    setPageNotice('');
    try {
      await deleteUser(id);
      setPageNotice('Akun pengguna berhasil dihapus.');
    } catch (err) {
      setPageError(errorMessage(err, 'Akun gagal dihapus.'));
    }
  };

  const togglePeriodStatus = async (id: string) => {
    const per = periods.find((p) => p.id === id);
    if (!per) return;
    const nextStatus = per.status === 'Dibuka' ? 'Ditutup' : 'Dibuka';
    setBusyPeriodId(id);
    setPageError('');
    setPageNotice('');
    try {
      await savePeriod({ status: nextStatus }, id);
      setPageNotice(`${per.tahap} kini berstatus ${nextStatus}.`);
    } catch (err) {
      setPageError(errorMessage(err, 'Status periode gagal diubah.'));
    } finally {
      setBusyPeriodId(null);
    }
  };

  // Hapus periode: hanya periode yang tidak Dibuka (server juga menolak periode Dibuka).
  const [deletePeriodTarget, setDeletePeriodTarget] = useState<SubmissionPeriod | null>(null);
  const handleDeletePeriod = async () => {
    const per = deletePeriodTarget;
    if (!per) return;
    setDeletePeriodTarget(null);
    setBusyPeriodId(per.id);
    setPageError('');
    setPageNotice('');
    try {
      await deletePeriod(per.id);
      setPageNotice(`Periode ${per.tahap} berhasil dihapus.`);
    } catch (err) {
      setPageError(errorMessage(err, 'Periode gagal dihapus.'));
    } finally {
      setBusyPeriodId(null);
    }
  };

  const filteredUsers = useMemo(() => {
    const q = userQuery.trim().toLowerCase();
    if (!q) return users;
    return users.filter((u) =>
      [u.name, u.username, u.email, u.nip, u.role, u.opdName].some((v) => (v ?? '').toLowerCase().includes(q)),
    );
  }, [users, userQuery]);

  const filteredLogs = useMemo(() => {
    const q = logQuery.trim().toLowerCase();
    if (!q) return logs;
    return logs.filter(
      (l) =>
        l.action.toLowerCase().includes(q) ||
        l.userName.toLowerCase().includes(q) ||
        l.detail.toLowerCase().includes(q)
    );
  }, [logs, logQuery]);

  const handleSaveConfig = async (e: React.FormEvent) => {
    e.preventDefault();
    if (cfgSaving) return;
    setCfgSaving(true);
    setCfgError('');
    try {
      await updateConfig({
        appName: cfgAppName.trim() || config.appName,
        appSubtitle: cfgSubtitle.trim() || config.appSubtitle,
        instansiName: cfgInstansi.trim(),
        fiscalYear: cfgYear,
        opdEnabled: cfgOpdEnabled,
        budgetAggregationRule: cfgAggRule,
      });
      setCfgSavedBanner(true);
      setTimeout(() => setCfgSavedBanner(false), 3000);
    } catch (err) {
      setCfgError(errorMessage(err, 'Konfigurasi gagal disimpan.'));
    } finally {
      setCfgSaving(false);
    }
  };

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-xl font-bold text-slate-900">Pengaturan Sistem</h1>
        <p className="mt-1 text-xs text-slate-500">
          Kelola akun pengguna, jadwal pengisian, audit log, serta konfigurasi identitas aplikasi.
        </p>
      </div>

      {pageError && (
        <p className="rounded-md border border-red-200 bg-red-50 px-4 py-2.5 text-xs text-red-800">{pageError}</p>
      )}
      {pageNotice && !pageError && (
        <p className="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs text-emerald-800">
          {pageNotice}
        </p>
      )}

      {/* 1. PENGGUNA */}
      {subView === 'pengguna' && (
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-sm font-bold text-slate-900">
              Manajemen Pengguna & Penugasan SKPD ({filteredUsers.length})
            </h2>
            <button
              type="button"
              onClick={openAddUser}
              className="inline-flex items-center gap-1.5 rounded-md bg-[#1D4ED8] px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800"
            >
              <Plus className="h-3.5 w-3.5" />
              <span>Tambah Pengguna</span>
            </button>
          </div>
          <div className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="relative max-w-md">
              <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
              <input
                type="text"
                value={userQuery}
                onChange={(e) => {
                  setUserQuery(e.target.value);
                  setUserPage(1);
                }}
                placeholder="Cari pengguna, username, email, atau SKPD..."
                className="w-full rounded-md border border-slate-300 py-2 pl-9 pr-3 text-xs text-slate-900 focus:border-blue-600 focus:outline-none"
              />
            </div>
          </div>
          <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div className="gov-scrollbar overflow-x-auto">
              <table className="w-full min-w-[820px] border-collapse text-left text-xs">
                <thead>
                  <tr className="border-b border-slate-200 bg-slate-50 text-slate-600">
                    <th className="px-4 py-3 font-semibold">Nama & NIP</th>
                    <th className="px-4 py-3 font-semibold">Email / Username</th>
                    <th className="px-4 py-3 font-semibold">Role</th>
                    <th className="px-4 py-3 font-semibold">Penugasan SKPD</th>
                    <th className="px-4 py-3 font-semibold">Status</th>
                    <th className="px-4 py-3 font-semibold text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {filteredUsers.length === 0 && (
                    <tr>
                      <td colSpan={6} className="px-4 py-8 text-center text-slate-500">
                        Tidak ada pengguna yang sesuai.
                      </td>
                    </tr>
                  )}
                  {filteredUsers.slice((userPage - 1) * LOG_PAGE_SIZE, userPage * LOG_PAGE_SIZE).map((u) => (
                    <tr key={u.id} className="hover:bg-slate-50/70">
                      <td className="px-4 py-3">
                        <p className="font-semibold text-slate-900">{u.name}</p>
                        {u.nip && <p className="font-tabular text-[11px] text-slate-500">NIP: {u.nip}</p>}
                      </td>
                      <td className="px-4 py-3 text-slate-700">
                        <p>{u.email}</p>
                        <p className="text-[11px] text-slate-500">{u.username}</p>
                      </td>
                      <td className="px-4 py-3 font-semibold text-blue-800">{u.role === 'PIMPINAN' ? 'KEPALA BADAN' : u.role}</td>
                      <td className="px-4 py-3 text-slate-600">{u.opdName || 'Lintas SKPD'}</td>
                      <td className="px-4 py-3">
                        <StatusBadge status={u.status} />
                      </td>
                      <td className="px-4 py-3 text-right">
                        <div className="flex items-center justify-end gap-1.5">
                          <button
                            type="button"
                            onClick={() => openEditUser(u)}
                            className="rounded border border-slate-200 p-1.5 text-blue-700 hover:bg-blue-50"
                            title="Edit Pengguna"
                          >
                            <Edit2 className="h-3.5 w-3.5" />
                          </button>
                          <button
                            type="button"
                            onClick={() => setDeleteUserId(u.id)}
                            disabled={u.id === currentUser?.id}
                            className="rounded border border-slate-200 p-1.5 text-red-600 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-40"
                            title={u.id === currentUser?.id ? 'Akun sendiri tidak dapat dihapus' : 'Hapus Pengguna'}
                          >
                            <Trash2 className="h-3.5 w-3.5" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {filteredUsers.length > LOG_PAGE_SIZE && (
              <div className="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-xs text-slate-600">
                <span>
                  {(userPage - 1) * LOG_PAGE_SIZE + 1}–{Math.min(userPage * LOG_PAGE_SIZE, filteredUsers.length)} dari {filteredUsers.length}
                </span>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => setUserPage((p) => Math.max(1, p - 1))}
                    disabled={userPage <= 1}
                    className="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-semibold hover:bg-slate-50 disabled:opacity-40"
                  >
                    Sebelumnya
                  </button>
                  <span className="font-tabular">
                    {userPage} / {Math.ceil(filteredUsers.length / LOG_PAGE_SIZE)}
                  </span>
                  <button
                    type="button"
                    onClick={() => setUserPage((p) => Math.min(Math.ceil(filteredUsers.length / LOG_PAGE_SIZE), p + 1))}
                    disabled={userPage >= Math.ceil(filteredUsers.length / LOG_PAGE_SIZE)}
                    className="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-semibold hover:bg-slate-50 disabled:opacity-40"
                  >
                    Berikutnya
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {/* 3. PERIODE PENGISIAN */}
      {subView === 'periode' && (
        <div className="space-y-3">
          <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <p className="text-xs text-slate-500">
              Pengajuan hanya bisa dilakukan saat ada periode berstatus Dibuka dan tanggal hari ini berada dalam jadwalnya.
            </p>
            <button
              type="button"
              onClick={openCreatePeriod}
              className="inline-flex shrink-0 items-center gap-1.5 self-start whitespace-nowrap rounded-md bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 sm:self-auto"
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Periode</span>
            </button>
          </div>
          {periods.length === 0 && (
            <p className="rounded-lg border border-dashed border-slate-300 bg-white px-4 py-8 text-center text-xs text-slate-500">
              Belum ada periode pengisian yang terdaftar.
            </p>
          )}
          {periods.map((per) => (
            <div
              key={per.id}
              className="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:flex-row sm:items-center sm:justify-between"
            >
              <div>
                <div className="flex items-center gap-2.5">
                  <h3 className="text-sm font-bold text-slate-900">{per.tahap}</h3>
                  <StatusBadge status={per.status} />
                </div>
                <p className="mt-1 text-xs text-slate-600">{per.keterangan}</p>
                <p className="mt-1 font-tabular text-xs font-medium text-slate-500">
                  Jadwal: {per.mulai} s.d. {per.selesai}
                </p>
                {per.status === 'Dibuka' && (
                  <p
                    className={`mt-1 text-[11px] font-semibold ${
                      isPeriodActiveToday(per) ? 'text-emerald-700' : 'text-amber-700'
                    }`}
                  >
                    {isPeriodActiveToday(per)
                      ? 'Pengajuan anggaran dapat dilakukan hari ini.'
                      : 'Status Dibuka, tetapi hari ini di luar rentang tanggal, sehingga pengajuan ditolak.'}
                  </p>
                )}
              </div>
              <div className="flex items-center gap-2 shrink-0">
              <button
                type="button"
                onClick={() => openEditPeriod(per)}
                className="rounded-md border border-blue-200 bg-blue-50 px-3.5 py-2 text-xs font-semibold text-blue-800 hover:bg-blue-100 whitespace-nowrap"
              >
                Ubah Jadwal
              </button>
              <button
                type="button"
                onClick={() => void togglePeriodStatus(per.id)}
                disabled={busyPeriodId === per.id}
                className="rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 whitespace-nowrap shrink-0 disabled:opacity-60"
              >
                {busyPeriodId === per.id ? 'Menyimpan...' : per.status === 'Dibuka' ? 'Tutup Periode' : 'Buka Periode'}
              </button>
              <button
                type="button"
                onClick={() => setDeletePeriodTarget(per)}
                disabled={busyPeriodId === per.id || per.status === 'Dibuka'}
                title={per.status === 'Dibuka' ? 'Tutup periode terlebih dahulu sebelum menghapus.' : `Hapus ${per.tahap}`}
                aria-label={`Hapus ${per.tahap}`}
                className="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-100 whitespace-nowrap shrink-0 disabled:cursor-not-allowed disabled:opacity-40"
              >
                <Trash2 className="h-3.5 w-3.5" />
                <span>Hapus</span>
              </button>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* 4. LOG AKTIVITAS */}
      {subView === 'log' && (
        <div className="space-y-4">
          <div className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="relative max-w-md">
              <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
              <input
                type="text"
                value={logQuery}
                onChange={(e) => {
                  setLogQuery(e.target.value);
                  setLogPage(1);
                }}
                placeholder="Cari pengguna, aksi, atau detail aktivitas..."
                className="w-full rounded-md border border-slate-300 py-2 pl-9 pr-3 text-xs text-slate-900 focus:border-blue-600 focus:outline-none"
              />
            </div>
          </div>

          <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div className="gov-scrollbar overflow-x-auto">
              <table className="w-full min-w-[760px] border-collapse text-left text-xs">
                <thead>
                  <tr className="border-b border-slate-200 bg-slate-50 text-slate-600">
                    <th className="px-4 py-3 font-semibold w-44">Waktu</th>
                    <th className="px-4 py-3 font-semibold w-48">Pengguna</th>
                    <th className="px-4 py-3 font-semibold w-40">Modul & Aksi</th>
                    <th className="px-4 py-3 font-semibold">Detail</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {filteredLogs.length === 0 && (
                    <tr>
                      <td colSpan={4} className="px-4 py-8 text-center text-slate-500">
                        Tidak ada log aktivitas yang sesuai.
                      </td>
                    </tr>
                  )}
                  {filteredLogs.slice((logPage - 1) * LOG_PAGE_SIZE, logPage * LOG_PAGE_SIZE).map((l) => (
                    <tr key={l.id} className="hover:bg-slate-50/70">
                      <td className="px-4 py-3 font-tabular text-slate-500">
                        {formatDateTimeID(l.timestamp)}
                      </td>
                      <td className="px-4 py-3">
                        <p className="font-semibold text-slate-900">{l.userName}</p>
                        <p className="text-[11px] text-slate-500">{l.userRole}</p>
                      </td>
                      <td className="px-4 py-3">
                        <p className="font-semibold text-blue-800">{l.action}</p>
                        <p className="text-[11px] text-slate-500">{l.module}</p>
                      </td>
                      <td className="px-4 py-3 text-slate-700">{l.detail}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {filteredLogs.length > LOG_PAGE_SIZE && (
              <div className="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-xs text-slate-600">
                <span>
                  {(logPage - 1) * LOG_PAGE_SIZE + 1}–{Math.min(logPage * LOG_PAGE_SIZE, filteredLogs.length)} dari {filteredLogs.length}
                </span>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => setLogPage((p) => Math.max(1, p - 1))}
                    disabled={logPage <= 1}
                    className="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-semibold hover:bg-slate-50 disabled:opacity-40"
                  >
                    Sebelumnya
                  </button>
                  <span className="font-tabular">
                    {logPage} / {Math.ceil(filteredLogs.length / LOG_PAGE_SIZE)}
                  </span>
                  <button
                    type="button"
                    onClick={() => setLogPage((p) => Math.min(Math.ceil(filteredLogs.length / LOG_PAGE_SIZE), p + 1))}
                    disabled={logPage >= Math.ceil(filteredLogs.length / LOG_PAGE_SIZE)}
                    className="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-semibold hover:bg-slate-50 disabled:opacity-40"
                  >
                    Berikutnya
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {/* 5. KONFIGURASI */}
      {subView === 'konfigurasi' && (
        <form
          onSubmit={handleSaveConfig}
          className="max-w-3xl space-y-5 rounded-lg border border-slate-200 bg-white p-6"
        >
          <div className="border-b border-slate-100 pb-3">
            <h2 className="text-base font-bold text-slate-900">
              Konfigurasi Identitas & Aturan Bisnis Aplikasi
            </h2>
            <p className="mt-0.5 text-xs text-slate-500">
              Nama aplikasi dan parameter aturan penganggaran dapat disesuaikan langsung di sini.
            </p>
          </div>

          {cfgError && (
            <p className="rounded-md border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-800">{cfgError}</p>
          )}

          {cfgSavedBanner && (
            <div className="flex items-center gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-900">
              <CheckCircle2 className="h-4 w-4 text-emerald-600" />
              <span>Konfigurasi berhasil disimpan dan diterapkan ke seluruh tampilan.</span>
            </div>
          )}

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label className="mb-1.5 block text-xs font-semibold text-slate-700">
                Nama Aplikasi (Konfigurasi)
              </label>
              <input
                type="text"
                value={cfgAppName}
                onChange={(e) => setCfgAppName(e.target.value)}
                className="w-full rounded-md border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-900 focus:border-blue-600 focus:outline-none"
              />
            </div>
            <div>
              <label className="mb-1.5 block text-xs font-semibold text-slate-700">
                Tahun Anggaran Aktif
              </label>
              <select
                value={cfgYear}
                onChange={(e) => setCfgYear(e.target.value)}
                className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-blue-600 focus:outline-none"
              >
                {tahunAnggaran.map((t) => (
                  <option key={t.id} value={t.tahun}>
                    {t.tahun}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div>
            <label className="mb-1.5 block text-xs font-semibold text-slate-700">
              Subjudul Aplikasi
            </label>
            <input
              type="text"
              value={cfgSubtitle}
              onChange={(e) => setCfgSubtitle(e.target.value)}
              className="w-full rounded-md border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:border-blue-600 focus:outline-none"
            />
          </div>

          <div>
            <label className="mb-1.5 block text-xs font-semibold text-slate-700">
              Nama Instansi / Pemerintah Daerah
            </label>
            <input
              type="text"
              value={cfgInstansi}
              onChange={(e) => setCfgInstansi(e.target.value)}
              className="w-full rounded-md border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:border-blue-600 focus:outline-none"
            />
          </div>

          {/* Configurable pending rules */}
          <div className="space-y-3 rounded-lg border border-amber-200 bg-amber-50/50 p-4">
            <div className="flex items-start gap-2">
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
              <div>
                <p className="text-xs font-bold text-amber-950">
                  Parameter Kebijakan (Perlu Konfirmasi)
                </p>
                <p className="mt-0.5 text-[11px] text-amber-900">
                  Pengaturan di bawah ini disiapkan fleksibel sesuai ketentuan rancangan teknis
                  sebelum implementasi produksi penuh.
                </p>
              </div>
            </div>

            <label className="flex items-start gap-2.5 text-xs text-slate-800 cursor-pointer">
              <input
                type="checkbox"
                checked={cfgOpdEnabled}
                onChange={(e) => setCfgOpdEnabled(e.target.checked)}
                className="mt-0.5 rounded border-slate-300 text-blue-700"
              />
              <span>
                <strong className="font-semibold">Aktifkan Modul & Filter SKPD</strong>: menampilkan
                menu Master SKPD, kolom SKPD, dan filter SKPD pada input dan daftar data.
              </span>
            </label>

            <div>
              <label className="mb-1 block text-xs font-semibold text-slate-800">
                Aturan Hubungan Pagu Program / Kegiatan / Subkegiatan (Perlu Konfirmasi)
              </label>
              <select
                value={cfgAggRule}
                onChange={(e) =>
                  setCfgAggRule(e.target.value as 'terpisah_konfirmasi' | 'subkegiatan_saja')
                }
                className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-blue-600 focus:outline-none"
              >
                <option value="terpisah_konfirmasi">
                  Terpisah per Tingkat, tidak menjumlahkan Program + Kegiatan + Subkegiatan (Direkomendasikan)
                </option>
                <option value="subkegiatan_saja">
                  Agregasi Khusus Tingkat Subkegiatan untuk Rekap Prioritas
                </option>
              </select>
            </div>
          </div>

          <div className="flex justify-end pt-2">
            <button
              type="submit"
              disabled={cfgSaving}
              className="inline-flex items-center gap-1.5 rounded-md bg-[#1D4ED8] px-5 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-70"
            >
              <Save className="h-3.5 w-3.5" />
              <span>{cfgSaving ? 'Menyimpan...' : 'Simpan Konfigurasi'}</span>
            </button>
          </div>
        </form>
      )}

      {/* Modal Edit Jadwal Periode */}
      <Modal
        open={periodModalOpen}
        onClose={closePeriodModal}
        title={editPeriod ? `Ubah Jadwal ${editPeriod.tahap}` : 'Tambah Periode Pengisian'}
        maxWidth="md"
        footer={
          <>
            <button
              type="button"
              onClick={closePeriodModal}
              className="rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700"
            >
              Batal
            </button>
            <button
              type="submit"
              form="period-form"
              disabled={periodSaving}
              className="rounded-md bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-70"
            >
              {periodSaving ? 'Menyimpan...' : editPeriod ? 'Simpan Jadwal' : 'Tambah Periode'}
            </button>
          </>
        }
      >
        <form id="period-form" onSubmit={handleSavePeriod} className="space-y-3.5 text-xs">
          {periodFormError && (
            <p className="rounded border border-red-200 bg-red-50 px-3 py-2 text-red-700">{periodFormError}</p>
          )}
          <div>
            <label htmlFor="period-tahap" className="mb-1 block font-semibold text-slate-700">Nama Tahap *</label>
            <input
              id="period-tahap"
              type="text"
              value={pTahap}
              maxLength={255}
              onChange={(e) => setPTahap(e.target.value)}
              placeholder="Contoh: Tahap IV"
              className="w-full rounded-md border border-slate-300 px-3 py-2"
            />
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label className="mb-1 block font-semibold text-slate-700">Tanggal Mulai *</label>
              <input type="date" value={pMulai} onChange={(e) => setPMulai(e.target.value)} className="w-full rounded-md border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="mb-1 block font-semibold text-slate-700">Tanggal Selesai *</label>
              <input type="date" value={pSelesai} onChange={(e) => setPSelesai(e.target.value)} className="w-full rounded-md border border-slate-300 px-3 py-2" />
            </div>
          </div>
          <div>
            <label className="mb-1 block font-semibold text-slate-700">Status</label>
            <select
              value={pStatus}
              onChange={(e) => setPStatus(e.target.value as SubmissionPeriod['status'])}
              className="w-full rounded-md border border-slate-300 bg-white px-3 py-2"
            >
              <option value="Dibuka">Dibuka</option>
              <option value="Akan Datang">Akan Datang</option>
              <option value="Ditutup">Ditutup</option>
            </select>
          </div>
          <div>
            <label className="mb-1 block font-semibold text-slate-700">Keterangan</label>
            <input type="text" value={pKeterangan} onChange={(e) => setPKeterangan(e.target.value)} className="w-full rounded-md border border-slate-300 px-3 py-2" />
          </div>
          <p className="text-[11px] text-slate-500">
            Operator hanya dapat mengajukan anggaran bila ada periode berstatus Dibuka dan tanggal hari ini (WIB) berada di
            antara tanggal mulai dan selesai.
          </p>
        </form>
      </Modal>

      {/* Modal Add/Edit User */}
      <Modal
        open={userModalOpen}
        onClose={() => setUserModalOpen(false)}
        title={editingUser ? 'Edit Akun Pengguna' : 'Tambah Pengguna Baru'}
        maxWidth="md"
        footer={
          <>
            <button
              type="button"
              onClick={() => setUserModalOpen(false)}
              className="rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700"
            >
              Batal
            </button>
            <button
              type="submit"
              form="user-form"
              disabled={userSaving}
              className="rounded-md bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-70"
            >
              {userSaving ? 'Menyimpan...' : 'Simpan'}
            </button>
          </>
        }
      >
        <form id="user-form" onSubmit={saveUser} className="space-y-3.5 text-xs">
          {userFormError && (
            <p className="rounded border border-red-200 bg-red-50 px-3 py-2 text-red-700">{userFormError}</p>
          )}
          <div>
            <label className="mb-1 block font-semibold text-slate-700">Nama Lengkap *</label>
            <input
              type="text"
              required
              value={uName}
              onChange={(e) => setUName(e.target.value)}
              className="w-full rounded-md border border-slate-300 px-3 py-2"
            />
          </div>
          <div>
            <label className="mb-1 block font-semibold text-slate-700">Email *</label>
            <input
              type="email"
              required
              value={uEmail}
              onChange={(e) => setUEmail(e.target.value)}
              className="w-full rounded-md border border-slate-300 px-3 py-2"
            />
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label className="mb-1 block font-semibold text-slate-700">Username *</label>
              <input
                type="text"
                required
                value={uUsername}
                onChange={(e) => setUUsername(e.target.value)}
                autoComplete="off"
                className="w-full rounded-md border border-slate-300 px-3 py-2"
              />
            </div>
            <div>
              <label className="mb-1 block font-semibold text-slate-700">
                {editingUser ? 'Kata Sandi Baru' : 'Kata Sandi Awal *'}
              </label>
              <input
                type="password"
                value={uPassword}
                onChange={(e) => setUPassword(e.target.value)}
                autoComplete="new-password"
                placeholder={editingUser ? 'Kosongkan bila tidak diubah' : 'Minimal 6 karakter'}
                className="w-full rounded-md border border-slate-300 px-3 py-2"
              />
            </div>
          </div>
          <div>
            <label className="mb-1 block font-semibold text-slate-700">NIP</label>
            <input
              type="text"
              value={uNip}
              onChange={(e) => setUNip(e.target.value)}
              className="w-full rounded-md border border-slate-300 px-3 py-2 font-tabular"
            />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="mb-1 block font-semibold text-slate-700">Role</label>
              <select
                value={uRole}
                onChange={(e) => setURole(e.target.value as UserRole)}
                className="w-full rounded-md border border-slate-300 bg-white px-3 py-2"
              >
                <option value="ADMIN">ADMIN</option>
                <option value="OPERATOR">OPERATOR</option>
                <option value="VERIFIKATOR">VERIFIKATOR</option>
                <option value="PIMPINAN">KEPALA BADAN</option>
              </select>
            </div>
            <div>
              <label className="mb-1 block font-semibold text-slate-700">Status</label>
              <select
                value={uStatus}
                onChange={(e) => setUStatus(e.target.value as 'Aktif' | 'Nonaktif')}
                className="w-full rounded-md border border-slate-300 bg-white px-3 py-2"
              >
                <option value="Aktif">Aktif</option>
                <option value="Nonaktif">Nonaktif</option>
              </select>
            </div>
          </div>
          {config.opdEnabled && (
            <div>
              <label className="mb-1 block font-semibold text-slate-700">
                Penugasan SKPD{uRole === 'OPERATOR' ? ' *' : ''}
              </label>
              <select
                value={uOpdId}
                onChange={(e) => setUOpdId(e.target.value)}
                className="w-full rounded-md border border-slate-300 bg-white px-3 py-2"
              >
                <option value="">Lintas SKPD / Sekretariat</option>
                {opdList.map((o) => (
                  <option key={o.id} value={o.id}>
                    {o.nama}
                  </option>
                ))}
              </select>
            </div>
          )}
        </form>
      </Modal>

      <ConfirmDialog
        open={deleteUserId !== null}
        onClose={() => setDeleteUserId(null)}
        onConfirm={() => {
          if (deleteUserId) void handleDeleteUser(deleteUserId);
        }}
        title="Hapus Akun Pengguna"
        description="Apakah Anda yakin ingin menghapus pengguna ini? Akun yang sudah memiliki data anggaran tidak dapat dihapus, cukup nonaktifkan."
        confirmLabel="Ya, Hapus"
        variant="danger"
      />

      <ConfirmDialog
        open={deletePeriodTarget !== null}
        onClose={() => setDeletePeriodTarget(null)}
        onConfirm={() => void handleDeletePeriod()}
        title="Hapus Periode Pengisian"
        description={
          deletePeriodTarget
            ? `Periode ${deletePeriodTarget.tahap} (${deletePeriodTarget.mulai} s.d. ${deletePeriodTarget.selesai}) akan dihapus permanen dan tidak dapat dikembalikan. Data anggaran yang sudah ada tidak terpengaruh. Lanjutkan?`
            : ''
        }
        confirmLabel="Ya, Hapus Periode"
        variant="danger"
      />
    </div>
  );
}
