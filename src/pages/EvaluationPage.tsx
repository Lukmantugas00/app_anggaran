import React, { useEffect, useState } from 'react';
import * as XLSX from 'xlsx';
import { useApp } from '../context/AppContext';
import { api, errorMessage } from '../lib/api';
import { formatRupiah } from '../utils/format';

type Level = 'nasional' | 'provinsi' | 'kabupaten';

interface Priority {
  id: number;
  kode: string;
  nama: string;
  pagu_aplikasi: number;
  pagu_isian: number | null;
}

interface Stage {
  uraian: string;
  batas: string | null;
  nomor: string | null;
  tanggal: string | null;
  status: string | null;
}

interface Evaluation {
  daerah: string | null;
  total_belanja: number | null;
  prioritas: Record<Level, Priority[]>;
  kesesuaian: Record<string, number | null>;
  tahapan: Stage[];
}

const LEVELS: { id: Level; label: string }[] = [
  { id: 'nasional', label: 'Prioritas Nasional' },
  { id: 'provinsi', label: 'Prioritas Provinsi' },
  { id: 'kabupaten', label: 'Prioritas Kabupaten' },
];
const DOCUMENTS = [
  { id: 'rkpd', label: 'RKPD' },
  { id: 'kua', label: 'KUA-PPAS' },
  { id: 'rapbd', label: 'R.APBD' },
];
const MEASURES = [
  { id: 'program', label: 'Jumlah Program' },
  { id: 'kegiatan', label: 'Jumlah Kegiatan' },
  { id: 'subkegiatan', label: 'Jumlah Sub Kegiatan' },
  { id: 'pagu', label: 'Jumlah Alokasi Anggaran (Rp)' },
];
const TABS = ['Prioritas', 'Kesesuaian Program', 'Tahapan dan Jadwal'] as const;

const cell = 'border-b border-slate-100 px-3 py-2 align-top';
const input = 'w-full rounded-md border border-slate-300 px-2 py-1 text-xs disabled:border-transparent disabled:bg-transparent';

/** Empty input means "not filled", not zero. */
const toNumber = (value: string): number | null => (value === '' ? null : Math.max(0, Math.trunc(Number(value))));

export function EvaluationPage() {
  const { config, currentUser } = useApp();
  const tahun = config.fiscalYear;
  const canEdit = currentUser?.role === 'ADMIN';

  const [data, setData] = useState<Evaluation | null>(null);
  const [tab, setTab] = useState<(typeof TABS)[number]>('Prioritas');
  const [message, setMessage] = useState<{ ok: boolean; text: string } | null>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    let current = true;
    setData(null);
    setMessage(null);
    api
      .get<{ data: Evaluation }>('/evaluation', { tahun })
      .then((res) => current && setData(res.data))
      .catch((err) => current && setMessage({ ok: false, text: errorMessage(err, 'Data evaluasi gagal dimuat.') }));
    return () => {
      current = false;
    };
  }, [tahun]);

  const paguOf = (p: Priority) => p.pagu_isian ?? p.pagu_aplikasi;
  const ratio = (value: number) =>
    data?.total_belanja ? `${((value / data.total_belanja) * 100).toLocaleString('id-ID', { maximumFractionDigits: 2 })}%` : '-';

  const patch = (next: Partial<Evaluation>) => setData((prev) => (prev ? { ...prev, ...next } : prev));
  const patchPriority = (level: Level, id: number, pagu: number | null) =>
    data &&
    patch({ prioritas: { ...data.prioritas, [level]: data.prioritas[level].map((p) => (p.id === id ? { ...p, pagu_isian: pagu } : p)) } });
  const patchStage = (index: number, next: Partial<Stage>) =>
    data && patch({ tahapan: data.tahapan.map((s, i) => (i === index ? { ...s, ...next } : s)) });

  const save = async () => {
    if (!data || saving) return;
    setSaving(true);
    setMessage(null);
    try {
      const pagu: Record<string, number> = {};
      LEVELS.forEach(({ id }) =>
        data.prioritas[id].forEach((p) => {
          if (p.pagu_isian !== null) pagu[`${id}:${p.id}`] = p.pagu_isian;
        })
      );
      const res = await api.put<{ data: Evaluation }>('/evaluation', {
        tahun,
        daerah: data.daerah,
        total_belanja: data.total_belanja,
        pagu_prioritas: pagu,
        kesesuaian: data.kesesuaian,
        tahapan: data.tahapan,
      });
      setData(res.data);
      setMessage({ ok: true, text: 'Evaluasi APBD tersimpan.' });
    } catch (err) {
      setMessage({ ok: false, text: errorMessage(err, 'Evaluasi gagal disimpan.') });
    } finally {
      setSaving(false);
    }
  };

  const exportExcel = () => {
    if (!data) return;
    const book = XLSX.utils.book_new();
    const add = (name: string, rows: (string | number | null)[][]) =>
      XLSX.utils.book_append_sheet(book, XLSX.utils.aoa_to_sheet(rows), name);

    LEVELS.forEach(({ id, label }) => {
      const total = data.prioritas[id].reduce((sum, p) => sum + paguOf(p), 0);
      add(label, [
        [`${label.toUpperCase()} TA ${tahun}`],
        ['No', label, 'Pagu Anggaran (Rp)', 'Rasio terhadap Belanja Daerah'],
        ...data.prioritas[id].map((p, i) => [i + 1, p.nama, paguOf(p), ratio(paguOf(p))]),
        ['', 'Jumlah Alokasi Anggaran dalam APBD', total, ratio(total)],
        ['', 'Total Belanja Daerah', data.total_belanja, ''],
      ]);
    });
    add('Kesesuaian Program', [
      [`KESESUAIAN PROGRAM, KEGIATAN DAN SUB KEGIATAN TA ${tahun}`],
      ['Keterangan', ...DOCUMENTS.map((d) => d.label)],
      ...MEASURES.map((m) => [m.label, ...DOCUMENTS.map((d) => data.kesesuaian[`${d.id}_${m.id}`] ?? null)]),
    ]);
    add('Tahapan dan Jadwal', [
      [`TAHAPAN DAN JADWAL PROSES PENYUSUNAN APBD TA ${tahun}`],
      ['No', 'Uraian', 'Batas Waktu', 'Nomor', 'Tanggal', 'Status'],
      ...data.tahapan.map((s, i) => [i + 1, s.uraian, s.batas, s.nomor, s.tanggal, s.status]),
    ]);
    XLSX.writeFile(book, `Evaluasi_APBD_TA_${tahun}.xlsx`);
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">Evaluasi APBD {tahun}</h1>
          <p className="mt-1 text-xs text-slate-500">Ganti tahun di pojok atas untuk melihat tahun lain.</p>
        </div>
        <div className="flex gap-2">
          <button type="button" onClick={exportExcel} disabled={!data} className="rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 disabled:opacity-60">
            Export Excel
          </button>
          {canEdit && (
            <button type="button" onClick={() => void save()} disabled={!data || saving} className="rounded-md bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white disabled:opacity-60">
              {saving ? 'Menyimpan...' : 'Simpan'}
            </button>
          )}
        </div>
      </div>

      {message && (
        <p role="status" className={`rounded border px-3 py-2 text-xs ${message.ok ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-700'}`}>
          {message.text}
        </p>
      )}

      <div role="tablist" className="flex flex-wrap gap-1 rounded-lg bg-slate-100 p-1">
        {TABS.map((t) => (
          <button key={t} type="button" role="tab" aria-selected={tab === t} onClick={() => setTab(t)} className={`rounded-md px-3 py-1.5 text-xs font-semibold ${tab === t ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'}`}>
            {t}
          </button>
        ))}
      </div>

      {!data && !message && <p className="text-xs text-slate-500">Memuat...</p>}

      {data && tab === 'Prioritas' && (
        <div className="space-y-4">
          <label className="block max-w-xs text-xs font-semibold text-slate-700">
            Total Belanja Daerah (Rp)
            <input type="number" min={0} disabled={!canEdit} value={data.total_belanja ?? ''} onChange={(e) => patch({ total_belanja: toNumber(e.target.value) })} className={`${input} mt-1`} />
            <span className="font-normal text-slate-500">{data.total_belanja === null ? 'Belum diisi' : formatRupiah(data.total_belanja)}</span>
          </label>
          {LEVELS.map(({ id, label }) => {
            const total = data.prioritas[id].reduce((sum, p) => sum + paguOf(p), 0);
            return (
              <section key={id} className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                <h2 className="px-3 pt-3 text-sm font-bold text-slate-900">{label}</h2>
                <table className="w-full min-w-[640px] text-left text-xs">
                  <thead>
                    <tr className="text-slate-500">
                      <th className={cell}>No</th>
                      <th className={cell}>Uraian</th>
                      <th className={`${cell} w-48`}>Pagu Anggaran (Rp)</th>
                      <th className={`${cell} w-24 text-right`}>Rasio</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.prioritas[id].map((p, i) => (
                      <tr key={p.id}>
                        <td className={cell}>{i + 1}</td>
                        <td className={cell}>{p.nama}</td>
                        <td className={cell}>
                          <input type="number" min={0} disabled={!canEdit} aria-label={`Pagu ${p.kode}`} placeholder={String(p.pagu_aplikasi)} value={p.pagu_isian ?? ''} onChange={(e) => patchPriority(id, p.id, toNumber(e.target.value))} className={input} />
                          <span className="text-[11px] text-slate-500">{formatRupiah(paguOf(p))}</span>
                        </td>
                        <td className={`${cell} text-right`}>{ratio(paguOf(p))}</td>
                      </tr>
                    ))}
                    <tr className="font-bold">
                      <td className={cell} />
                      <td className={cell}>Jumlah Alokasi Anggaran dalam APBD</td>
                      <td className={cell}>{formatRupiah(total)}</td>
                      <td className={`${cell} text-right`}>{ratio(total)}</td>
                    </tr>
                  </tbody>
                </table>
                {data.prioritas[id].length === 0 && <p className="p-3 text-xs text-slate-500">Belum ada prioritas untuk tahun {tahun}.</p>}
              </section>
            );
          })}
          <p className="text-[11px] text-slate-500">Pagu yang dikosongkan dihitung dari data usulan di aplikasi.</p>
        </div>
      )}

      {data && tab === 'Kesesuaian Program' && (
        <div className="space-y-2">
          <p className="text-[11px] text-slate-500">KUA-PPAS dan R.APBD mengikuti data usulan yang disetujui. RKPD diisi manual.</p>
          <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table className="w-full min-w-[640px] text-left text-xs">
              <thead>
                <tr className="text-slate-500">
                  <th className={cell}>Keterangan</th>
                  {DOCUMENTS.map((d) => (
                    <th key={d.id} className={cell}>{d.label}{d.id !== 'rkpd' ? <span className="ml-1 font-normal text-slate-400">(otomatis)</span> : ''}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {MEASURES.map((m) => (
                  <tr key={m.id}>
                    <td className={`${cell} font-semibold`}>{m.label}</td>
                    {DOCUMENTS.map((d) => {
                      const key = `${d.id}_${m.id}`;
                      const auto = d.id !== 'rkpd';
                      const val = data.kesesuaian[key] ?? '';
                      return (
                        <td key={d.id} className={cell}>
                          {auto ? (
                            <span className="block px-2 py-1 text-xs text-slate-800">{val === '' ? '-' : m.id === 'pagu' ? formatRupiah(Number(val)) : Number(val).toLocaleString('id-ID')}</span>
                          ) : (
                            <input type="number" min={0} disabled={!canEdit} aria-label={`${m.label} ${d.label}`} value={val} onChange={(e) => patch({ kesesuaian: { ...data.kesesuaian, [key]: toNumber(e.target.value) } })} className={input} />
                          )}
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {data && tab === 'Tahapan dan Jadwal' && (
        <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
          <table className="w-full min-w-[820px] text-left text-xs">
            <thead>
              <tr className="text-slate-500">
                <th className={cell}>No</th>
                <th className={cell}>Uraian</th>
                <th className={`${cell} w-44`}>Nomor</th>
                <th className={`${cell} w-36`}>Tanggal</th>
                <th className={`${cell} w-40`}>Status</th>
              </tr>
            </thead>
            <tbody>
              {data.tahapan.map((s, i) => (
                <tr key={i}>
                  <td className={cell}>{i + 1}</td>
                  <td className={cell}>
                    {s.uraian}
                    {s.batas && <span className="block text-[11px] text-slate-500">{s.batas}</span>}
                  </td>
                  <td className={cell}>
                    <input disabled={!canEdit} aria-label={`Nomor tahap ${i + 1}`} value={s.nomor ?? ''} onChange={(e) => patchStage(i, { nomor: e.target.value || null })} className={input} />
                  </td>
                  <td className={cell}>
                    <input type="date" disabled={!canEdit} aria-label={`Tanggal tahap ${i + 1}`} value={s.tanggal ?? ''} onChange={(e) => patchStage(i, { tanggal: e.target.value || null })} className={input} />
                  </td>
                  <td className={cell}>
                    <select disabled={!canEdit} aria-label={`Status tahap ${i + 1}`} value={s.status ?? ''} onChange={(e) => patchStage(i, { status: e.target.value || null })} className={input}>
                      <option value="">Belum diisi</option>
                      <option>Sesuai</option>
                      <option>Tidak Sesuai</option>
                    </select>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {data.tahapan.length === 0 && <p className="p-3 text-xs text-slate-500">Belum ada tahapan untuk tahun {tahun}.</p>}
        </div>
      )}
    </div>
  );
}
