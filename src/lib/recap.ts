/**
 * FASE 6 recapitulation & reports. Every number shown here is computed by the server
 * (GET /recap/*, /reports/preview); the browser never adds amounts itself.
 */
import { VERIFICATION_MENU_ENABLED } from './permissions';
import { useEffect, useState } from 'react';
import { api, downloadFile, errorMessage } from './api';

type Json = Record<string, any>;

export type RecapStatus = 'Disetujui' | 'Diajukan' | 'Dikembalikan' | 'Draft' | 'non_draft' | 'semua';

export const STATUS_OPTIONS: { value: RecapStatus; label: string }[] = VERIFICATION_MENU_ENABLED
  ? [
      { value: 'Disetujui', label: 'Disetujui (terverifikasi)' },
      { value: 'Diajukan', label: 'Diajukan (menunggu verifikasi)' },
      { value: 'Dikembalikan', label: 'Dikembalikan' },
      { value: 'Draft', label: 'Draft' },
      { value: 'non_draft', label: 'Semua non-Draft' },
      { value: 'semua', label: 'Semua status' },
    ]
  : [
      { value: 'Disetujui', label: 'Final' },
      { value: 'Draft', label: 'Draft' },
      { value: 'semua', label: 'Semua status' },
    ];

export interface RecapFilters {
  tahun: string;
  status: RecapStatus;
  opdId: string;
  pnId: string;
  ppId: string;
  pkId: string;
  programId: string;
  kegiatanId: string;
  subkegiatanId: string;
}

export const emptyFilters = (tahun: string, status: RecapStatus = 'Disetujui'): RecapFilters => ({
  tahun,
  status,
  opdId: '',
  pnId: '',
  ppId: '',
  pkId: '',
  programId: '',
  kegiatanId: '',
  subkegiatanId: '',
});

export function filtersToQuery(f: RecapFilters): Record<string, string | undefined> {
  return {
    tahun: f.tahun,
    status: f.status,
    opd_id: f.opdId || undefined,
    prioritas_nasional_id: f.pnId || undefined,
    prioritas_provinsi_id: f.ppId || undefined,
    prioritas_kabupaten_id: f.pkId || undefined,
    program_id: f.programId || undefined,
    kegiatan_id: f.kegiatanId || undefined,
    subkegiatan_id: f.subkegiatanId || undefined,
  };
}

export const STATUS_KEYS = ['Draft', 'Diajukan', 'Dikembalikan', 'Disetujui'] as const;

export type StatusSummary = Record<(typeof STATUS_KEYS)[number], { jumlah: number; kua_ppas: number; rapbd_perubahan: number; rapbd_belum_diisi?: number }>;

export interface RecapTotals {
  jumlah_usulan: number;
  jumlah_opd: number;
  jumlah_program: number;
  jumlah_kegiatan: number;
  jumlah_subkegiatan: number;
  kua_ppas: number;
  rapbd_perubahan: number;
  selisih: number | null;
  pct: number | null;
  keterangan: string;
}

export interface OpdRecapRow {
  id: number;
  kode: string;
  nama: string;
  singkatan: string | null;
  jumlah_usulan: number;
  jumlah_program: number;
  jumlah_kegiatan: number;
  jumlah_subkegiatan: number;
  kua_ppas: number;
  rapbd_perubahan: number;
  selisih: number | null;
  pct: number | null;
  keterangan: string;
  status_counts: Record<string, number>;
  status_pengajuan: string;
}

export interface HierarchyUsulan {
  id: number;
  nomor_urut: number;
  opd: string;
  status: string;
  jumlah_rincian: number;
  kua_ppas: number;
  rapbd_perubahan: number;
  selisih: number | null;
  pct: number | null;
}

export interface HierarchyNode {
  id: number;
  tingkat: 'Program' | 'Kegiatan' | 'Subkegiatan';
  kode: string;
  nama: string;
  indikator: string[];
  jumlah_usulan: number;
  kua_ppas: number;
  rapbd_perubahan: number;
  selisih: number | null;
  pct: number | null;
  keterangan: string;
  konsisten: boolean;
  children?: HierarchyNode[];
  usulan?: HierarchyUsulan[];
}

export type ColumnType = 'text' | 'int' | 'rupiah' | 'pct' | 'number' | 'date';

export interface ReportColumn {
  key: string;
  label: string;
  type: ColumnType;
}

export interface ReportMeta {
  type: string;
  title: string;
  subtitle: string;
  orientation: string;
  columns: ReportColumn[];
  row_count: number;
  totals: Record<string, number | string | null>;
  totals_label: string;
  filters: Record<string, string>;
  status_summary: StatusSummary;
  notes: string[];
}

export type ReportType =
  | 'opd_semua'
  | 'opd_detail'
  | 'prioritas'
  | 'program'
  | 'kegiatan'
  | 'subkegiatan'
  | 'rincian'
  | 'status'
  | 'perbandingan';

/** Generic GET hook: re-runs when the serialized query or `version` changes; aborts stale calls. */
export function useServerData<T>(path: string | null, query: Record<string, string | number | undefined>, version = 0) {
  const [data, setData] = useState<T | null>(null);
  const [loading, setLoading] = useState(Boolean(path));
  const [error, setError] = useState<string | null>(null);
  const [reloadKey, setReloadKey] = useState(0);
  const key = JSON.stringify(query);

  useEffect(() => {
    if (!path) {
      setData(null);
      setLoading(false);
      return;
    }
    const controller = new AbortController();
    setLoading(true);
    setError(null);
    api
      .get<T>(path, JSON.parse(key), controller.signal)
      .then((res) => {
        setData(res);
        setLoading(false);
      })
      .catch((err) => {
        if ((err as Error)?.name === 'AbortError') return;
        setError(errorMessage(err, 'Data rekapitulasi gagal dimuat dari server.'));
        setLoading(false);
      });
    return () => controller.abort();
  }, [path, key, version, reloadKey]);

  return { data, loading, error, reload: () => setReloadKey((k) => k + 1) };
}

export interface OpdRecapResponse {
  data: OpdRecapRow[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  totals: RecapTotals;
  status_summary: StatusSummary;
}

export interface HierarchyResponse {
  data: HierarchyNode[];
  totals: RecapTotals;
  status_summary: StatusSummary;
}

export interface PreviewResponse {
  meta: ReportMeta;
  data: Json[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

/** Downloads a server-generated Excel/PDF built from the same data as the preview. */
export function exportReport(
  type: ReportType,
  format: 'xlsx' | 'pdf',
  filters: RecapFilters,
  extra: Record<string, string | undefined> = {}
): Promise<void> {
  return downloadFile('/reports/export', `Laporan_${type}_${filters.tahun}.${format}`, {
    type,
    format,
    ...filtersToQuery(filters),
    ...extra,
  });
}
