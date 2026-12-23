# 05 · Role & Permission Audit

Diuji dua lapis: **backend** (24 endpoint × 4 role lewat HTTP dengan token asli, `Fase7AuditTest::test_role_permission_matrix_over_the_api`, 0 pelanggaran) dan **frontend** (login tiap role di browser, menu, URL langsung).

| Role | Kemampuan yang diuji | Backend | Browser | Status |
|---|---|---|---|---|
| ADMIN | Login, dashboard admin, master data (CRUD), pengguna (CRUD/nonaktif), periode (tambah/ubah/tutup/hapus), log, rekap & laporan seluruh OPD | allowed; input anggaran → 403 | Semua halaman memuat; `data-input` dialihkan | PASS |
| OPERATOR | Login, dashboard OPD, input, draft, ajukan, status, import, rekap/laporan OPD sendiri | tulis usulan hanya OPD sendiri; IDOR → 403/404 | Menu Input/Draft/Import/Riwayat; Rekap OPD hanya 1 baris (DISDIKBUD); Laporan terkunci OPD sendiri; master/pengguna/verif-menunggu dialihkan | PASS |
| VERIFIKATOR | Login, antrean, detail, mulai periksa, kembalikan (catatan wajib), setujui, riwayat | verify/start-review hanya role ini; keputusan ganda 409 | Menu Daftar Data + Verifikasi; modal berisi rincian, cek integritas, riwayat; data-input & log dialihkan | PASS |
| PIMPINAN | Login, dashboard, rekap, laporan, log (read-only), tanpa perubahan data | semua tulis → 403 | Menu Daftar Data, Rekap, Laporan, Pengaturan › Log; Daftar Data tanpa tombol ubah/hapus/ajukan | PASS (A-1 diperbaiki) |

**A-1 (sedang, UX), DIPERBAIKI 2026-12-07:** halaman Pengaturan menampilkan tab Pengguna, Periode Pengisian, dan Konfigurasi kepada Pimpinan. Kalau diklik, muncul halaman error. Akses data tetap aman karena backend menolak dan rute dijaga, tetapi tombol yang tidak berfungsi ini membingungkan. Berkas: `src/pages/SettingsPage.tsx`.
