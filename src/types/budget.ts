export type UserRole = 'ADMIN' | 'OPERATOR' | 'VERIFIKATOR' | 'PIMPINAN';

export type BudgetStatus = 'Draft' | 'Diajukan' | 'Dikembalikan' | 'Disetujui';

export type MasterEntityType =
  | 'tahun-anggaran'
  | 'prioritas-nasional'
  | 'prioritas-provinsi'
  | 'prioritas-kabupaten'
  | 'program'
  | 'kegiatan'
  | 'subkegiatan'
  | 'indikator'
  | 'opd';

export type ActiveRoute =
  | 'dashboard'
  | 'master-tahun-anggaran'
  | 'master-prioritas-nasional'
  | 'master-prioritas-provinsi'
  | 'master-prioritas-kabupaten'
  | 'master-program'
  | 'master-kegiatan'
  | 'master-subkegiatan'
  | 'master-indikator'
  | 'master-opd'
  | 'data-input'
  | 'data-list'
  | 'data-draft'
  | 'data-import'
  | 'data-import-history'
  | 'verif-auto'
  | 'verif-pengajuan'
  | 'verif-menunggu'
  | 'verif-dikembalikan'
  | 'verif-disetujui'
  | 'rekap-opd'
  | 'rekap-nasional'
  | 'rekap-provinsi'
  | 'rekap-kabupaten'
  | 'rekap-program'
  | 'rekap-kegiatan'
  | 'rekap-subkegiatan'
  | 'rekap-perbandingan'
  | 'rekap-hierarki'
  | 'laporan-anggaran'
  | 'pengaturan-pengguna'
  | 'pengaturan-periode'
  | 'pengaturan-log'
  | 'pengaturan-konfigurasi'
  | 'pengaturan-sandi'
  | 'laporan-evaluasi';

export interface AppConfig {
  appName: string;
  appSubtitle: string;
  instansiName: string;
  fiscalYear: string;
  opdEnabled: boolean;
  /**
   * 'terpisah_konfirmasi': Program, Kegiatan, dan Subkegiatan tidak dijumlahkan menjadi 1 total gabungan.
   * 'subkegiatan_saja': Total dihitung pada level Subkegiatan (memerlukan konfirmasi aturan bisnis).
   */
  budgetAggregationRule: 'terpisah_konfirmasi' | 'subkegiatan_saja';
  requireChangeNoteOnDiff: boolean;
  autoSaveDraft: boolean;
}

export interface UserAccount {
  id: string;
  name: string;
  username: string;
  email: string;
  nip: string;
  role: UserRole;
  opdId?: string;
  opdName?: string;
  status: 'Aktif' | 'Nonaktif';
  lastLogin: string;
}

export interface TahunAnggaranItem {
  id: string;
  tahun: string;
  keterangan: string;
  status: 'Aktif' | 'Arsip';
}

export interface MasterPrioritasItem {
  id: string;
  kode: string;
  nama: string;
  deskripsi: string;
  tahun: string;
  parentId?: string;
  parentLabel?: string;
  status: 'Aktif' | 'Nonaktif';
}

export interface MasterProgramItem {
  id: string;
  kode: string;
  nama: string;
  urusan: string;
  opdId?: string;
  tahun: string;
  status: 'Aktif' | 'Nonaktif';
}

export interface MasterKegiatanItem {
  id: string;
  kode: string;
  nama: string;
  programId: string;
  tahun: string;
  status: 'Aktif' | 'Nonaktif';
}

export interface MasterSubkegiatanItem {
  id: string;
  kode: string;
  nama: string;
  kegiatanId: string;
  satuanDefault: string;
  tahun: string;
  status: 'Aktif' | 'Nonaktif';
}

export interface MasterIndikatorItem {
  id: string;
  kode: string;
  tingkat:
    | 'Prioritas Nasional'
    | 'Prioritas Provinsi'
    | 'Prioritas Kabupaten'
    | 'Program'
    | 'Kegiatan'
    | 'Subkegiatan';
  referensiId: string;
  nama: string;
  target: string;
  satuan: string;
  tahun: string;
}

export interface MasterOpdItem {
  id: string;
  kode: string;
  nama: string;
  singkatan: string;
  kepalaOpd: string;
  status: 'Aktif' | 'Nonaktif';
}

export interface BudgetAllocationValues {
  program: number | null;
  kegiatan: number | null;
  subkegiatan: number | null;
}

export interface AutoCheckResult {
  passed: boolean;
  checks: {
    id: string;
    label: string;
    status: 'lolos' | 'peringatan' | 'gagal';
    detail: string;
  }[];
}

/** One rincian row. `jumlah` is calculated by the server (volume × harga satuan). */
export interface BudgetEntryDetail {
  id?: string;
  uraian: string;
  /** Decimal string with up to 2 decimals, e.g. "2.50". */
  volume: string;
  satuan: string;
  hargaSatuan: number | null;
  jumlah: number | null;
  keterangan: string;
}

export interface BudgetEntry {
  id: string;
  nomorUrut: number;
  tahun: string;
  opdId: string;
  prioritasNasionalId: string;
  prioritasProvinsiId: string;
  prioritasKabupatenId: string;
  programId: string;
  indikatorProgramId: string;
  kegiatanId: string;
  indikatorKegiatanId: string;
  subkegiatanId: string;
  indikatorSubkegiatanId: string;
  kuaPpas: {
    program: number;
    kegiatan: number;
    subkegiatan: number;
  };
  rapbdPerubahan: {
    program: number | null;
    kegiatan: number | null;
    subkegiatan: number | null;
  };
  catatanOperator: string;
  catatanVerifikator?: string;
  sumberDana?: string;
  pelaksanaOpd?: string;
  status: BudgetStatus;
  createdBy: string;
  createdAt: string;
  updatedAt: string;
  verifiedBy?: string;
  verifiedAt?: string;
  /** Last time the entry was submitted (Diajukan). */
  submittedAt?: string;
  /** Verifier who opened the review of the current submission. */
  reviewStartedBy?: string;
  reviewStartedAt?: string;
  /** Present when loaded through GET /budget-entries/{id}. */
  details?: BudgetEntryDetail[];
  createdById?: string;
}

export interface ImportHistoryRecord {
  id: string;
  fileName: string;
  uploadedBy: string;
  uploadedAt: string;
  totalRows: number;
  validRows: number;
  invalidRows: number;
  status: 'Pratinjau' | 'Selesai' | 'Gagal' | 'Dibatalkan' | 'Sebagian';
}

export type ActivityCategory = 'modifikasi' | 'import' | 'verifikasi' | 'sistem';

export interface ActivityLog {
  id: string;
  timestamp: string;
  userName: string;
  userRole: UserRole;
  action: string;
  module: string;
  detail: string;
  severity: 'info' | 'success' | 'warning' | 'danger';
  category?: ActivityCategory;
  recordId?: string;
  recordLabel?: string;
  targetRoute?: ActiveRoute;
}

export interface AppNotification {
  id: string;
  title: string;
  message: string;
  timestamp: string;
  read: boolean;
  targetRoute?: ActiveRoute;
  recordId?: string;
  recordNumber?: number;
  statusChange?: BudgetStatus;
  actorName?: string;
  type: 'info' | 'warning' | 'success' | 'danger';
}

export interface SubmissionPeriod {
  id: string;
  tahap: string;
  mulai: string;
  selesai: string;
  status: 'Dibuka' | 'Akan Datang' | 'Ditutup';
  keterangan: string;
}
