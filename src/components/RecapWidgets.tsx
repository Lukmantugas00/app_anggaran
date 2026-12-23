import { VERIFICATION_MENU_ENABLED } from '../lib/permissions';
import { isVerificationStatus, statusLabel } from '../lib/status';
import React, { useMemo, useState } from 'react';
import { ChevronDown, ChevronRight, Loader2, RotateCcw } from 'lucide-react';
import { useApp } from '../context/AppContext';
import { fetchBudgetEntry } from '../lib/useBudgetEntriesPage';
import {
  ColumnType,
  HierarchyNode,
  RecapFilters,
  RecapStatus,
  ReportColumn,
  STATUS_KEYS,
  STATUS_OPTIONS,
  StatusSummary,
  emptyFilters,
} from '../lib/recap';
import { BudgetEntryDetail } from '../types/budget';
import { formatDateTimeID, formatPercentage, formatRupiah } from '../utils/format';

const selectCls =
  'h-9 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2.5 text-xs text-slate-800 focus:border-blue-600 focus:outline-none disabled:bg-slate-50 disabled:text-slate-400';

/**
 * Shared filter bar. Options cascade (PN → PP → PK, SKPD → Program → Kegiatan → Subkegiatan);
 * changing a parent clears its children. Tahun is the app-wide fiscal year.
 */
export function RecapFilterBar({
  value,
  onChange,
  hideStatus = false,
}: {
  value: RecapFilters;
  onChange: (next: RecapFilters) => void;
  hideStatus?: boolean;
}) {
  const {
    currentUser,
    config,
    tahunAnggaran,
    setViewFiscalYear,
    opdList,
    prioritasNasional,
    prioritasProvinsi,
    prioritasKabupaten,
    programList,
    kegiatanList,
    subkegiatanList,
  } = useApp();
  const isOperator = currentUser?.role === 'OPERATOR';
  const year = value.tahun;
  const ofYear = <T extends { tahun?: string }>(rows: T[]) => rows.filter((r) => !r.tahun || r.tahun === year);

  const years = useMemo(() => {
    const list = tahunAnggaran.map((t) => t.tahun);
    return Array.from(new Set([...list, config.fiscalYear])).sort().reverse();
  }, [tahunAnggaran, config.fiscalYear]);

  const pps = ofYear(prioritasProvinsi).filter((p) => !value.pnId || !p.parentId || p.parentId === value.pnId);
  const pks = ofYear(prioritasKabupaten).filter((p) => !value.ppId || !p.parentId || p.parentId === value.ppId);
  const opdScope = isOperator ? currentUser?.opdId ?? '' : value.opdId;
  const programs = ofYear(programList).filter((p) => !opdScope || p.opdId === opdScope);
  const kegiatans = ofYear(kegiatanList).filter((k) => (value.programId ? k.programId === value.programId : programs.some((p) => p.id === k.programId)));
  const subs = ofYear(subkegiatanList).filter((s) => (value.kegiatanId ? s.kegiatanId === value.kegiatanId : kegiatans.some((k) => k.id === s.kegiatanId)));

  const set = (patch: Partial<RecapFilters>) => onChange({ ...value, ...patch });
  const active = ['opdId', 'pnId', 'ppId', 'pkId', 'programId', 'kegiatanId', 'subkegiatanId'].some((k) => value[k as keyof RecapFilters]) || value.status !== 'Disetujui';

  return (
    <div className="no-print space-y-2 rounded-lg border border-slate-200 bg-white p-4">
      <div className="grid grid-cols-2 gap-2 md:grid-cols-3 xl:grid-cols-5">
        <label className="text-[11px] font-semibold text-slate-600">
          Tahun Anggaran
          <select
            className={selectCls}
            value={year}
            onChange={(e) => {
              setViewFiscalYear(e.target.value);
              onChange({ ...emptyFilters(e.target.value, value.status) });
            }}
          >
            {years.map((y) => (
              <option key={y} value={y}>
                {y}
              </option>
            ))}
          </select>
        </label>
        {!hideStatus && (
          <label className="text-[11px] font-semibold text-slate-600">
            Status Pengajuan
            <select className={selectCls} value={value.status} onChange={(e) => set({ status: e.target.value as RecapStatus })}>
              {STATUS_OPTIONS.map((o) => (
                <option key={o.value} value={o.value}>
                  {o.label}
                </option>
              ))}
            </select>
          </label>
        )}
        <label className="text-[11px] font-semibold text-slate-600">
          SKPD
          {isOperator ? (
            <select className={selectCls} disabled value="">
              <option value="">{opdList.find((o) => o.id === currentUser?.opdId)?.nama || 'SKPD sendiri'}</option>
            </select>
          ) : (
            <select className={selectCls} value={value.opdId} onChange={(e) => set({ opdId: e.target.value, programId: '', kegiatanId: '', subkegiatanId: '' })}>
              <option value="">Semua SKPD</option>
              {opdList.map((o) => (
                <option key={o.id} value={o.id}>
                  {o.nama}
                </option>
              ))}
            </select>
          )}
        </label>
        <label className="text-[11px] font-semibold text-slate-600">
          Prioritas Nasional
          <select className={selectCls} value={value.pnId} onChange={(e) => set({ pnId: e.target.value, ppId: '', pkId: '' })}>
            <option value="">Semua PN</option>
            {ofYear(prioritasNasional).map((p) => (
              <option key={p.id} value={p.id}>
                {p.kode} · {p.nama}
              </option>
            ))}
          </select>
        </label>
        <label className="text-[11px] font-semibold text-slate-600">
          Prioritas Provinsi
          <select className={selectCls} value={value.ppId} onChange={(e) => set({ ppId: e.target.value, pkId: '' })}>
            <option value="">Semua PP</option>
            {pps.map((p) => (
              <option key={p.id} value={p.id}>
                {p.kode} · {p.nama}
              </option>
            ))}
          </select>
        </label>
        <label className="text-[11px] font-semibold text-slate-600">
          Prioritas Kabupaten
          <select className={selectCls} value={value.pkId} onChange={(e) => set({ pkId: e.target.value })}>
            <option value="">Semua PK</option>
            {pks.map((p) => (
              <option key={p.id} value={p.id}>
                {p.kode} · {p.nama}
              </option>
            ))}
          </select>
        </label>
        <label className="text-[11px] font-semibold text-slate-600">
          Program
          <select className={selectCls} value={value.programId} onChange={(e) => set({ programId: e.target.value, kegiatanId: '', subkegiatanId: '' })}>
            <option value="">Semua Program</option>
            {programs.map((p) => (
              <option key={p.id} value={p.id}>
                {p.kode} · {p.nama}
              </option>
            ))}
          </select>
        </label>
        <label className="text-[11px] font-semibold text-slate-600">
          Kegiatan
          <select className={selectCls} value={value.kegiatanId} onChange={(e) => set({ kegiatanId: e.target.value, subkegiatanId: '' })}>
            <option value="">Semua Kegiatan</option>
            {kegiatans.map((k) => (
              <option key={k.id} value={k.id}>
                {k.kode} · {k.nama}
              </option>
            ))}
          </select>
        </label>
        <label className="text-[11px] font-semibold text-slate-600">
          Subkegiatan
          <select className={selectCls} value={value.subkegiatanId} onChange={(e) => set({ subkegiatanId: e.target.value })}>
            <option value="">Semua Subkegiatan</option>
            {subs.map((s) => (
              <option key={s.id} value={s.id}>
                {s.kode} · {s.nama}
              </option>
            ))}
          </select>
        </label>
        <div className="flex items-end">
          <button
            type="button"
            disabled={!active}
            onClick={() => onChange(emptyFilters(year))}
            className="inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40"
          >
            <RotateCcw className="h-3.5 w-3.5" /> Reset Filter
          </button>
        </div>
      </div>
    </div>
  );
}

/** Four labelled per-status figures; the selected status is highlighted, never merged. */
export function StatusSummaryStrip({ summary, active }: { summary: StatusSummary | undefined; active: RecapStatus }) {
  const tone: Record<string, string> = {
    Draft: 'border-amber-200 text-amber-800',
    Diajukan: 'border-blue-200 text-blue-800',
    Dikembalikan: 'border-red-200 text-red-700',
    Disetujui: 'border-emerald-200 text-emerald-700',
  };
  const included = (s: string) => active === 'semua' || active === s || (active === 'non_draft' && s !== 'Draft');
  return (
    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
      {STATUS_KEYS.map((s) => {
        const v = summary?.[s];
        // Tanpa verifikasi, kartu ini hanya tampil bila masih ada data lama berstatus tersebut.
        if (!VERIFICATION_MENU_ENABLED && isVerificationStatus(s) && !v?.jumlah) return null;
        return (
          <div key={s} className={`rounded-lg border bg-white px-4 py-3 ${tone[s]} ${included(s) ? 'ring-2 ring-offset-1 ring-blue-200' : 'opacity-80'}`}>
            <p className="flex items-center justify-between text-[11px] font-semibold">
              <span>Total {statusLabel(s)}</span>
              <span className="font-tabular">{v?.jumlah ?? 0} usulan</span>
            </p>
            <p className="mt-1 font-tabular text-base font-bold text-slate-900">{formatRupiah(v?.rapbd_perubahan ?? 0)}</p>
            <p className="font-tabular text-[11px] text-slate-500">KUA PPAS {formatRupiah(v?.kua_ppas ?? 0)}</p>
            {included(s) && <p className="mt-0.5 text-[10px] font-semibold text-blue-700">Termasuk angka utama</p>}
          </div>
        );
      })}
    </div>
  );
}

export function formatCell(value: unknown, type: ColumnType): string {
  if (value === null || value === undefined || value === '') return type === 'text' ? '' : '-';
  switch (type) {
    case 'rupiah':
      return formatRupiah(Number(value));
    case 'pct':
      return formatPercentage(Number(value));
    case 'int':
      return Number(value).toLocaleString('id-ID');
    case 'number':
      return Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    case 'date':
      return formatDateTimeID(String(value));
    default:
      return String(value);
  }
}

/** A share of a total (distribution) has no direction, so it is shown without a +/- sign. */
function formatShare(value: unknown): string {
  if (value === null || value === undefined || value === '') return '-';
  return `${Number(value).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`;
}

/** Renders a server report (columns, rows, totals) exactly as received. */
export function ReportTable({
  columns,
  rows,
  totals,
  totalsLabel,
  offset = 0,
}: {
  columns: ReportColumn[];
  rows: Record<string, any>[];
  totals?: Record<string, unknown>;
  totalsLabel?: string;
  offset?: number;
}) {
  const right = (t: ColumnType) => t === 'rupiah' || t === 'pct' || t === 'int' || t === 'number';
  return (
    <div className="gov-scrollbar overflow-x-auto">
      <table className="w-full min-w-[860px] border-collapse text-left text-xs">
        <thead>
          <tr className="border-b border-slate-200 bg-slate-50 text-slate-700">
            {columns.map((c) => (
              <th key={c.key} className={`px-3 py-2.5 font-semibold ${right(c.type) ? 'text-right' : ''}`}>
                {c.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {rows.map((r, i) => (
            <tr key={`${offset}-${i}`} className={r.depth === 0 ? 'bg-slate-50 font-semibold' : r.depth === 1 ? 'font-medium' : 'hover:bg-slate-50/70'}>
              {columns.map((c) => {
                const v = c.key === 'no' && r.no === undefined ? offset + i + 1 : r[c.key];
                const negative = (c.key === 'selisih' || c.key === 'pct') && Number(v) < 0;
                const positive = (c.key === 'selisih' || c.key === 'pct') && Number(v) > 0;
                return (
                  <td
                    key={c.key}
                    className={`px-3 py-2 align-top whitespace-pre-line ${right(c.type) ? 'whitespace-nowrap text-right font-tabular' : ''} ${negative ? 'text-red-700' : positive ? 'text-emerald-700' : 'text-slate-800'} ${c.key === 'nama' && r.depth ? 'whitespace-pre' : ''}`}
                  >
                    {c.key === 'distribusi_pct' ? formatShare(v) : formatCell(v, c.type)}
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
        {totals && (
          <tfoot>
            <tr className="border-t-2 border-slate-300 bg-slate-100 font-bold text-slate-900">
              {columns.map((c, i) => (
                <td key={c.key} className={`px-3 py-2.5 ${right(c.type) ? 'whitespace-nowrap text-right font-tabular' : ''}`}>
                  {i === 0 ? totalsLabel ?? 'TOTAL' : !(c.key in totals) ? '' : c.key === 'distribusi_pct' ? formatShare(totals[c.key]) : formatCell(totals[c.key], c.type)}
                </td>
              ))}
            </tr>
          </tfoot>
        )}
      </table>
    </div>
  );
}

/** Expandable Program → Kegiatan → Subkegiatan → usulan → rincian tree. */
export function HierarchyTree({ nodes }: { nodes: HierarchyNode[] }) {
  const [open, setOpen] = useState<Record<string, boolean>>({});
  const [rincian, setRincian] = useState<Record<number, BudgetEntryDetail[] | 'loading' | string>>({});
  const toggle = (key: string) => setOpen((o) => ({ ...o, [key]: !o[key] }));

  const loadRincian = async (id: number) => {
    if (rincian[id] && rincian[id] !== 'loading' && typeof rincian[id] !== 'string') {
      setRincian((r) => {
        const next = { ...r };
        delete next[id];
        return next;
      });
      return;
    }
    setRincian((r) => ({ ...r, [id]: 'loading' }));
    try {
      const entry = await fetchBudgetEntry(String(id));
      setRincian((r) => ({ ...r, [id]: entry.details ?? [] }));
    } catch {
      setRincian((r) => ({ ...r, [id]: 'Rincian gagal dimuat.' }));
    }
  };

  const money = (n: HierarchyNode | { kua_ppas: number; rapbd_perubahan: number; selisih: number | null; pct: number | null }) => (
    <>
      <td className="whitespace-nowrap px-3 py-2 text-right font-tabular">{formatRupiah(n.kua_ppas)}</td>
      <td className="whitespace-nowrap px-3 py-2 text-right font-tabular font-semibold text-[#1D4ED8]">{formatRupiah(n.rapbd_perubahan)}</td>
      <td className={`whitespace-nowrap px-3 py-2 text-right font-tabular ${(n.selisih ?? 0) < 0 ? 'text-red-700' : (n.selisih ?? 0) > 0 ? 'text-emerald-700' : ''}`}>
        {n.selisih === null ? '-' : formatRupiah(n.selisih)}
      </td>
      <td className="whitespace-nowrap px-3 py-2 text-right font-tabular">{formatPercentage(n.pct)}</td>
    </>
  );

  const renderNode = (node: HierarchyNode, depth: number, path: string): React.ReactNode[] => {
    const key = `${path}/${node.tingkat}-${node.id}`;
    const isOpen = open[key] ?? depth === 0;
    const hasKids = (node.children?.length ?? 0) > 0 || (node.usulan?.length ?? 0) > 0;
    const out: React.ReactNode[] = [
      <tr key={key} className={depth === 0 ? 'bg-slate-50 font-semibold' : depth === 1 ? 'font-medium' : ''}>
        <td className="px-3 py-2" style={{ paddingLeft: `${12 + depth * 18}px` }}>
          <button type="button" onClick={() => hasKids && toggle(key)} className="inline-flex items-start gap-1 text-left" aria-expanded={isOpen}>
            {hasKids ? isOpen ? <ChevronDown className="mt-0.5 h-3.5 w-3.5 shrink-0" /> : <ChevronRight className="mt-0.5 h-3.5 w-3.5 shrink-0" /> : <span className="w-3.5" />}
            <span>
              <span className="mr-1 rounded bg-slate-200 px-1 py-px text-[10px] font-semibold text-slate-700">{node.tingkat}</span>
              <span className="font-tabular text-blue-800">{node.kode}</span> {node.nama}
              {node.indikator.length > 0 && <span className="block text-[11px] font-normal text-slate-500">Indikator: {node.indikator.join('; ')}</span>}
              {!node.konsisten && <span className="block text-[11px] font-semibold text-amber-700">Pagu berbeda antar-usulan; dipakai nilai tertinggi.</span>}
            </span>
          </button>
        </td>
        <td className="px-3 py-2 text-right font-tabular">{node.jumlah_usulan}</td>
        {money(node)}
      </tr>,
    ];
    if (isOpen) {
      node.children?.forEach((c) => out.push(...renderNode(c, depth + 1, key)));
      node.usulan?.forEach((u) => {
        const r = rincian[u.id];
        out.push(
          <tr key={`${key}/u${u.id}`} className="text-slate-700">
            <td className="px-3 py-1.5" style={{ paddingLeft: `${30 + (depth + 1) * 18}px` }}>
              Usulan #{u.nomor_urut} · {u.opd} · <span className="font-semibold">{statusLabel(u.status)}</span> ·{' '}
              <button type="button" onClick={() => void loadRincian(u.id)} className="font-semibold text-[#1D4ED8] hover:underline">
            {r && r !== 'loading' && typeof r !== 'string' ? 'Sembunyikan' : 'Lihat'} {u.jumlah_rincian} rincian usulan
              </button>
            </td>
            <td className="px-3 py-1.5 text-right font-tabular">1</td>
            {money(u)}
          </tr>
        );
        if (r === 'loading') {
          out.push(
            <tr key={`${key}/u${u.id}/l`}>
              <td colSpan={6} className="px-3 py-1.5 text-[11px] text-slate-500" style={{ paddingLeft: `${48 + (depth + 1) * 18}px` }}>
                <Loader2 className="mr-1 inline h-3 w-3 animate-spin" /> Memuat rincian…
              </td>
            </tr>
          );
        } else if (typeof r === 'string') {
          out.push(
            <tr key={`${key}/u${u.id}/e`}>
              <td colSpan={6} className="px-3 py-1.5 text-[11px] text-red-700" style={{ paddingLeft: `${48 + (depth + 1) * 18}px` }}>
                {r}
              </td>
            </tr>
          );
        } else if (r) {
          r.forEach((d, i) =>
            out.push(
              <tr key={`${key}/u${u.id}/d${i}`} className="text-[11px] text-slate-600">
                <td className="px-3 py-1" style={{ paddingLeft: `${48 + (depth + 1) * 18}px` }}>
                  {i + 1}. {d.uraian} · {d.volume} {d.satuan} × {formatRupiah(d.hargaSatuan)}
                </td>
                <td />
                <td />
                <td className="whitespace-nowrap px-3 py-1 text-right font-tabular">{formatRupiah(d.jumlah)}</td>
                <td colSpan={2} />
              </tr>
            )
          );
        }
      });
    }
    return out;
  };

  return (
    <div className="gov-scrollbar overflow-x-auto">
      <table className="w-full min-w-[900px] border-collapse text-left text-xs">
        <thead>
          <tr className="border-b border-slate-200 bg-slate-50 text-slate-700">
            <th className="px-3 py-2.5 font-semibold">Program / Kegiatan / Sub Kegiatan / Usulan</th>
            <th className="px-3 py-2.5 text-right font-semibold">Usulan</th>
            <th className="px-3 py-2.5 text-right font-semibold">KUA PPAS</th>
            <th className="px-3 py-2.5 text-right font-semibold">RAPBD Perubahan</th>
            <th className="px-3 py-2.5 text-right font-semibold">Selisih</th>
            <th className="px-3 py-2.5 text-right font-semibold">Perubahan</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">{nodes.flatMap((n) => renderNode(n, 0, ''))}</tbody>
      </table>
    </div>
  );
}