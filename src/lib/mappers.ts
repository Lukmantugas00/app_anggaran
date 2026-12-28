/**
 * Converts Laravel API payloads (snake_case, numeric ids) into the frontend's
 * existing camelCase types (string ids), and back for request bodies.
 * Keeping the frontend types unchanged lets every page keep its current UI.
 */
import {
  ActiveRoute,
  ActivityCategory,
  ActivityLog,
  AppConfig,
  AppNotification,
  BudgetEntry,
  BudgetEntryDetail,
  BudgetStatus,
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

const str = (value: unknown): string => (value === null || value === undefined ? '' : String(value));
const optStr = (value: unknown): string | undefined =>
  value === null || value === undefined || value === '' ? undefined : String(value);
const toNum = (value: unknown): number => {
  const n = Number(value);
  return Number.isFinite(n) ? n : 0;
};
const toNullableNum = (value: unknown): number | null =>
  value === null || value === undefined || value === '' ? null : toNum(value);
const toIdOrNull = (value: string | undefined | null): number | null =>
  value ? Number(value) : null;
const dateOnly = (value: unknown): string => str(value).slice(0, 10);

/** A relation serialized by Laravel may replace the foreign-key attribute (e.g. `created_by`). */
const relationName = (value: unknown): string => {
  if (value && typeof value === 'object') return str((value as Json).name);
  return str(value);
};

export const DEFAULT_CONFIG: AppConfig = {
  appName: 'RAPBD/RKA Perubahan',
  appSubtitle: 'Sistem Informasi Prioritas Pembangunan dan Perubahan Anggaran Daerah',
  instansiName: '',
  fiscalYear: String(new Date().getFullYear()),
  opdEnabled: true,
  budgetAggregationRule: 'terpisah_konfirmasi',
  requireChangeNoteOnDiff: true,
  autoSaveDraft: true,
};

export function mapSettings(data: Json): AppConfig {
  return {
    appName: str(data.app_name) || DEFAULT_CONFIG.appName,
    appSubtitle: str(data.app_subtitle) || DEFAULT_CONFIG.appSubtitle,
    instansiName: str(data.instansi_name),
    fiscalYear: str(data.fiscal_year) || DEFAULT_CONFIG.fiscalYear,
    opdEnabled: data.opd_enabled !== false,
    budgetAggregationRule:
      data.budget_aggregation_rule === 'subkegiatan_saja' ? 'subkegiatan_saja' : 'terpisah_konfirmasi',
    requireChangeNoteOnDiff: data.require_change_note_on_diff !== false,
    autoSaveDraft: data.auto_save_draft !== false,
  };
}

export function toSettingsPayload(patch: Partial<AppConfig>): Json {
  const map: Record<keyof AppConfig, string> = {
    appName: 'app_name',
    appSubtitle: 'app_subtitle',
    instansiName: 'instansi_name',
    fiscalYear: 'fiscal_year',
    opdEnabled: 'opd_enabled',
    budgetAggregationRule: 'budget_aggregation_rule',
    requireChangeNoteOnDiff: 'require_change_note_on_diff',
    autoSaveDraft: 'auto_save_draft',
  };
  const body: Json = {};
  (Object.keys(patch) as (keyof AppConfig)[]).forEach((key) => {
    body[map[key]] = patch[key];
  });
  return body;
}

export function mapUser(u: Json): UserAccount {
  const role = (u.role && typeof u.role === 'object' ? u.role.id : u.role_id) as UserRole;
  return {
    id: str(u.id),
    name: str(u.name),
    username: str(u.username),
    email: str(u.email),
    nip: str(u.nip),
    role,
    opdId: optStr(u.opd?.id ?? u.opd_id),
    opdName: optStr(u.opd?.nama),
    status: u.status === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
    lastLogin: str(u.last_login_at),
  };
}

export const mapTahun = (t: Json): TahunAnggaranItem => ({
  id: str(t.id),
  tahun: str(t.tahun),
  keterangan: str(t.keterangan),
  status: t.status === 'Arsip' ? 'Arsip' : 'Aktif',
});

export const mapOpd = (o: Json): MasterOpdItem => ({
  id: str(o.id),
  kode: str(o.kode),
  nama: str(o.nama),
  singkatan: str(o.singkatan),
  kepalaOpd: str(o.kepala_opd),
  status: o.status === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
});

export const mapPrioritas = (p: Json, parentKey?: string): MasterPrioritasItem => ({
  id: str(p.id),
  kode: str(p.kode),
  nama: str(p.nama),
  deskripsi: str(p.deskripsi),
  tahun: str(p.tahun),
  parentId: parentKey ? optStr(p[parentKey]) : undefined,
  status: p.status === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
});

export const mapProgram = (p: Json): MasterProgramItem => ({
  id: str(p.id),
  kode: str(p.kode),
  nama: str(p.nama),
  urusan: str(p.urusan),
  opdId: optStr(p.opd_id),
  tahun: str(p.tahun),
  status: p.status === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
});

export const mapKegiatan = (k: Json): MasterKegiatanItem => ({
  id: str(k.id),
  kode: str(k.kode),
  nama: str(k.nama),
  programId: str(k.program_id),
  tahun: str(k.tahun),
  status: k.status === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
});

export const mapSubkegiatan = (s: Json): MasterSubkegiatanItem => ({
  id: str(s.id),
  kode: str(s.kode),
  nama: str(s.nama),
  kegiatanId: str(s.kegiatan_id),
  satuanDefault: str(s.satuan_default),
  tahun: str(s.tahun),
  status: s.status === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
});

export const mapIndikator = (i: Json): MasterIndikatorItem => ({
  id: str(i.id),
  kode: str(i.kode),
  tingkat: i.tingkat as MasterIndikatorItem['tingkat'],
  referensiId: str(i.referensi_id),
  nama: str(i.nama),
  target: str(i.target),
  satuan: str(i.satuan),
  tahun: str(i.tahun),
});

export function mapBudgetEntry(e: Json): BudgetEntry {
  return {
    id: str(e.id),
    nomorUrut: toNum(e.nomor_urut),
    tahun: str(e.tahun),
    opdId: str(e.opd_id),
    prioritasNasionalId: str(e.prioritas_nasional_id),
    prioritasProvinsiId: str(e.prioritas_provinsi_id),
    prioritasKabupatenId: str(e.prioritas_kabupaten_id),
    programId: str(e.program_id),
    indikatorProgramId: str(e.indikator_program_id),
    kegiatanId: str(e.kegiatan_id),
    indikatorKegiatanId: str(e.indikator_kegiatan_id),
    subkegiatanId: str(e.subkegiatan_id),
    indikatorSubkegiatanId: str(e.indikator_subkegiatan_id),
    kuaPpas: {
      program: toNum(e.kua_ppas_program),
      kegiatan: toNum(e.kua_ppas_kegiatan),
      subkegiatan: toNum(e.kua_ppas_subkegiatan),
    },
    rapbdPerubahan: {
      program: toNullableNum(e.rapbd_program),
      kegiatan: toNullableNum(e.rapbd_kegiatan),
      subkegiatan: toNullableNum(e.rapbd_subkegiatan),
    },
    catatanOperator: str(e.catatan_operator),
    catatanVerifikator: optStr(e.catatan_verifikator),
    sumberDana: optStr(e.sumber_dana),
    pelaksanaOpd: optStr(e.pelaksana_opd),
    status: e.status as BudgetStatus,
    createdBy: relationName(e.created_by),
    createdAt: str(e.created_at),
    updatedAt: str(e.updated_at),
    verifiedBy: optStr(relationName(e.verified_by)),
    verifiedAt: optStr(e.verified_at),
    submittedAt: optStr(e.submitted_at),
    reviewStartedBy: e.review_started_by && typeof e.review_started_by === 'object' ? optStr(relationName(e.review_started_by)) : undefined,
    reviewStartedAt: optStr(e.review_started_at),
    details: Array.isArray(e.details) ? e.details.map(mapBudgetDetail) : undefined,
    createdById:
      e.created_by && typeof e.created_by === 'object' ? str(e.created_by.id) : optStr(e.created_by),
  };
}

export const mapBudgetDetail = (d: Json): BudgetEntryDetail => ({
  id: str(d.id),
  uraian: str(d.uraian),
  // "2.50" → "2.5", "4.00" → "4" (the server stores DECIMAL(15,2))
  volume: str(d.volume).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, ''),
  satuan: str(d.satuan),
  hargaSatuan: toNullableNum(d.harga_satuan),
  jumlah: toNullableNum(d.jumlah),
  keterangan: str(d.keterangan),
});

export type BudgetEntryInput = Omit<BudgetEntry, 'id' | 'nomorUrut' | 'createdAt' | 'updatedAt' | 'createdBy'> & {
  /** Bagian B typed by name; the server finds or creates the master records. */
  namaBagianB?: Record<
    | 'program_nama' | 'indikator_program_nama' | 'kegiatan_nama' | 'indikator_kegiatan_nama'
    | 'subkegiatan_nama' | 'indikator_subkegiatan_nama',
    string
  >;
};

export function toBudgetPayload(entry: BudgetEntryInput): Json {
  return {
    tahun: entry.tahun,
    opd_id: toIdOrNull(entry.opdId),
    prioritas_nasional_id: toIdOrNull(entry.prioritasNasionalId),
    prioritas_provinsi_id: toIdOrNull(entry.prioritasProvinsiId),
    prioritas_kabupaten_id: toIdOrNull(entry.prioritasKabupatenId),
    program_id: toIdOrNull(entry.programId),
    kegiatan_id: toIdOrNull(entry.kegiatanId),
    subkegiatan_id: toIdOrNull(entry.subkegiatanId),
    indikator_program_id: toIdOrNull(entry.indikatorProgramId),
    indikator_kegiatan_id: toIdOrNull(entry.indikatorKegiatanId),
    indikator_subkegiatan_id: toIdOrNull(entry.indikatorSubkegiatanId),
    ...entry.namaBagianB,
    kua_ppas_program: entry.kuaPpas.program,
    kua_ppas_kegiatan: entry.kuaPpas.kegiatan,
    kua_ppas_subkegiatan: entry.kuaPpas.subkegiatan,
    rapbd_program: entry.rapbdPerubahan.program,
    rapbd_kegiatan: entry.rapbdPerubahan.kegiatan,
    rapbd_subkegiatan: entry.rapbdPerubahan.subkegiatan,
    catatan_operator: entry.catatanOperator || null,
    sumber_dana: entry.sumberDana || null,
    pelaksana_opd: entry.pelaksanaOpd || null,
    // Rincian: the server recalculates jumlah and the Subkegiatan RAPBD total.
    ...(entry.details
      ? {
          details: entry.details.map((d) => ({
            uraian: d.uraian,
            volume: d.volume.trim().replace(',', '.'),
            satuan: d.satuan,
            harga_satuan: d.hargaSatuan,
            keterangan: d.keterangan || null,
          })),
        }
      : {}),
  };
}

/** API field name → InputBudgetPage error key, so backend validation lands on the right field. */
export const BUDGET_FIELD_TO_FORM: Record<string, string> = {
  opd_id: 'opdId',
  prioritas_nasional_id: 'prioritasNasionalId',
  prioritas_provinsi_id: 'prioritasProvinsiId',
  prioritas_kabupaten_id: 'prioritasKabupatenId',
  program_id: 'programId',
  kegiatan_id: 'kegiatanId',
  subkegiatan_id: 'subkegiatanId',
  indikator_program_id: 'indikatorProgramId',
  indikator_kegiatan_id: 'indikatorKegiatanId',
  indikator_subkegiatan_id: 'indikatorSubkegiatanId',
  kua_ppas_program: 'kuaProgram',
  kua_ppas_kegiatan: 'kuaKegiatan',
  kua_ppas_subkegiatan: 'kuaSubkegiatan',
  rapbd_program: 'perProgram',
  rapbd_kegiatan: 'perKegiatan',
  rapbd_subkegiatan: 'perSubkegiatan',
  catatan_operator: 'catatanOperator',
  details: 'details',
};

/** Maps "details.2.harga_satuan" → "details.2.hargaSatuan" for row-level errors. */
export function detailErrorKey(field: string): string | null {
  const match = /^details\.(\d+)\.(uraian|volume|satuan|harga_satuan|keterangan)$/.exec(field);
  if (!match) return null;
  const name = match[2] === 'harga_satuan' ? 'hargaSatuan' : match[2];
  return `details.${match[1]}.${name}`;
}

export const mapActivityLog = (l: Json): ActivityLog => ({
  id: str(l.id),
  timestamp: str(l.timestamp || l.created_at),
  userName: str(l.user_name) || 'Sistem',
  userRole: (str(l.user_role) || 'ADMIN') as UserRole,
  action: str(l.action),
  module: str(l.module),
  detail: str(l.detail),
  severity: (l.severity || 'info') as ActivityLog['severity'],
  category: optStr(l.category) as ActivityCategory | undefined,
  recordId: optStr(l.record_id),
  recordLabel: optStr(l.record_label),
  targetRoute: optStr(l.target_route) as ActiveRoute | undefined,
});

export const mapNotification = (n: Json): AppNotification => ({
  id: str(n.id),
  title: str(n.title),
  message: str(n.message),
  timestamp: str(n.timestamp || n.created_at),
  read: Boolean(n.read_at),
  targetRoute: optStr(n.target_route) as ActiveRoute | undefined,
  recordId: optStr(n.record_id),
  recordNumber: n.record_number === null || n.record_number === undefined ? undefined : toNum(n.record_number),
  statusChange: optStr(n.status_change) as BudgetStatus | undefined,
  actorName: optStr(n.actor_name),
  type: (n.type || 'info') as AppNotification['type'],
});

export const mapPeriod = (p: Json): SubmissionPeriod => ({
  id: str(p.id),
  tahap: str(p.tahap),
  mulai: dateOnly(p.mulai),
  selesai: dateOnly(p.selesai),
  status: p.status as SubmissionPeriod['status'],
  keterangan: str(p.keterangan),
});

export interface DashboardSummary {
  tahun: string | null;
  /** Status the nominal figures follow (default Disetujui). */
  statusScope: string;
  totalOpd: number;
  totalProgram: number;
  totalKegiatan: number;
  totalSubkegiatan: number;
  nominalPerStatus: Record<string, { jumlah: number; kuaSubkegiatan: number; rapbdSubkegiatan: number }>;
  perOpd: { opdId: string; kode: string; singkatan: string; nama: string; jumlah: number; kuaSubkegiatan: number; rapbdSubkegiatan: number }[];
  opdPengusul: number;
  totalEntries: number;
  totalPengajuan: number;
  draft: number;
  menungguVerifikasi: number;
  disetujui: number;
  dikembalikan: number;
  lengkap: number;
  perPrioritasNasional: { prioritasNasionalId: string; kode: string; nama: string; kuaSubkegiatan: number; rapbdSubkegiatan: number }[];
  nominal: {
    kuaPpasProgram: number;
    kuaPpasKegiatan: number;
    kuaPpasSubkegiatan: number;
    rapbdProgram: number;
    rapbdKegiatan: number;
    rapbdSubkegiatan: number;
    selisih: number | null;
    pct: number | null;
  };
}

export const mapDashboardSummary = (d: Json): DashboardSummary => ({
  tahun: optStr(d.tahun) ?? null,
  statusScope: str(d.status_scope) || 'Disetujui',
  totalOpd: toNum(d.total_opd),
  totalProgram: toNum(d.total_program),
  totalKegiatan: toNum(d.total_kegiatan),
  totalSubkegiatan: toNum(d.total_subkegiatan),
  nominalPerStatus: Object.fromEntries(
    Object.entries((d.nominal_per_status ?? {}) as Record<string, Json>).map(([status, v]) => [
      status,
      { jumlah: toNum(v.jumlah), kuaSubkegiatan: toNum(v.kua_ppas_subkegiatan), rapbdSubkegiatan: toNum(v.rapbd_subkegiatan) },
    ])
  ),
  perOpd: (Array.isArray(d.per_opd) ? d.per_opd : []).map((r: Json) => ({
    opdId: str(r.opd_id),
    kode: str(r.kode),
    singkatan: str(r.singkatan),
    nama: str(r.nama),
    jumlah: toNum(r.jumlah),
    kuaSubkegiatan: toNum(r.kua_ppas_subkegiatan),
    rapbdSubkegiatan: toNum(r.rapbd_subkegiatan),
  })),
  opdPengusul: toNum(d.opd_pengusul),
  totalEntries: toNum(d.total_entries),
  totalPengajuan: toNum(d.total_pengajuan),
  draft: toNum(d.draft),
  menungguVerifikasi: toNum(d.menunggu_verifikasi),
  disetujui: toNum(d.disetujui),
  dikembalikan: toNum(d.dikembalikan),
  lengkap: toNum(d.lengkap),
  perPrioritasNasional: (Array.isArray(d.per_prioritas_nasional) ? d.per_prioritas_nasional : []).map((r: Json) => ({
    prioritasNasionalId: str(r.prioritas_nasional_id),
    kode: str(r.kode),
    nama: str(r.nama),
    kuaSubkegiatan: toNum(r.kua_ppas_subkegiatan),
    rapbdSubkegiatan: toNum(r.rapbd_subkegiatan),
  })),
  nominal: {
    kuaPpasProgram: toNum(d.nominal?.kua_ppas_program),
    kuaPpasKegiatan: toNum(d.nominal?.kua_ppas_kegiatan),
    kuaPpasSubkegiatan: toNum(d.nominal?.kua_ppas_subkegiatan),
    rapbdProgram: toNum(d.nominal?.rapbd_program),
    rapbdKegiatan: toNum(d.nominal?.rapbd_kegiatan),
    rapbdSubkegiatan: toNum(d.nominal?.rapbd_subkegiatan),
    selisih: d.nominal?.selisih === null || d.nominal?.selisih === undefined ? null : Number(d.nominal.selisih),
    pct: d.nominal?.pct === null || d.nominal?.pct === undefined ? null : Number(d.nominal.pct),
  },
});
