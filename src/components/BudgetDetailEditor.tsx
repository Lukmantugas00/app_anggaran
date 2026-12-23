import React from 'react';
import { ListPlus, Trash2 } from 'lucide-react';
import { CurrencyInput } from './ui/CurrencyInput';
import { calcJumlah, sumJumlah } from '../lib/budgetCalc';
import { formatRupiah } from '../utils/format';

export interface DetailRow {
  /** Local key for React lists (not sent to the server). */
  key: string;
  uraian: string;
  volume: string;
  satuan: string;
  hargaSatuan: number | null;
  keterangan: string;
}

let rowCounter = 0;
export const newDetailRow = (satuan = ''): DetailRow => ({
  key: `row-${Date.now()}-${(rowCounter += 1)}`,
  uraian: '',
  volume: '',
  satuan,
  hargaSatuan: null,
  keterangan: '',
});

interface BudgetDetailEditorProps {
  rows: DetailRow[];
  onChange: (rows: DetailRow[]) => void;
  /** Keys like "details.0.volume" or "details" for the whole table. */
  errors: Record<string, string>;
  defaultSatuan?: string;
  disabled?: boolean;
}

/**
 * Rincian anggaran editor. Jumlah per baris and the total are a preview only;
 * the server recalculates them on save and its result is what gets stored.
 */
export function BudgetDetailEditor({ rows, onChange, errors, defaultSatuan = '', disabled = false }: BudgetDetailEditorProps) {
  const total = sumJumlah(rows);

  const update = (key: string, patch: Partial<DetailRow>) =>
    onChange(rows.map((r) => (r.key === key ? { ...r, ...patch } : r)));

  const remove = (key: string) => onChange(rows.filter((r) => r.key !== key));

  const cellInput =
    'w-full rounded-md border bg-white px-2.5 py-1.5 text-xs text-slate-900 focus:outline-none focus:ring-2 disabled:bg-slate-100';
  const ok = 'border-slate-300 focus:border-blue-600 focus:ring-blue-100';
  const bad = 'border-red-400 focus:border-red-500 focus:ring-red-200';

  return (
    <div className="space-y-2">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 className="text-sm font-bold text-slate-900">Rincian Anggaran</h3>
        </div>
        <button
          type="button"
          onClick={() => onChange([...rows, newDetailRow(defaultSatuan)])}
          disabled={disabled || rows.length >= 200}
          className="inline-flex items-center gap-1.5 rounded-md border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-800 hover:bg-blue-100 disabled:opacity-50 whitespace-nowrap"
        >
          <ListPlus className="h-3.5 w-3.5" />
          <span>Tambah Baris</span>
        </button>
      </div>

      {errors.details && (
        <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">{errors.details}</p>
      )}

      <div className="gov-scrollbar overflow-x-auto rounded-lg border border-slate-200">
        <table className="w-full min-w-[920px] border-collapse text-left text-xs">
          <thead>
            <tr className="border-b border-slate-200 bg-slate-50 text-slate-600">
              <th className="w-10 px-3 py-2.5 font-semibold">No.</th>
              <th className="px-3 py-2.5 font-semibold">Uraian *</th>
              <th className="w-24 px-3 py-2.5 font-semibold">Volume *</th>
              <th className="w-28 px-3 py-2.5 font-semibold">Satuan *</th>
              <th className="w-44 px-3 py-2.5 font-semibold">Harga Satuan (Rp) *</th>
              <th className="w-40 px-3 py-2.5 text-right font-semibold">Jumlah (Rp)</th>
              <th className="w-48 px-3 py-2.5 font-semibold">Keterangan (opsional)</th>
              <th className="w-12 px-3 py-2.5" />
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {rows.length === 0 && (
              <tr>
                <td colSpan={8} className="px-4 py-6 text-center text-xs text-slate-500">
                  Belum ada rincian. Klik <span className="font-semibold">Tambah Baris</span>.
                </td>
              </tr>
            )}
            {rows.map((row, idx) => {
              const err = (field: string) => errors[`details.${idx}.${field}`];
              const jumlah = calcJumlah(row.volume, row.hargaSatuan);
              return (
                <tr key={row.key} className="align-top">
                  <td className="px-3 py-2 font-tabular text-slate-500">{idx + 1}</td>
                  <td className="px-3 py-2">
                    <input
                      type="text"
                      aria-label={`Uraian baris ${idx + 1}`}
                      value={row.uraian}
                      disabled={disabled}
                      onChange={(e) => update(row.key, { uraian: e.target.value })}
                      placeholder="Contoh: Rehabilitasi ruang kelas"
                      className={`${cellInput} ${err('uraian') ? bad : ok}`}
                    />
                    {err('uraian') && <p className="mt-1 text-[11px] text-red-600">{err('uraian')}</p>}
                  </td>
                  <td className="px-3 py-2">
                    <input
                      type="text"
                      inputMode="decimal"
                      aria-label={`Volume baris ${idx + 1}`}
                      value={row.volume}
                      disabled={disabled}
                      onChange={(e) => update(row.key, { volume: e.target.value })}
                      placeholder="0"
                      className={`${cellInput} font-tabular text-right ${err('volume') ? bad : ok}`}
                    />
                    {err('volume') && <p className="mt-1 text-[11px] text-red-600">{err('volume')}</p>}
                  </td>
                  <td className="px-3 py-2">
                    <input
                      type="text"
                      aria-label={`Satuan baris ${idx + 1}`}
                      value={row.satuan}
                      disabled={disabled}
                      onChange={(e) => update(row.key, { satuan: e.target.value })}
                      placeholder="Unit"
                      className={`${cellInput} ${err('satuan') ? bad : ok}`}
                    />
                    {err('satuan') && <p className="mt-1 text-[11px] text-red-600">{err('satuan')}</p>}
                  </td>
                  <td className="px-3 py-2">
                    <CurrencyInput
                      id={`harga-${row.key}`}
                      value={row.hargaSatuan}
                      onChange={(v) => update(row.key, { hargaSatuan: v })}
                      error={err('hargaSatuan')}
                      disabled={disabled}
                    />
                  </td>
                  <td className="px-3 py-2 pt-3.5 text-right font-tabular font-semibold text-slate-900 whitespace-nowrap">
                    {jumlah === null ? <span className="text-slate-400">-</span> : formatRupiah(jumlah)}
                  </td>
                  <td className="px-3 py-2">
                    <input
                      type="text"
                      aria-label={`Keterangan baris ${idx + 1}`}
                      value={row.keterangan}
                      disabled={disabled}
                      onChange={(e) => update(row.key, { keterangan: e.target.value })}
                      placeholder=""
                      className={`${cellInput} ${ok}`}
                    />
                  </td>
                  <td className="px-3 py-2 text-right">
                    <button
                      type="button"
                      onClick={() => remove(row.key)}
                      disabled={disabled}
                      title="Hapus baris"
                      aria-label={`Hapus baris ${idx + 1}`}
                      className="rounded border border-slate-200 p-1.5 text-red-600 hover:bg-red-50 disabled:opacity-40"
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </button>
                  </td>
                </tr>
              );
            })}
          </tbody>
          <tfoot>
            <tr className="border-t-2 border-slate-300 bg-blue-50/60 font-bold text-slate-900">
              <td colSpan={5} className="px-3 py-2.5 text-right">
                Total Rincian
              </td>
              <td className="px-3 py-2.5 text-right font-tabular text-blue-900 whitespace-nowrap">
                {total === null ? '-' : formatRupiah(total)}
              </td>
              <td colSpan={2} />
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  );
}
