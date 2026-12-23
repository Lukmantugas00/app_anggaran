import { describe, expect, it } from 'vitest';
import { calculateDiffAndPct, formatPercentage, formatRupiah, parseRupiahInput } from './format';

// Intl output uses a regular space between "Rp" and the number in this formatter.
describe('formatRupiah', () => {
  it('formats with Indonesian thousand separators', () => {
    expect(formatRupiah(315000000)).toBe('Rp 315.000.000');
    expect(formatRupiah(0)).toBe('Rp 0');
    expect(formatRupiah(-25000)).toBe('-Rp 25.000');
    expect(formatRupiah(1500, false)).toBe('1.500');
  });

  it('shows a dash for empty values', () => {
    expect(formatRupiah(null)).toBe('-');
    expect(formatRupiah(undefined)).toBe('-');
    expect(formatRupiah(Number.NaN)).toBe('-');
  });
});

describe('parseRupiahInput', () => {
  it('keeps digits only', () => {
    expect(parseRupiahInput('Rp 1.250.000')).toBe(1250000);
    expect(parseRupiahInput('abc')).toBeNull();
    expect(parseRupiahInput('')).toBeNull();
  });
});

describe('calculateDiffAndPct', () => {
  it('computes difference and percentage', () => {
    expect(calculateDiffAndPct(600000000, 625000000)).toEqual({ diff: 25000000, pct: (25000000 / 600000000) * 100 });
    expect(formatPercentage(calculateDiffAndPct(600000000, 625000000).pct)).toBe('+4,17%');
  });

  it('handles a zero KUA PPAS and a missing RAPBD value', () => {
    expect(calculateDiffAndPct(0, 100)).toEqual({ diff: 100, pct: 100 });
    expect(calculateDiffAndPct(100, null)).toEqual({ diff: null, pct: null });
    expect(formatPercentage(null)).toBe('-');
  });
});
