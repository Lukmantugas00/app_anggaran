export function formatRupiah(value: number | null | undefined, withPrefix = true): string {
  if (value === null || value === undefined || Number.isNaN(value)) {
    return '-';
  }
  const isNegative = value < 0;
  const abs = Math.abs(Math.round(value));
  const formatted = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
  }).format(abs);
  if (!withPrefix) {
    return isNegative ? `-${formatted}` : formatted;
  }
  return isNegative ? `-Rp ${formatted}` : `Rp ${formatted}`;
}

export function formatRupiahCompact(value: number): string {
  const abs = Math.abs(value);
  const sign = value < 0 ? '-' : '';
  if (abs >= 1_000_000_000_000) {
    return `${sign}Rp ${(abs / 1_000_000_000_000).toFixed(2).replace('.', ',')} T`;
  }
  if (abs >= 1_000_000_000) {
    return `${sign}Rp ${(abs / 1_000_000_000).toFixed(2).replace('.', ',')} M`;
  }
  if (abs >= 1_000_000) {
    return `${sign}Rp ${(abs / 1_000_000).toFixed(1).replace('.', ',')} Jt`;
  }
  return formatRupiah(value);
}

export function parseRupiahInput(raw: string): number | null {
  const cleaned = raw.replace(/[^\d]/g, '');
  if (!cleaned) return null;
  const parsed = Number.parseInt(cleaned, 10);
  return Number.isNaN(parsed) ? null : parsed;
}

export function calculateDiffAndPct(
  kua: number,
  perubahan: number | null
): { diff: number | null; pct: number | null } {
  if (perubahan === null || perubahan === undefined) {
    return { diff: null, pct: null };
  }
  const diff = perubahan - kua;
  if (kua === 0) {
    return { diff, pct: perubahan > 0 ? 100 : 0 };
  }
  const pct = (diff / kua) * 100;
  return { diff, pct };
}

export function formatPercentage(pct: number | null): string {
  if (pct === null || Number.isNaN(pct)) return '-';
  const sign = pct > 0 ? '+' : '';
  return `${sign}${pct.toFixed(2).replace('.', ',')}%`;
}

export function formatDateTimeID(iso: string): string {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return iso;
  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}
