/**
 * Preview of the rincian amounts shown while typing. The backend recalculates every
 * value on save and is the source of truth; this mirrors its rule exactly:
 *   jumlah = volume × harga satuan, rounded half-up to whole Rupiah,
 * using integer (BigInt) arithmetic so no floating-point error can creep in.
 */

/** Same limit as the backend (Rp 999 triliun). */
export const MAX_RUPIAH = 999_999_999_999_999;

const VOLUME_PATTERN = /^\d{1,13}(\.\d{1,2})?$/;

/** Accepts "2,5" or "2.5"; returns the normalised string or null when invalid. */
export function normaliseVolume(raw: string): string | null {
  const value = raw.trim().replace(',', '.');
  if (!VOLUME_PATTERN.test(value)) return null;
  if (/^0+(\.0+)?$/.test(value)) return null;
  return value;
}

/** Volume in hundredths as BigInt, e.g. "2.5" → 250n. */
function volumeHundredths(volume: string): bigint {
  const [whole, fraction = ''] = volume.split('.');
  return BigInt(whole) * 100n + BigInt((fraction + '00').slice(0, 2));
}

/**
 * Jumlah for one row, or null while volume/harga are not valid yet.
 */
export function calcJumlah(volumeRaw: string, hargaSatuan: number | null): number | null {
  const volume = normaliseVolume(volumeRaw);
  if (volume === null || hargaSatuan === null || !Number.isInteger(hargaSatuan) || hargaSatuan < 0) {
    return null;
  }
  const product = volumeHundredths(volume) * BigInt(hargaSatuan);
  const rounded = (product + 50n) / 100n;
  return Number(rounded);
}

export interface DetailRowInput {
  volume: string;
  hargaSatuan: number | null;
}

/** Total of all valid rows (null when there is no valid row). */
export function sumJumlah(rows: DetailRowInput[]): number | null {
  let total = 0n;
  let counted = 0;
  for (const row of rows) {
    const jumlah = calcJumlah(row.volume, row.hargaSatuan);
    if (jumlah !== null) {
      total += BigInt(jumlah);
      counted += 1;
    }
  }
  return counted === 0 ? null : Number(total);
}

/** Field-level problems for one row (keys match the form's error map). */
export function validateDetailRow(row: {
  uraian: string;
  volume: string;
  satuan: string;
  hargaSatuan: number | null;
}): Partial<Record<'uraian' | 'volume' | 'satuan' | 'hargaSatuan', string>> {
  const errors: Partial<Record<'uraian' | 'volume' | 'satuan' | 'hargaSatuan', string>> = {};
  if (!row.uraian.trim()) errors.uraian = 'Uraian wajib diisi.';
  if (normaliseVolume(row.volume) === null) {
    errors.volume = 'Volume harus angka > 0, maksimal 2 desimal.';
  }
  if (!row.satuan.trim()) errors.satuan = 'Satuan wajib diisi.';
  if (row.hargaSatuan === null || row.hargaSatuan < 0) {
    errors.hargaSatuan = 'Harga satuan wajib diisi (≥ 0).';
  } else {
    const jumlah = calcJumlah(row.volume, row.hargaSatuan);
    if (jumlah !== null && jumlah > MAX_RUPIAH) errors.hargaSatuan = 'Jumlah melebihi batas Rp 999 triliun.';
  }
  return errors;
}
