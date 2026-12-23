# FASE 7 · Security Audit

Tanggal: 2026-12-03. Cakupan: backend Laravel (API `/api/v1`), frontend React, konfigurasi Apache/Laragon, dan dependency. Metode: telaah kode, test otomatis melalui HTTP dengan token asli (`tests/Feature/Fase7AuditTest.php`), probing dari web server, `composer audit`, dan `npm audit`.

Dokumen ini tidak mencantumkan isi `.env`, password, maupun token.

## Ringkasan

| Tingkat | Jumlah | Status |
|---|---|---|
| Kritis | 0 | – |
| Tinggi | 1 prosedural (F-10, hanya bila seeder demo dijalankan di produksi) | dikendalikan lewat prosedur deployment |
| Sedang | 3 | 3 diperbaiki |
| Rendah | 5 | 1 diperbaiki, 4 rekomendasi |
| Info | beberapa | dicatat |

## Temuan

| ID | Area | Temuan | Risiko | Tindakan |
|---|---|---|---|---|
| F-1 | Token | `sanctum.expiration = null`, sehingga token yang bocor atau lupa logout berlaku selamanya | Sedang | **Diperbaiki**: kedaluwarsa 480 menit (`SANCTUM_EXPIRATION`). Frontend otomatis logout saat 401. Diuji. |
| F-2 | Error handling | Request tanpa login tanpa `Accept: application/json` → 500 + stack trace (saat debug aktif) karena redirect ke route `login` yang tidak ada | Sedang | **Diperbaiki**: `redirectGuestsTo` mengembalikan JSON 401 untuk `api/*`. Diuji pada 6 endpoint. |
| F-3 | Cache | `index.html` tanpa `Cache-Control` (risiko UI usang; bukan kebocoran data) | Sedang (ketersediaan) | **Diperbaiki**: `no-cache` untuk `index.html`, cache panjang untuk bundel ber-hash |
| F-4 | Header HTTP | Tidak ada `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` | Rendah | **Diperbaiki**: ditambahkan di `public/.htaccess` dan alias Laragon (aktif setelah *Reload Apache*) |
| F-5 | Debug | `APP_DEBUG=true`, `APP_ENV=local` di lingkungan lokal | Info lokal, **wajib** di produksi | Produksi: `APP_ENV=production`, `APP_DEBUG=false` (Deployment Guide §4) |
| F-6 | Dependency | `xlsx` 0.18.5 (SheetJS): ReDoS dan prototype pollution saat *parsing* | Rendah | Browser tidak lagi mem-parse Excel sejak FASE 5; hanya menulis ekspor Daftar Data. Rekomendasi: pindahkan ekspor itu ke server lalu hapus dependency. |
| F-7 | Password | Validasi minimal 6 karakter | Rendah | Rekomendasi: 8+ karakter dengan kombinasi huruf dan angka (perubahan aturan, perlu persetujuan) |
| F-8 | Rate limit | Ada di login (5/menit), import (20/menit), ekspor (30/menit); belum ada batas umum API | Rendah | Rekomendasi: `throttle:120,1` untuk grup terautentikasi setelah diuji beban |
| F-10 | Seeder | `UserSeeder` membuat 4 akun demo (admin, operator, verifikator, kepala.badan) dengan satu password yang tertulis di kode | **Tinggi bila dijalankan di produksi** | Prosedur: di produksi **jangan** jalankan `db:seed` lengkap atau `UserSeeder`; buat admin manual dengan password kuat (Deployment Guide §5). Untuk lingkungan yang sudah ter-seed: ganti semua password sebelum go-live. |
| F-9 | Token tersimpan | Token disimpan di `localStorage` (tipikal SPA bearer) | Rendah | Mitigasi: React meng-escape output, tidak ada `dangerouslySetInnerHTML`/`eval`, header nosniff/frame. Token kini kedaluwarsa 8 jam. |

## Hasil pemeriksaan per kategori

| Kategori | Hasil | Bukti |
|---|---|---|
| SQL Injection | **Aman**. Semua query memakai binding. Raw SQL hanya dengan nama kolom konstanta. Kolom sort/direction memakai whitelist (input lain ditolak 422). | Telaah `whereRaw/selectRaw`; test injeksi `' OR 1=1 --`, `"; DROP TABLE…` pada 4 endpoint pencarian → 0 hasil, tabel utuh |
| XSS | **Aman**. React escape; tidak ada `dangerouslySetInnerHTML`. Blade PDF memakai `{{ }}`. | Test: `<script>` di data → `&lt;script&gt;` di PDF |
| CSRF | **Tidak relevan**. Autentikasi memakai header Bearer, tanpa cookie sesi, sehingga request lintas situs tidak membawa kredensial. | `config/sanctum.php`, frontend `Authorization: Bearer` |
| Mass assignment | **Aman**. Model memakai `$fillable`/`#[Fillable]`; status, `created_by`, `verified_by`, nomor urut, dan pagu Subkegiatan ditentukan server. | Test: kirim `status=Disetujui`, `created_by`, `rapbd_subkegiatan=1` → disimpan Draft, pemilik = operator, pagu dari rincian |
| Broken access control | **Aman**. Middleware `auth:sanctum` + `role:` di setiap grup. | Matriks 24 endpoint × 4 role: 0 pelanggaran |
| IDOR | **Aman**. Query dibatasi OPD/pemilik: usulan, riwayat, cek pengajuan, notifikasi, import. | Test operator OPD 1 → data OPD 2 = 404/403, tidak ada perubahan |
| Validasi backend | **Ada** di semua endpoint tulis (FormRequest/`validate`) dengan pesan Bahasa Indonesia | FASE 4–6 + test 422 |
| Upload file | **Aman**. Ekstensi `.xlsx`, ≤ 5 MB, MIME dari isi, struktur ZIP OOXML, tanpa makro, batas *zip bomb* 50 MB, nama acak, disimpan di disk privat (bukan publik). | `ExcelImportTest` (19) |
| Akses berkas privat | **Aman**. `/storage/*` hanya untuk URL bertanda tangan (403); `.env`, `composer.json`, `vendor` tidak terjangkau (404). | Probing curl |
| Kebocoran info | **Aman**. `password`, `remember_token` disembunyikan. `file_path` import disembunyikan. Error 5xx ditampilkan generik oleh frontend. | Test login + import |
| Penyimpanan password | **Aman**. bcrypt (cast `hashed`, 12 rounds); 0 password non-bcrypt di DB. | DB audit |
| Token & sesi | **Aman** setelah F-1. Logout mencabut token, menonaktifkan akun mencabut semua token, token palsu → 401. | `Fase7AuditTest` |
| Akun nonaktif | **Aman**. Login ditolak dengan pesan jelas. | Test |
| Enumerasi akun | **Aman**. Pesan sama untuk password salah dan akun tidak terdaftar. | Test |
| CORS | **Sesuai**. Hanya origin dev Vite (`localhost:3000`) yang diizinkan. Produksi memakai satu origin (UI + API), sehingga CORS tidak diperlukan. | `config/cors.php` |
| Rate limiting | Login 5/menit (terbukti 429), import, ekspor | Test |
| Konfigurasi & environment | `.env` di luar `public/`; `APP_KEY` terisi. Lokal masih debug (F-5). | Pemeriksaan tanpa membuka nilai rahasia |
| Dependency PHP | 0 advisory | `composer audit` |
| Audit trail | Log aktivitas append-only (model menolak update/delete) | FASE 3–5 |

## Rekomendasi sebelum produksi

1. `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, lalu jalankan `php artisan config:cache`.
2. HTTPS wajib (sertifikat dari instansi), plus `Require` atau firewall sesuai jaringan.
3. Ganti seluruh password akun uji, termasuk 4 akun bawaan seeder, sebelum go-live.
4. Jadwalkan `php artisan sanctum:prune-expired --hours=24` (opsional; perlu persetujuan karena menghapus token kedaluwarsa).
5. Tindak lanjut F-6, F-7, F-8 sesuai prioritas instansi.
