# 02 · Frontend Audit

Metode: pengujian nyata di browser (Chromium bawaan) pada `http://localhost/App_anggaran` dengan 4 akun uji, ditambah telaah kode. Pemeriksaan otomatis: `tsc --noEmit` PASS, Vitest **18/18 PASS** (setelah perbaikan), build produksi PASS (bundle 1,03 MB / 307 kB gzip).

## Halaman & komponen

| Fitur | Langkah | Diharapkan | Aktual | Status | Bukti / File |
|---|---|---|---|---|---|
| Login | Isi username/password benar dan salah | Benar: masuk; salah: pesan error | Masuk ke dashboard sesuai peran; password salah ditolak (422) | PASS | `LoginPage.tsx`, browser |
| Logout | Klik tombol Logout | Token terhapus, kembali ke login | Token hilang dari localStorage, form login tampil | PASS | browser (3 role) |
| Sesi kedaluwarsa | Buka aplikasi dengan token > 8 jam | Kembali ke login + pesan | "Sesi Anda telah berakhir" | PASS | browser |
| Dashboard (4 role) | Buka sebagai tiap role | Judul & data sesuai peran | "Dashboard Administrator/Operator OPD/Verifikator TAPD/Pimpinan 2026", angka dari API | PASS | `DashboardPage.tsx` |
| Sidebar per role | Login tiap role | Menu sesuai permission | Admin: semua kecuali input; Operator: Input, Draft, Import, Riwayat; Verifikator: Daftar Data, Verifikasi; Pimpinan: Daftar Data, Rekap, Laporan, Log | PASS | `Layout.tsx`, `permissions.ts` |
| Navigasi URL terlarang | Buka `?route=` milik peran lain | Dialihkan | Operator → master/pengguna/verif-menunggu dialihkan; Verifikator → data-input/log dialihkan | PASS | `App.tsx` |
| **Tab Pengaturan (Pimpinan)** | Pimpinan buka Log Aktivitas, klik tab "Pengguna" | Tab tak berwenang tidak tampil | Tab Pengguna, Periode, Konfigurasi **tampil**; diklik → halaman error "Halaman ini tidak tersedia untuk peran Anda" | **PASS setelah perbaikan** (awal: FAIL A-1) | `SettingsPage.tsx` (`subTabs` tidak difilter permission) |
| Form input anggaran | Operator klik "Lanjut ke Bagian B" dengan form kosong | Pesan wajib isi | "Prioritas Nasional wajib dipilih.", dsb. | PASS | `InputBudgetPage.tsx` |
| Form periode (tambah) | Admin isi form kosong/duplikat/tanggal terbalik | Ditolak dengan pesan | 4 pesan validasi sesuai | PASS | `SettingsPage.tsx` |
| Tabel + pagination + search + sort | Rekap OPD: cari, urutkan, pindah halaman | Server-side, total konsisten | PASS (FASE 6–7) | PASS | `RecapitulationPage.tsx` |
| Filter gabungan + Reset | Rekap/Laporan | Angka menyempit; reset kembali | PASS | PASS | `RecapWidgets.tsx` |
| Modal detail verifikasi | Verifikator buka Detail | Rincian, cek integritas, riwayat | Ketiganya tampil; tombol keputusan tidak tampil untuk data Disetujui | PASS | `VerificationPage.tsx` |
| Grafik | Dashboard | Bar per PN, donat status, bar per OPD | Tampil (Chart.js) | PASS | `ChartCanvas.tsx` |
| Notifikasi | Klik ikon lonceng | Panel muncul | "Pusat Notifikasi · 0 notifikasi" (Pimpinan) | PASS | `Layout.tsx` |
| Laporan | Pilih jenis, filter, pratinjau | Data dari server | PASS; Operator terkunci ke OPD sendiri | PASS | `ReportsPage.tsx` |
| Responsif | 375 px & 768 px | Tanpa scroll horizontal halaman | PASS (diperbaiki FASE 7) | PASS | FASE 7 |
| Console browser | Seluruh sesi | Tanpa error JS | Hanya 401 setelah logout (wajar) | PASS | `read_console_messages` |
| Data statis | Cari impor `mockData` | Tidak ada | `src/data/mockData.ts` (647 baris) **tidak diimpor di mana pun**, jadi tidak berdampak ke tampilan | PASS (dead code, A-5) | `src/data/mockData.ts` |

## Rekomendasi

1. ~~A-1~~ **Selesai**: `subTabs` disaring dengan `canAccessRoute`; Pimpinan hanya melihat Log Aktivitas.
2. **A-5**: hapus `src/data/mockData.ts` (tidak dipakai). Perlu persetujuan karena menghapus berkas.
3. Opsional: *code-splitting* per halaman untuk mengecilkan bundle.
