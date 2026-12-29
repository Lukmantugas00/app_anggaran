import React, { useEffect, useState } from 'react';
import { FileSpreadsheet, FileText, Loader2, Printer } from 'lucide-react';
import { RecapFilterBar, ReportTable, StatusSummaryStrip } from '../components/RecapWidgets';
import { Pagination } from '../components/ui/Pagination';
import { ErrorState, LoadingState } from '../components/ui/StateViews';
import { useApp } from '../context/AppContext';
import { errorMessage } from '../lib/api';
import { PreviewResponse, RecapFilters, ReportType, emptyFilters, exportReport, filtersToQuery, useServerData } from '../lib/recap';
import { formatRupiah } from '../utils/format';

const REPORT_TYPES: { id: ReportType; title: string; subtitle: string; tingkat?: { value: string; label: string }[] }[] = [
  { id: 'opd_semua', title: 'Rekapitulasi Seluruh SKPD', subtitle: 'Program, Kegiatan, Subkegiatan, total anggaran, dan status per SKPD' },
  { id: 'opd_detail', title: 'Rekapitulasi per SKPD', subtitle: 'Hierarki Program -> Kegiatan -> Subkegiatan satu SKPD (pilih SKPD pada filter)' },
  {
    id: 'prioritas',
    title: 'Rekapitulasi Prioritas',
    subtitle: 'Per Prioritas Nasional, Provinsi, atau Kabupaten (Excel: 3 sheet Nasional/Provinsi/Kabupaten)',
    tingkat: [
      { value: 'nasional', label: 'Prioritas Nasional' },
      { value: 'provinsi', label: 'Prioritas Provinsi' },
      { value: 'kabupaten', label: 'Prioritas Kabupaten' },
    ],
  },
  {
    id: 'subkegiatan',
    title: 'Daftar Tindak Lanjut',
    subtitle: 'Program, Kegiatan, Sub Kegiatan per usulan (Prioritas, Indikator, Pagu, Keterangan)',
  },
  {
    id: 'rincian',
    title: 'Rincian Anggaran',
    subtitle: 'Rincian belanja per sub kegiatan',
  },
  {
    id: 'perbandingan',
    title: 'Perbandingan Anggaran',
    subtitle: 'KUA PPAS vs RAPBD Perubahan: selisih, persentase, keterangan',
    tingkat: [
      { value: 'opd', label: 'per SKPD' },
      { value: 'program', label: 'per Program' },
      { value: 'kegiatan', label: 'per Kegiatan' },
      { value: 'subkegiatan', label: 'per Subkegiatan' },
      { value: 'usulan', label: 'per Usulan' },
    ],
  },
];

const PER_PAGE = 50;

export function ReportsPage({ initialType = 'opd_semua' }: { initialType?: ReportType } = {}) {
  const { config, budgetVersion } = useApp();
  const [type, setType] = useState<ReportType>(initialType);
  const [tingkat, setTingkat] = useState<Record<string, string>>({ prioritas: 'nasional', perbandingan: 'subkegiatan' });
  const [filters, setFilters] = useState<RecapFilters>(() => emptyFilters(config.fiscalYear));
  const [page, setPage] = useState(1);
  const [exporting, setExporting] = useState<'xlsx' | 'pdf' | null>(null);
  const [exportError, setExportError] = useState('');

  const meta = REPORT_TYPES.find((r) => r.id === type)!;
  const needsOpd = type === 'opd_detail' && !filters.opdId;

  useEffect(() => {
    if (config.fiscalYear !== filters.tahun) setFilters(emptyFilters(config.fiscalYear, filters.status));
  }, [config.fiscalYear]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    setPage(1);
    setExportError('');
  }, [type, filters, tingkat]);

  const selectType = (next: ReportType) => {
    setType(next);
    // The status report lists every status by default; the others start from Disetujui.
    setFilters((f) => ({ ...f, status: next === 'status' ? 'semua' : f.status === 'semua' && type === 'status' ? 'Disetujui' : f.status }));
  };

  const effectiveType = type as ReportType;
  const preview = useServerData<PreviewResponse>(
    needsOpd ? null : '/reports/preview',
    {
      ...filtersToQuery(filters),
      type: effectiveType,
      tingkat: meta.tingkat ? tingkat[type] : undefined,
      page,
      per_page: PER_PAGE,
    },
    budgetVersion
  );
  const data = preview.data;

  const handleExport = async (format: 'xlsx' | 'pdf') => {
    setExporting(format);
    setExportError('');
    try {
      // Prioritas card: Excel always 3 sheets (nasional/provinsi/kabupaten); PDF follows selected tingkat.
      if (type === 'prioritas' && format === 'xlsx') {
        await exportReport('prioritas', format, filters);
      } else {
        await exportReport(type, format, filters, { tingkat: meta.tingkat ? tingkat[type] : undefined });
      }
    } catch (err) {
      setExportError(errorMessage(err, 'Ekspor gagal.'));
    } finally {
      setExporting(null);
    }
  };

  return (
    <div className="space-y-5">
      {/* Header */}
      <div className="no-print flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-xl font-bold text-slate-900">Pusat Laporan Resmi</h1>
          <p className="mt-1 text-xs text-slate-500">
            Pilih jenis laporan dan filter, periksa pratinjau, lalu unduh. Pratinjau, Excel, dan PDF dibuat dari perhitungan server yang sama.
          </p>
        </div>
        <div className="flex shrink-0 flex-wrap items-center gap-2">
          <button
            type="button"
            disabled={exporting !== null || needsOpd || !data}
            onClick={() => void handleExport('xlsx')}
            className={`inline-flex items-center gap-1.5 rounded-md border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 disabled:opacity-50`}
          >
            {exporting === 'xlsx' ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <FileSpreadsheet className="h-3.5 w-3.5" />}
            <span>Download Excel (.xlsx)</span>
          </button>
          <button
            type="button"
            disabled={exporting !== null || needsOpd || !data}
            onClick={() => void handleExport('pdf')}
            className={`inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50`}
          >
            {exporting === 'pdf' ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <FileText className="h-3.5 w-3.5" />}
            <span>Download PDF</span>
          </button>
          <button
            type="button"
            disabled={!data}
            onClick={() => window.print()}
            title="Mencetak halaman pratinjau yang sedang tampil"
            className={`inline-flex items-center gap-1.5 rounded-md bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50`}
          >
            <Printer className="h-3.5 w-3.5" />
            <span>Cetak Pratinjau</span>
          </button>
        </div>
      </div>

      {exportError && <p className="no-print rounded-md border border-red-200 bg-red-50 px-4 py-2.5 text-xs text-red-800">{exportError}</p>}

      {/* Report type grid */}
      <div className="no-print grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
        {REPORT_TYPES.map((rep, i) => {
          const active = type === rep.id;
          return (
            <button
              key={rep.id}
              type="button"
              onClick={() => selectType(rep.id)}
              className={`rounded-lg border p-3.5 text-left transition-colors ${
                active ? 'border-[#1D4ED8] bg-blue-50/70' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50'
              }`}
            >
              <div className="flex items-center gap-2">
                <span className={`flex h-5 w-5 shrink-0 items-center justify-center rounded text-[10px] font-bold ${active ? 'bg-[#1D4ED8] text-white' : 'bg-slate-200 text-slate-700'}`}>{i + 1}</span>
                <p className={`text-xs font-bold ${active ? 'text-blue-950' : 'text-slate-900'}`}>{rep.title}</p>
              </div>
              <p className="mt-1 text-[11px] text-slate-500 line-clamp-2">{rep.subtitle}</p>
            </button>
          );
        })}
      </div>

      {meta.tingkat && (
        <div className="no-print flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white p-3 text-xs">
          <span className="font-semibold text-slate-600">Tingkat:</span>
          {meta.tingkat.map((t) => (
            <button
              key={t.value}
              type="button"
              onClick={() => setTingkat((s) => ({ ...s, [type]: t.value }))}
              className={`rounded-md px-3 py-1.5 font-semibold ${tingkat[type] === t.value ? 'bg-[#0F213E] text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-50'}`}
            >
              {t.label}
            </button>
          ))}
        </div>
      )}

      <RecapFilterBar value={filters} onChange={setFilters} />

      {needsOpd && (
        <p className="no-print rounded-md border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-900">Pilih satu SKPD pada filter untuk menampilkan Rekapitulasi per SKPD.</p>
      )}

      {data && (
        <div className="no-print">
          <StatusSummaryStrip summary={data.meta.status_summary} active={filters.status} />
        </div>
      )}

      {/* Formal preview */}
      <div className="print-container rounded-lg border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <div className="border-b-2 border-slate-900 pb-4 text-center">
          <p className="text-xs font-semibold uppercase tracking-wider text-slate-600">{config.instansiName}</p>
          <h2 className="mt-1 text-lg font-bold uppercase text-slate-900">{data?.meta.title ?? meta.title}</h2>
          {data?.meta.subtitle && <p className="mt-0.5 text-xs text-slate-600">{data.meta.subtitle}</p>}
        </div>

        {data && (
          <dl className="mt-4 grid grid-cols-1 gap-x-6 gap-y-1 text-xs sm:grid-cols-2">
            {Object.entries(data.meta.filters).map(([k, v]) => (
              <div key={k} className="flex gap-2">
                <dt className="w-36 shrink-0 font-semibold text-slate-700">{k}</dt>
                <dd className="text-slate-800">: {v}</dd>
              </div>
            ))}
          </dl>
        )}

        <div className="mt-5">
          {needsOpd ? null : preview.error ? (
            <ErrorState message={preview.error} onRetry={preview.reload} />
          ) : !data && preview.loading ? (
            <LoadingState rows={6} />
          ) : data && data.total === 0 ? (
            <p className="rounded border border-dashed border-slate-300 px-4 py-6 text-center text-xs text-slate-500">Tidak ada data pada filter ini.</p>
          ) : data ? (
            <div className="overflow-hidden rounded border border-slate-200">
              <ReportTable
                columns={data.meta.columns}
                rows={data.data}
                totals={data.current_page === data.last_page ? data.meta.totals : undefined}
                totalsLabel={data.meta.totals_label}
                offset={(page - 1) * PER_PAGE}
              />
              {data.current_page !== data.last_page && (
                <p className="border-t border-slate-200 bg-slate-50 px-4 py-2 text-[11px] text-slate-600">
                  {data.total} baris; total keseluruhan tampil di halaman terakhir
                  {data.meta.totals.rapbd_perubahan !== undefined ? ` (RAPBD ${formatRupiah(Number(data.meta.totals.rapbd_perubahan))})` : ''}.
                </p>
              )}
              <div className="no-print">
                <Pagination currentPage={page} totalItems={data.total} pageSize={PER_PAGE} onPageChange={setPage} />
              </div>
            </div>
          ) : null}
        </div>

        {data && data.meta.notes.length > 0 && (
          <ul className="mt-4 list-disc space-y-0.5 pl-4 text-[11px] text-slate-500">
            {data.meta.notes.map((n) => (
              <li key={n}>{n}</li>
            ))}
          </ul>
        )}

        <div className="mt-8 flex flex-col justify-between gap-6 text-xs sm:flex-row">
          <div className="text-slate-500">
            <p>Tanggal Cetak: {new Date().toLocaleDateString('id-ID', { dateStyle: 'long' })}</p>
          </div>
          <div className="w-64 text-center">
            <p className="text-slate-700">Mengetahui,</p>
            <p className="font-semibold text-slate-900">Ketua Tim Anggaran Pemerintah Daerah</p>
            <div className="mt-14 border-t border-slate-400 pt-1">
              <p className="font-bold text-slate-900">Pejabat Penandatangan</p>
              <p className="text-[11px] text-slate-500">NIP. ........................................</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}






