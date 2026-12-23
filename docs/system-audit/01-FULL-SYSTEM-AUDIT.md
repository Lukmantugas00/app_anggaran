# 01 · Full System Audit: RAPBD/RKA Perubahan 2026

Tanggal audit: 2026-12-07. Sifat audit tahap ini: **read-only** (laporan awal, belum ada perbaikan).

## Lingkungan & aturan uji

| Item | Nilai |
|---|---|
| Backend | Laravel 13.44.1, PHP 8.5.12, Sanctum (Bearer), dompdf 3.1.2, PhpSpreadsheet 5.12 |
| Frontend | React 19 + Vite 8 + TypeScript, Tailwind, Chart.js |
| Database aplikasi | MySQL 8.0.30 (Laragon), skema `rapbd_rka_perubahan`. **Hanya dibaca**: query `information_schema`, `COUNT`, dan GET API. |
| Database testing | SQLite in-memory (`phpunit.xml`), dibuat ulang setiap test. Semua uji yang menulis data berjalan di sini. |
| Browser | Panel browser bawaan (Chromium) di `http://localhost/App_anggaran`, login memakai 4 akun uji lokal |
| Build | `vite build` ke folder sementara di luar proyek; `backend/public` tidak diubah |
| Tidak dilakukan | `migrate:fresh`, `db:wipe`, DELETE/TRUNCATE, pengubahan data anggaran di MySQL, uji eksploitasi destruktif |

Efek samping yang tak terhindarkan di MySQL: login dan logout keempat akun uji menambah baris di `activity_logs` dan `personal_access_tokens` (perilaku normal aplikasi).

## Dokumentasi yang ditemukan

`AUDIT_REPORT.md` dan `IMPLEMENTATION_PLAN.md` (FASE 1–3), `FASE-4…`, `FASE-5…`, `FASE-6…`, serta 5 dokumen `FASE-7-…`. **Dokumen FASE 8 tidak ada** di proyek, sehingga audit memakai FASE 1–7 sebagai acuan.

## Role & modul

Role: **ADMIN, OPERATOR (OPD), VERIFIKATOR (TAPD), PIMPINAN**. Permission diatur di `RolePermissionSeeder::MATRIX`.

Modul: autentikasi, dashboard, master data (9 entitas), input anggaran + rincian, draft & pengajuan, import Excel, verifikasi, notifikasi, rekapitulasi (OPD, prioritas, Program/Kegiatan/Subkegiatan, hierarki, perbandingan), laporan (9 jenis, Excel/PDF), pengaturan (pengguna, periode, log aktivitas, konfigurasi).

## Ringkasan status fitur

| Area | Status | Detail |
|---|---|---|
| Login, logout, sesi, token | PASS | 05, 07 |
| Hak akses 4 role (API & UI) | PASS | 05: isu tab Pengaturan Pimpinan (A-1) diperbaiki |
| Alur end-to-end 13 langkah | PASS | 06 |
| Input anggaran & validasi | PASS | 02, 06 |
| Import Excel | PASS | 06 |
| Verifikasi | PASS | 06 |
| Dashboard & rekapitulasi | PASS | 06, 04 |
| Ekspor Excel & PDF | PASS | 06 |
| Database & integritas | PASS | 04 |
| Keamanan | PASS (isu rendah) | 07 |
| Performa | PASS | 08 |
| Filter API periode | PASS (A-2 diperbaiki) | 03 |
| Uji restore backup | BLOCKED | Menunggu database uji dibuat pemilik server |
| UAT pengguna nyata | NOT TESTED | Di luar jangkauan audit otomatis |
| Deployment produksi | BLOCKED | Data server belum ada |

Rincian di dokumen 02–09; kesimpulan di 10.
