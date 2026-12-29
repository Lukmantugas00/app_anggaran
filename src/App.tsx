/**
 * @license
 * SPDX-License-Identifier: Apache-2.0
 */

import React from 'react';
import { Loader2 } from 'lucide-react';
import { Layout } from './components/Layout';
import { ErrorState } from './components/ui/StateViews';
import { AppProvider, useApp } from './context/AppContext';
import { BudgetListPage } from './pages/BudgetListPage';
import { EvaluationPage } from './pages/EvaluationPage';
import { ChangePasswordPage } from './pages/ChangePasswordPage';
import { DashboardPage } from './pages/DashboardPage';
import { ImportExcelPage } from './pages/ImportExcelPage';
import { InputBudgetPage } from './pages/InputBudgetPage';
import { LoginPage } from './pages/LoginPage';
import { MasterDataPage } from './pages/MasterDataPage';
import { RecapitulationPage, RekapTab } from './pages/RecapitulationPage';
import { ReportsPage } from './pages/ReportsPage';
import { SettingsPage, SettingsSubView } from './pages/SettingsPage';
import { VerificationPage } from './pages/VerificationPage';
import { ActiveRoute } from './types/budget';

function FullScreenLoader({ label }: { label: string }) {
  return (
    <div className="flex min-h-screen flex-col items-center justify-center gap-3 bg-slate-100 text-slate-600">
      <Loader2 className="h-7 w-7 animate-spin text-blue-700" />
      <p className="text-xs font-medium">{label}</p>
    </div>
  );
}

function AppRouter() {
  const {
    authStatus,
    currentUser,
    activeRoute,
    setActiveRoute,
    canAccessRoute,
    dataStatus,
    dataError,
    reloadData,
  } = useApp();

  if (authStatus === 'checking') {
    return <FullScreenLoader label="Memeriksa sesi login..." />;
  }

  if (!currentUser) {
    return <LoginPage />;
  }

  const renderPage = () => {
    if (dataStatus === 'idle' || dataStatus === 'loading') {
      return (
        <div className="flex min-h-[50vh] flex-col items-center justify-center gap-3 text-slate-600">
          <Loader2 className="h-6 w-6 animate-spin text-blue-700" />
          <p className="text-xs font-medium">Memuat data dari server...</p>
        </div>
      );
    }

    if (dataStatus === 'error') {
      return (
        <div className="mx-auto max-w-xl pt-10">
          <ErrorState message={dataError || 'Gagal memuat data.'} onRetry={() => void reloadData()} />
        </div>
      );
    }

    if (!canAccessRoute(activeRoute)) {
      return (
        <div className="mx-auto max-w-xl pt-10">
          <ErrorState message="Halaman ini tidak tersedia untuk peran Anda. Anda diarahkan kembali ke Dashboard." />
          <div className="mt-4 text-center">
            <button
              type="button"
              onClick={() => setActiveRoute('dashboard')}
              className="rounded-md bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800"
            >
              Kembali ke Dashboard
            </button>
          </div>
        </div>
      );
    }

    switch (activeRoute) {
      case 'dashboard':
        return <DashboardPage />;

      case 'master-tahun-anggaran':
        return <MasterDataPage entity="tahun-anggaran" />;
      case 'master-prioritas-nasional':
        return <MasterDataPage entity="prioritas-nasional" />;
      case 'master-prioritas-provinsi':
        return <MasterDataPage entity="prioritas-provinsi" />;
      case 'master-prioritas-kabupaten':
        return <MasterDataPage entity="prioritas-kabupaten" />;
      case 'master-program':
        return <MasterDataPage entity="program" />;
      case 'master-kegiatan':
        return <MasterDataPage entity="kegiatan" />;
      case 'master-subkegiatan':
        return <MasterDataPage entity="subkegiatan" />;
      case 'master-indikator':
        return <MasterDataPage entity="indikator" />;
      case 'master-opd':
        return <MasterDataPage entity="opd" />;

      case 'data-input':
        return <InputBudgetPage />;
      case 'data-list':
        return <BudgetListPage mode="all" />;
      case 'data-draft':
        return <BudgetListPage mode="draft" />;
      case 'data-import':
        return <ImportExcelPage initialTab="upload" />;
      case 'data-import-history':
        return <ImportExcelPage initialTab="history" />;

      case 'verif-auto':
        return <VerificationPage subView="auto" />;
      case 'verif-pengajuan':
        return <VerificationPage subView="pengajuan" />;
      case 'verif-menunggu':
        return <VerificationPage subView="menunggu" />;
      case 'verif-dikembalikan':
        return <VerificationPage subView="dikembalikan" />;
      case 'verif-disetujui':
        return <VerificationPage subView="disetujui" />;

      case 'rekap-opd':
      case 'rekap-hierarki':
      case 'rekap-nasional':
      case 'rekap-provinsi':
      case 'rekap-kabupaten':
      case 'rekap-program':
      case 'rekap-kegiatan':
      case 'rekap-subkegiatan':
      case 'rekap-perbandingan': {
        const tab = activeRoute.replace('rekap-', '') as RekapTab;
        return (
          <RecapitulationPage
            activeTab={tab}
            onChangeTab={(nextTab) => setActiveRoute(`rekap-${nextTab}` as ActiveRoute)}
          />
        );
      }

      case 'laporan-evaluasi':
        return <EvaluationPage />;
      case 'laporan-kua':
      case 'laporan-ppas':
        return <ReportsPage initialType="perbandingan" />;
      case 'laporan-anggaran':
        return <ReportsPage />;

      case 'pengaturan-sandi':
        return <ChangePasswordPage />;

      case 'pengaturan-pengguna':
      case 'pengaturan-periode':
      case 'pengaturan-log':
      case 'pengaturan-konfigurasi': {
        const view = activeRoute.replace('pengaturan-', '') as SettingsSubView;
        return (
          <SettingsPage
            subView={view}
            onChangeSubView={(nextView) =>
              setActiveRoute(`pengaturan-${nextView}` as ActiveRoute)
            }
          />
        );
      }

      default:
        return <DashboardPage />;
    }
  };

  return <Layout>{renderPage()}</Layout>;
}

export default function App() {
  return (
    <AppProvider>
      <AppRouter />
    </AppProvider>
  );
}
