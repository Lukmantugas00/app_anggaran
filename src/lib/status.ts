import { VERIFICATION_MENU_ENABLED } from './permissions';

/**
 * Label status di layar. Selama verifikasi dimatikan, "Disetujui" adalah hasil
 * Simpan Final sehingga ditampilkan sebagai "Final". Nilai di server tidak berubah.
 */
export function statusLabel(status: string): string {
  if (status === 'Disetujui' && !VERIFICATION_MENU_ENABLED) return 'Final';
  if (status === 'Diajukan') return 'Menunggu Verifikasi';
  return status;
}

/** Status yang hanya muncul lewat alur verifikasi. */
export function isVerificationStatus(status: string): boolean {
  return status === 'Diajukan' || status === 'Dikembalikan';
}
