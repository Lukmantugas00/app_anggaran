import { describe, expect, it } from 'vitest';
import { MAX_RUPIAH, calcJumlah, normaliseVolume, sumJumlah, validateDetailRow } from './budgetCalc';

describe('normaliseVolume', () => {
  it('accepts integers and up to two decimals, with comma or dot', () => {
    expect(normaliseVolume('4')).toBe('4');
    expect(normaliseVolume('2,5')).toBe('2.5');
    expect(normaliseVolume(' 0.25 ')).toBe('0.25');
  });

  it('rejects zero, negatives, three decimals and text', () => {
    expect(normaliseVolume('0')).toBeNull();
    expect(normaliseVolume('0.00')).toBeNull();
    expect(normaliseVolume('-2')).toBeNull();
    expect(normaliseVolume('1.234')).toBeNull();
    expect(normaliseVolume('abc')).toBeNull();
    expect(normaliseVolume('')).toBeNull();
  });
});

describe('calcJumlah (mirrors the backend: volume × harga, rounded half-up)', () => {
  it('multiplies volume by harga satuan', () => {
    expect(calcJumlah('4', 75_000_000)).toBe(300_000_000);
  });

  it('rounds half-up to whole Rupiah, like the server', () => {
    expect(calcJumlah('2.5', 1_000_001)).toBe(2_500_003); // 2.500.002,5
    expect(calcJumlah('0.1', 3)).toBe(0); // 0,3
    expect(calcJumlah('0.5', 1)).toBe(1); // 0,5
  });

  it('has no floating point error', () => {
    // 0.1 × 3 in floats is 0.30000000000000004; 1.15 × 100 is 114.99999999999999
    expect(calcJumlah('0.1', 30)).toBe(3);
    expect(calcJumlah('1.15', 100)).toBe(115);
    expect(calcJumlah('3', 333_333_333_333)).toBe(999_999_999_999);
  });

  it('returns null while the row is incomplete or invalid', () => {
    expect(calcJumlah('', 1000)).toBeNull();
    expect(calcJumlah('2', null)).toBeNull();
    expect(calcJumlah('2', -1)).toBeNull();
    expect(calcJumlah('1.234', 1000)).toBeNull();
  });
});

describe('sumJumlah', () => {
  it('adds only valid rows', () => {
    expect(
      sumJumlah([
        { volume: '4', hargaSatuan: 75_000_000 },
        { volume: '1', hargaSatuan: 15_000_000 },
        { volume: '', hargaSatuan: 999 },
      ])
    ).toBe(315_000_000);
  });

  it('is null when no row is valid yet', () => {
    expect(sumJumlah([])).toBeNull();
    expect(sumJumlah([{ volume: '', hargaSatuan: null }])).toBeNull();
  });
});

describe('validateDetailRow', () => {
  it('reports every missing or invalid field', () => {
    expect(validateDetailRow({ uraian: '', volume: '0', satuan: ' ', hargaSatuan: null })).toEqual({
      uraian: 'Uraian wajib diisi.',
      volume: 'Volume harus angka > 0, maksimal 2 desimal.',
      satuan: 'Satuan wajib diisi.',
      hargaSatuan: 'Harga satuan wajib diisi (≥ 0).',
    });
  });

  it('accepts a complete row and flags amounts above the limit', () => {
    expect(validateDetailRow({ uraian: 'A', volume: '2', satuan: 'Unit', hargaSatuan: 100 })).toEqual({});
    expect(validateDetailRow({ uraian: 'A', volume: '9999999', satuan: 'Unit', hargaSatuan: 999_999_999_999 }).hargaSatuan).toBe(
      'Jumlah melebihi batas Rp 999 triliun.'
    );
    expect(MAX_RUPIAH).toBe(999_999_999_999_999);
  });
});
