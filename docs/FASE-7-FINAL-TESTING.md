# FASE 7 · Final Testing

Tanggal: 2026-12-03 · Laravel 13.44.1 / PHP 8.5.12 · React 19 + Vite 8 · MySQL 8.0.30 (Laragon) · Node 26 · Composer 2.11

Status legenda: **PASS** = berfungsi dan sudah diuji · **FAIL** = tidak berfungsi · **PARTIAL** = baru sebagian · **NOT TESTED** = belum diuji · **BLOCKED** = tidak dapat diuji karena ketergantungan.

Aturan selama pengujian:
- Pengujian yang mengubah data hanya berjalan di database testing (SQLite in-memory, `phpunit.xml`).
- MySQL hanya dibaca. Pengecualiannya pencatatan log aktivitas saat login/ekspor dan indeks FASE 6.
- Tidak ada `migrate:fresh`, `db:wipe`, maupun DELETE/TRUNCATE massal.

---

## 1. Checklist & status fitur

| # | Fitur | Status | Bukti |
|---|---|---|---|
| 1 | Login (username/email, case-insensitive) | PASS | `Fase7AuditTest::test_login_variants…`, browser |
| 2 | Login password salah / identitas tidak terdaftar (mis. NIP) | PASS | Pesan sama (tidak membocorkan keberadaan akun) |
| 3 | Login dengan NIP sebagai identitas | NOT TESTED (tidak ada di rancangan) | Login memakai username/email; kolom `nip` hanya data profil |
| 4 | Akun nonaktif ditolak; menonaktifkan akun mencabut token | PASS | `test_inactive_account…` |
| 5 | Logout mencabut token | PASS | `test_logout…` |
| 6 | Token kedaluwarsa (8 jam) | PASS (diperbaiki di FASE 7) | `test_logout…`, sesi browser lama otomatis keluar |
| 7 | Akses API tanpa token / token palsu → 401 JSON | PASS (diperbaiki di FASE 7) | `test_protected_api…` |
| 8 | Rate limit login (5/menit) | PASS | `test_login_is_rate_limited` |
| 9 | Matriks role 24 endpoint × 4 role lewat API | PASS | `test_role_permission_matrix…` |
| 10 | Admin: kelola user & master data, lihat semua OPD | PASS | Matriks + alur bisnis + browser |
| 11 | Operator: hanya OPD sendiri (IDOR) | PASS | `test_operator_cannot_reach…`, `RecapReportingTest` |
| 12 | Verifikator: antrean, periksa, kembalikan, setujui | PASS | `VerificationWorkflowTest` (10), alur bisnis |
| 13 | Pimpinan: dashboard, rekap, laporan, read-only | PASS | Matriks (semua tulis → 403) |
| 14 | Alur bisnis lengkap (13 langkah) | PASS | `test_complete_business_flow…` |
| 15 | Input anggaran, rincian, kalkulasi server (half-up) | PASS | `BudgetInputSubmissionTest` (15), uji mass-assignment |
| 16 | Simpan draft, ajukan, cegah pengajuan ganda (409) | PASS | FASE 4 + alur bisnis |
| 17 | Edit sesuai status (terkunci saat Diajukan/Disetujui) | PASS | Alur bisnis (422) |
| 18 | Import Excel: valid, format salah, kosong, header hilang, data salah, duplikat, rollback, riwayat | PASS | `ExcelImportTest` (19) |
| 19 | Import data besar (2.000 baris maksimum) | PASS | `test_import_preview_of_the_maximum_2000_rows` (6,1 dtk) |
| 20 | Verifikasi: alasan wajib, riwayat, notifikasi, blokir integritas | PASS | `VerificationWorkflowTest` |
| 21 | Dashboard (angka = database) | PASS | Browser vs SQL, `RecapReportingTest` |
| 22 | Rekap OPD, prioritas, Program, Kegiatan, Subkegiatan, hierarki, perbandingan | PASS | `RecapReportingTest` (14) |
| 23 | Filter gabungan & pagination | PASS | `RecapReportingTest` |
| 24 | Tanpa double counting / tanpa data hilang | PASS | Dataset dengan total diketahui + 1.000 usulan |
| 25 | Ekspor Excel (angka = pratinjau) | PASS | `test_excel_export_matches_preview`, 11 varian di browser |
| 26 | Ekspor PDF (header berulang, nomor halaman) | PASS | `test_pdf_export…`, PDF 90 baris |
| 27 | Audit log (append-only) | PASS | Model menolak update/delete; alur bisnis memeriksa riwayat |
| 28 | Notifikasi milik sendiri | PASS | IDOR test |
| 29 | Pengaturan, periode pengajuan, role matrix | PASS | `RoleRestApiTest`, browser |
| 30 | Responsif desktop / tablet / mobile | PASS (diperbaiki di FASE 7) | Browser 375 px dan 768 px |
| 31 | Backup database | PASS | Dump mysqldump 31 tabel, lengkap |
| 32 | Restore database | NOT TESTED | Perlu persetujuan; prosedur ada di Deployment Guide §7 |
| 33 | UAT oleh pengguna sebenarnya | NOT TESTED | Skenario tersedia di `FASE-7-USER-ACCEPTANCE-TEST.md` |
| 34 | Deployment ke server produksi | BLOCKED | Server, domain, dan kredensial produksi belum diberikan; tidak boleh tanpa persetujuan |

---

## 2. Hasil test otomatis

| Suite | Test | Hasil |
|---|---|---|
| Backend PHPUnit (SQLite terpisah) | **112 test, 887 assertion** | **PASS** |
| ├ `Fase7AuditTest` (baru) | 13 | PASS |
| ├ `RecapReportingTest` | 14 | PASS |
| ├ `ExcelImportTest` | 19 | PASS |
| ├ `IntegrationApiTest` | 17 | PASS |
| ├ `BudgetInputSubmissionTest` | 15 | PASS |
| ├ `VerificationWorkflowTest` | 10 | PASS |
| ├ `ReportApiTest`, `RoleRestApiTest`, `RolePermissionSeederTest`, `BudgetEntryApiTest`, contoh | 24 | PASS |
| Frontend Vitest | 15 | PASS |
| TypeScript `tsc --noEmit` (lint) | | PASS |
| Production build `npm run build:laravel` | | PASS (peringatan: bundle 1,03 MB / 307 kB gzip) |
| `php artisan route:list` | 92 route API | PASS |
| Migrasi di database testing | dijalankan setiap test | PASS |
| `laravel.log` sejak 2026-12-02 | 0 error | PASS |
| `composer audit` | 0 advisory | PASS |
| `npm audit --omit=dev` | 1 high (`xlsx`) | PARTIAL, lihat Security Audit F-6 |

Tidak ada test yang gagal dan tidak ada test yang dihapus.

---

## 3. Bug yang ditemukan di FASE 7

| ID | Bug | Tingkat | Status |
|---|---|---|---|
| B-1 | Token login tidak pernah kedaluwarsa (`sanctum.expiration = null`) | Sedang | **Diperbaiki**: 480 menit (`SANCTUM_EXPIRATION`) |
| B-2 | Request API tanpa login dan tanpa header `Accept` → 500 "Route [login] not defined" (stack trace terlihat saat debug aktif) | Sedang | **Diperbaiki**: `redirectGuestsTo` → JSON 401 |
| B-3 | Mobile 375 px: filter "Aktivitas Terbaru" di dashboard admin melebar sehingga halaman bisa digeser horizontal | Rendah | **Diperbaiki**: `flex-wrap` |
| B-4 | `index.html` tanpa `Cache-Control`; setelah deploy browser bisa memuat versi lama yang merujuk bundel yang sudah dihapus (halaman kosong) | Sedang | **Diperbaiki** di `public/.htaccess` dan alias Laragon (perlu *Reload Apache*) |
| B-5 | Konfirmasi import milik operator lain menjawab 403 (bukan 404) | Info | Diterima; tidak ada data yang bocor |

Bug yang belum diperbaiki: tidak ada bug fungsional yang terbuka. Isu minor dan rekomendasi ada di §6.

---

## 4. Performance audit

### Waktu respons API di MySQL lewat Apache (median 3 percobaan)

| Endpoint | Waktu | Ukuran |
|---|---|---|
| `/me`, `/settings`, `/notifications` | 59–72 ms | <1 KB |
| `/dashboard/summary` | 88 ms | 1,2 KB |
| `/budget-entries?per_page=10` | 69 ms | 3,1 KB |
| `/master/indikators?per_page=100` | 58 ms | 9 KB |
| `/recap/opd`, `/recap/hierarki`, `/reports/preview` | 52–74 ms | 1,6–3,8 KB |
| `/activity-logs?per_page=20` | 59 ms | 12,6 KB |
| Ekspor Excel | 174 ms | 7,7 KB |
| Ekspor PDF | 804 ms | 27 KB |

### Volume (database testing)

| Skenario | Hasil |
|---|---|
| 1.000 usulan + 1.000 rincian: rekap OPD, dashboard, prioritas, rincian | 0,01–0,02 dtk; total tepat |
| Hierarki 1.000 usulan | 0,16 dtk |
| Excel 1.000 baris | 3,2 dtk |
| Pratinjau import 2.000 baris (batas) | 6,1 dtk; data tidak tersimpan sebelum konfirmasi |
| PDF 90 baris (7 halaman) | ~1 dtk |
| N+1: jumlah query tidak bertambah dari 3 ke 48 usulan pada 7 endpoint | PASS (≤ 16 query) |

Optimasi yang sudah ada: agregasi di SQL, eager loading, pagination server, indeks `(tahun, status, opd_id)` dan `(tahun, opd_id, subkegiatan_id)`, cursor untuk rincian, serta batas PDF 3.000 baris.

Catatan: bundle frontend 1,03 MB (307 kB gzip) dalam satu chunk. Ukuran ini wajar untuk intranet; *code-splitting* direkomendasikan.

---

## 5. UI/UX audit (browser)

| Pemeriksaan | Hasil |
|---|---|
| 22 halaman utama dibuka sebagai Admin (master, data, import, verifikasi, rekap, laporan, pengaturan) | PASS: semua memuat judul dan konten; Admin yang membuka `data-input` dialihkan ke dashboard (input khusus Operator) |
| Loading, empty, dan error state | PASS: tersedia di halaman daftar, rekap, laporan, import |
| Console JavaScript | PASS: tidak ada error JS (hanya 401 dari token lama dan 422 dari uji password salah, keduanya disengaja) |
| Responsif mobile 375 px | PASS setelah B-3 (tabel lebar tetap di wadah scroll) |
| Responsif tablet 768 px | PASS |
| Sesi kedaluwarsa | PASS: kembali ke login dengan pesan "Sesi Anda telah berakhir" |
| Tombol tanpa fungsi | Tidak ditemukan pada halaman yang diperiksa |

---

## 6. Isu minor yang tersisa (bukan blocker)

1. Nama aplikasi masih placeholder "[ NAMA APLIKASI ]" (Pengaturan › Konfigurasi), dan `APP_NAME=Laravel` di `.env`. Isi sebelum produksi.
2. Logo instansi belum tersedia; kop PDF memakai teks.
3. `xlsx` (SheetJS) punya advisory high (ReDoS/prototype pollution saat membaca). Pustaka ini hanya dipakai untuk menulis ekspor Daftar Data, jadi risikonya rendah. Rekomendasi: pindahkan ke ekspor server.
4. Kebijakan password minimal 6 karakter. Rekomendasi: 8+ karakter (perlu keputusan).
5. Belum ada rate limit umum untuk seluruh API (yang sudah ada: login, import, ekspor).
6. 12 token lama di `personal_access_tokens` sudah tidak berlaku karena kedaluwarsa. Pembersihan rutin dengan `sanctum:prune-expired` perlu persetujuan.
7. Restore database dan UAT pengguna belum dilakukan.
8. Alias Apache lokal sudah diperbarui; **Reload Apache di Laragon** diperlukan agar header cache aktif secara lokal.

## 7. Kesimpulan

**READY WITH MINOR ISSUES.**

Semua fitur utama FASE 1–6 sudah diuji dan berfungsi:
- login dan role;
- alur pengajuan dan verifikasi;
- input dan import;
- rekap dengan angka yang benar;
- ekspor Excel dan PDF.

Tidak ada masalah keamanan kritis yang terbuka. Database konsisten dan build produksi berhasil.

Sebelum go-live, lakukan langkah wajib di `FASE-7-DEPLOYMENT-GUIDE.md` (`APP_DEBUG=false`, nama aplikasi, uji restore) dan UAT pengguna.
