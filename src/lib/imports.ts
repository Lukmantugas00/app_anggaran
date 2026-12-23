/**
 * Types and API calls for the server-side Excel import (FASE 5).
 * The server reads, validates and stores the file; the browser only uploads,
 * shows the preview and asks for confirmation.
 */
import { Paginated, api, downloadFile, uploadFile } from './api';

type Json = Record<string, any>;

export type ImportStatus = 'Pratinjau' | 'Selesai' | 'Gagal' | 'Dibatalkan' | 'Sebagian';

export interface ImportCellError {
  column: string;
  message: string;
  suggestion: string;
}

export interface ImportPreviewRow {
  rowNumber: number;
  noUsulan: string | null;
  values: Record<string, string | number | null>;
  status: 'valid' | 'invalid';
  errors: ImportCellError[];
  budgetEntryId?: string | null;
}

export interface ImportUsulanSummary {
  noUsulan: string;
  rows: number[];
  kodeSubkegiatan: string | null;
  namaSubkegiatan: string | null;
  jumlahRincian: number;
  totalRincian: number | null;
  valid: boolean;
}

export interface ImportRecord {
  id: string;
  fileName: string;
  fileSize: number | null;
  status: ImportStatus;
  failureReason: string | null;
  tahun: string | null;
  opd: { id: string; kode: string; nama: string; singkatan: string | null } | null;
  uploaderName: string;
  uploadedAt: string;
  confirmedAt: string | null;
  totalRows: number;
  validRows: number;
  invalidRows: number;
  totalUsulan: number;
  importedUsulan: number;
  canImport?: boolean;
  summary?: {
    totalRows: number;
    validRows: number;
    invalidRows: number;
    totalUsulan: number;
    validUsulan: number;
    invalidUsulan: number;
  };
  usulan?: ImportUsulanSummary[];
  rows?: ImportPreviewRow[];
}

/** Column order of the official template (matches the backend). */
export const IMPORT_COLUMNS = [
  'No_Usulan', 'Tahun', 'Kode_SKPD', 'Kode_PN', 'Kode_PP', 'Kode_PK',
  'Kode_Program', 'Kode_Indikator_Program', 'Kode_Kegiatan', 'Kode_Indikator_Kegiatan',
  'Kode_Subkegiatan', 'Kode_Indikator_Subkegiatan', 'KUA_Program', 'KUA_Kegiatan', 'KUA_Subkegiatan',
  'Perubahan_Program', 'Perubahan_Kegiatan', 'Sumber_Dana', 'Pelaksana_SKPD', 'Catatan',
  'Uraian', 'Volume', 'Satuan', 'Harga_Satuan', 'Jumlah', 'Keterangan',
] as const;

const mapRow = (r: Json): ImportPreviewRow => ({
  rowNumber: Number(r.row_number),
  noUsulan: r.no_usulan ?? null,
  values: r.values ?? {},
  status: r.status === 'valid' ? 'valid' : 'invalid',
  errors: Array.isArray(r.errors) ? r.errors : [],
  budgetEntryId: r.budget_entry_id ? String(r.budget_entry_id) : null,
});

export function mapImport(d: Json): ImportRecord {
  return {
    id: String(d.id),
    fileName: String(d.file_name ?? ''),
    fileSize: d.file_size ?? null,
    status: d.status as ImportStatus,
    failureReason: d.failure_reason ?? null,
    tahun: d.tahun ?? null,
    opd: d.opd ? { id: String(d.opd.id), kode: d.opd.kode, nama: d.opd.nama, singkatan: d.opd.singkatan ?? null } : null,
    uploaderName: String(d.uploader?.name ?? ''),
    uploadedAt: String(d.uploaded_at ?? ''),
    confirmedAt: d.confirmed_at ?? null,
    totalRows: Number(d.total_rows ?? 0),
    validRows: Number(d.valid_rows ?? 0),
    invalidRows: Number(d.invalid_rows ?? 0),
    totalUsulan: Number(d.total_usulan ?? 0),
    importedUsulan: Number(d.imported_usulan ?? 0),
    canImport: d.can_import,
    summary: d.summary
      ? {
          totalRows: d.summary.total_rows,
          validRows: d.summary.valid_rows,
          invalidRows: d.summary.invalid_rows,
          totalUsulan: d.summary.total_usulan,
          validUsulan: d.summary.valid_usulan,
          invalidUsulan: d.summary.invalid_usulan,
        }
      : undefined,
    usulan: Array.isArray(d.usulan)
      ? d.usulan.map((u: Json) => ({
          noUsulan: String(u.no_usulan),
          rows: u.rows ?? [],
          kodeSubkegiatan: u.kode_subkegiatan ?? null,
          namaSubkegiatan: u.nama_subkegiatan ?? null,
          jumlahRincian: Number(u.jumlah_rincian ?? 0),
          totalRincian: u.total_rincian ?? null,
          valid: Boolean(u.valid),
        }))
      : undefined,
    rows: Array.isArray(d.rows) ? d.rows.map(mapRow) : undefined,
  };
}

export const importApi = {
  downloadTemplate: (tahun: string) => downloadFile('/imports/template', `Template_Import_Anggaran_${tahun}.xlsx`, { tahun }),
  preview: async (file: File, onProgress?: (p: number) => void) =>
    mapImport((await uploadFile<{ data: Json }>('/imports/preview', file, onProgress)).data),
  confirm: async (id: string) => mapImport((await api.post<{ data: Json }>(`/imports/${id}/confirm`)).data),
  cancel: async (id: string) => mapImport((await api.post<{ data: Json }>(`/imports/${id}/cancel`)).data),
  detail: async (id: string) => mapImport((await api.get<{ data: Json }>(`/import-histories/${id}`)).data),
  downloadErrorReport: (id: string) => downloadFile(`/import-histories/${id}/error-report`, `Laporan_Kesalahan_Import_${id}.xlsx`),
  list: async (query: Record<string, string | number | undefined>) => {
    const res = await api.get<Paginated<Json>>('/import-histories', query);
    return { rows: res.data.map(mapImport), total: res.total, lastPage: res.last_page || 1 };
  },
};
