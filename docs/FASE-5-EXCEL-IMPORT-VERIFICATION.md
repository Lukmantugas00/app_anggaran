# FASE 5 — Import Excel & Workflow Verifikasi

Tanggal: 2026-11-30 · Backend Laravel 13 (PHP 8.5) · Frontend React 19 + Vite · MySQL 8 (Laragon)

Dokumen ini mencatat apa yang dibangun pada FASE 5, alasan keputusan yang diambil, hasil pengujian, dan hal yang belum selesai. Rekap final, laporan final, dan deployment **tidak** termasuk fase ini.

---

## 1. Pemeriksaan sebelum implementasi

Kondisi awal yang ditemukan:

- Import lama dikerjakan di browser (pustaka `xlsx`). Browser membaca berkas, mencocokkan kode master, lalu mengirim JSON ke `POST /budget-entries/import`. Server tidak pernah melihat berkas aslinya, sehingga tidak ada pemeriksaan isi berkas, tidak ada riwayat per baris, dan tidak ada laporan kesalahan resmi.
- Template lama tidak memuat rincian (Uraian/Volume/Harga), padahal sejak FASE 4 Pagu RAPBD Subkegiatan = total rincian.
- Halaman Verifikasi belum menampilkan rincian, belum punya filter OPD/tahun/tanggal, dan belum ada penanda "sedang diperiksa".
- Status pengajuan yang ada: `Draft → Diajukan → Disetujui / Dikembalikan`. Status ini **dipertahankan**. "Sedang diperiksa" dicatat sebagai kolom (`review_started_by/at`), bukan status baru, supaya aturan kunci data dan rekap FASE 3–4 tidak berubah.

### Keputusan bisnis (disetujui pengguna)

| Topik | Keputusan |
|---|---|
| Bentuk template | 1 sheet `Data_Anggaran`; satu baris = satu rincian; baris dengan `No_Usulan` sama = satu usulan |
| Kunci duplikat | Tahun + OPD + Subkegiatan (di database **dan** di dalam berkas) |
| Kebijakan simpan | Semua atau tidak sama sekali: satu baris salah ⇒ tidak ada yang disimpan |
| Cakupan verifikator | Semua OPD (sesuai kondisi saat ini) |
| Data lama | Tidak pernah ditimpa atau dihapus otomatis; duplikat ditolak dengan saran perbaikan |

---

## 2. Fitur yang diimplementasikan

**Import Excel (server-side)**
- Unduh template resmi per tahun: sheet *Petunjuk*, *Data_Anggaran*, dan *Referensi_Master*. Referensi dibuat dari master data aktif dan dibatasi ke OPD operator. Kolom kode diformat teks dan dilengkapi validasi data serta satu contoh usulan dengan rumus Jumlah.
- Unggah dengan seret-lepas atau pilih berkas, dengan progress bar (XHR) lalu status "Memvalidasi di server…".
- Pemeriksaan keamanan berkas: ekstensi `.xlsx`, ukuran ≤ 5 MB, MIME dari isi berkas (finfo), struktur ZIP OOXML yang sah, tanpa makro (`vbaProject.bin`), dan ukuran terurai ≤ 50 MB untuk mencegah *zip bomb*.
- Pemeriksaan struktur: nama sheet, header lengkap dan tidak ganda, ≤ 2.000 baris, ≤ 500 usulan, ≤ 200 rincian per usulan, berkas tidak kosong.
- Validasi per baris dan per kolom:
  - kode master ada, aktif, dan pada tahun yang sama;
  - rantai PN → PP → PK, Program → OPD, Kegiatan → Program, Subkegiatan → Kegiatan, serta indikator sesuai tingkat;
  - OPD operator sendiri;
  - satu Tahun dan satu OPD per berkas;
  - nominal bulat dan tidak negatif;
  - Jumlah = Volume × Harga_Satuan;
  - kolom usulan konsisten dalam satu No_Usulan;
  - rincian ganda;
  - duplikat Tahun+OPD+Subkegiatan.

  Indikator terisi otomatis bila hanya ada satu.
- Pratinjau dari server menampilkan:
  - ringkasan (baris dan usulan, valid atau bermasalah);
  - tabel usulan beserta total rincian;
  - tabel baris yang menyorot sel bermasalah, dengan pesan dan saran;
  - filter "hanya baris bermasalah" dan paginasi 50 baris.
- Laporan kesalahan Excel (sheet *Laporan_Kesalahan* dan *Ringkasan*) diunduh dari server.
- Konfirmasi menjalankan validasi ulang dalam satu transaksi dengan `lockForUpdate`. Hasilnya disimpan sebagai Draft beserta rincian, nomor urut, dan log audit per usulan. Bila ada kegagalan, terjadi rollback penuh dan status berubah menjadi `Gagal`.
- Batalkan pratinjau: status menjadi `Dibatalkan`; tidak ada data anggaran yang tersentuh.
- Riwayat import menyediakan:
  - filter nama berkas/pengunggah, status, tahun, dan rentang tanggal unggah;
  - paginasi server;
  - modal detail per baris, unduhan laporan kesalahan, dan pembatalan.

  Operator hanya melihat riwayat miliknya; Admin melihat semua.

**Workflow verifikasi**
- Dashboard verifikasi menampilkan total pengajuan, menunggu, dikembalikan, dan disetujui untuk tahun aktif.
- Filter OPD, tahun, status (pada tab Pengajuan/Otomatis), dan tanggal diajukan (`submitted_from/to`), dengan pencarian dan paginasi di server.
- **Mulai Periksa** mencatat verifikator dan waktunya, serta memberi notifikasi sekali ke operator. Aksi ini idempoten.
- Modal pemeriksaan memuat:
  - prioritas, hierarki, dan perbandingan pagu;
  - **tabel rincian**;
  - **Pemeriksaan Integritas Server**, yaitu masalah yang memblokir persetujuan: hierarki tidak valid, rincian kosong, total rincian ≠ pagu, atau pagu RAPBD kosong;
  - pemeriksaan otomatis;
  - **riwayat** keputusan verifikasi dan jejak audit.
- **Kembalikan** wajib disertai catatan minimal 5 karakter, dan operator menerima notifikasi. **Setujui** boleh tanpa catatan; server lalu menyimpan "Disetujui tanpa catatan tambahan.".
- Keputusan ganda ditolak dengan 409 dan pesan siapa yang sudah memutus. Bila persetujuan terblokir, server menolak dengan 422.
- Pengajuan ulang mengosongkan `review_started_*`, sehingga siklus pemeriksaan dimulai lagi.

---

## 3. Alur import

```
Unduh template ─► isi Excel ─► unggah (.xlsx ≤ 5 MB)
   │
   ▼  POST /imports/preview
Simpan privat (storage/app/private/imports/Y/m/<uuid>.xlsx)
   ├─ cek keamanan isi berkas ──► gagal: berkas dihapus, 422 "Berkas Ditolak"
   ├─ cek struktur sheet/header ─► gagal: riwayat "Gagal", 422
   └─ validasi per baris ────────► riwayat "Pratinjau" + import_rows
   │
   ▼  Pratinjau di layar (ringkasan, sel bermasalah, saran)
   ├─ ada error ─► unduh laporan kesalahan, perbaiki Excel, unggah ulang
   ├─ Batalkan ──► "Dibatalkan"
   └─ Konfirmasi ─► POST /imports/{id}/confirm
                      transaksi + validasi ulang
                      ├─ masih valid ─► Draft dibuat, "Selesai"
                      └─ berubah/error ► rollback, "Gagal"
```

Status import: `Pratinjau`, `Selesai`, `Gagal`, `Dibatalkan`. Nilai `Sebagian` dari data lama tetap dapat ditampilkan, tetapi tidak dihasilkan lagi.

## 4. Alur verifikasi

```
Operator: Draft/Dikembalikan ──ajukan──► Diajukan (submitted_at, review_* dikosongkan)
Verifikator:
  Diajukan ──Mulai Periksa──► Diajukan + review_started_by/at  (notifikasi operator)
  Diajukan ──Kembalikan (catatan ≥ 5)──► Dikembalikan            (notifikasi operator)
  Diajukan ──Setujui (tanpa blokir integritas)──► Disetujui      (notifikasi operator, terkunci)
```

---

## 5. Perubahan database (aditif, tanpa kehilangan data)

| Migrasi | Isi |
|---|---|
| `2026_11_30_012521_extend_import_histories_for_server_import` | `status` menjadi varchar(20) dengan default `Pratinjau`; tambah `opd_id`, `tahun`, `file_path` (disembunyikan dari API), `file_hash` (sha256), `file_size`, `total_usulan`, `imported_usulan`, `failure_reason`, `confirmed_at`, dan indeks |
| `2026_11_30_012522_create_import_rows_table` | Hasil validasi per baris: `row_number`, `no_usulan`, `raw_data`, `status`, `errors`, `budget_entry_id` (null bila entri dihapus) |
| `2026_11_30_012523_add_review_tracking_to_budget_entries_table` | `submitted_at`, `review_started_by` (FK users), `review_started_at` |

Seluruh migrasi sudah dijalankan di MySQL lokal. Tidak ada kolom lama yang dihapus.

## 6. Endpoint API (`/api/v1`, Bearer Sanctum)

| Metode & path | Peran | Fungsi |
|---|---|---|
| `GET /imports/template?tahun=` | OPERATOR | Template .xlsx dari master data aktif |
| `POST /imports/preview` (multipart `file`, throttle 20/menit) | OPERATOR | Unggah, cek keamanan dan struktur, validasi, lalu pratinjau |
| `POST /imports/{id}/confirm` | OPERATOR (pengunggah) | Validasi ulang dan simpan sebagai Draft secara transaksional |
| `POST /imports/{id}/cancel` | OPERATOR (pengunggah) | Batalkan pratinjau |
| `GET /import-histories` | ADMIN, OPERATOR | Riwayat dengan filter `status, tahun, opd_id, date_from, date_to, search` |
| `GET /import-histories/{id}` | ADMIN, OPERATOR | Detail beserta baris |
| `GET /import-histories/{id}/error-report` | ADMIN, OPERATOR | Laporan kesalahan .xlsx |
| `GET /budget-entries?opd_id&tahun&status&submitted_from&submitted_to` | semua (dibatasi peran) | Daftar pengajuan |
| `POST /budget-entries/{id}/start-review` | VERIFIKATOR | Mulai periksa |
| `GET /budget-entries/{id}/verification-check` | VERIFIKATOR | `{blocking, auto_check, rincian}` |
| `POST /budget-entries/{id}/verify` | VERIFIKATOR | Putusan Disetujui/Dikembalikan |
| `GET /budget-entries/{id}/verification-histories` | VERIFIKATOR | Riwayat keputusan |

Endpoint lama `POST /budget-entries/import` (JSON dari browser) **dihapus**.

## 7. Komponen frontend

- `src/lib/api.ts`: `uploadFile()` (XHR dengan progress, error yang seragam dengan `ApiError`) dan `downloadFile()` (unduhan berkas terlindungi memakai token).
- `src/lib/imports.ts`: tipe data, pemetaan, dan pemanggilan API import.
- `src/lib/verification.ts`: start-review, verification-check, dan verification-histories.
- `src/pages/ImportExcelPage.tsx`: ditulis ulang tanpa parsing Excel di browser. Tata letak dan gaya tetap sama dengan halaman lama (kartu 1–3, tab Import Baru/Riwayat). Tombol simulasi "Muat Contoh File Uji" dan perbaikan kode langsung di tabel dihapus, karena data sekarang divalidasi server dari berkas aslinya; perbaikan dilakukan di Excel lalu diunggah ulang.
- `src/pages/VerificationPage.tsx`: menambahkan kartu statistik, filter, banner "Sedang diperiksa", tombol Mulai Periksa, tabel rincian, pemeriksaan integritas, riwayat, dan validasi catatan. Tombol keputusan tetap hanya untuk izin `budget.verify` dan status Diajukan; tombol Setujui nonaktif bila ada blokir integritas.
- `AppContext`: `importBudgetEntries` dan `importHistory` dihapus, diganti `notifyBudgetImported()` untuk memuat ulang daftar, ringkasan, log, dan notifikasi.
- `StatusBadge`: menambahkan status `Pratinjau` (biru) dan `Gagal` (merah).

---

## 8. Hasil testing

### Otomatis

| Suite | Hasil |
|---|---|
| Backend PHPUnit (SQLite in-memory, terpisah dari MySQL) | **85 test, 527 assertion — lulus** |
| `ExcelImportTest` | 19 test: template, upload valid, berkas kosong, format salah, berkas rusak/makro, sheet/header salah, ukuran berlebih, kode tidak dikenal, relasi salah atau OPD lain, nominal salah, Jumlah ≠ Volume×Harga, duplikat, konfirmasi, konfirmasi ditolak bila ada error, validasi ulang saat konfirmasi, rollback, pembatalan, riwayat dan laporan, hak akses |
| `VerificationWorkflowTest` | 10 test: daftar dan filter, detail, mulai periksa, kembalikan, setujui, keputusan ganda, hak akses, data terkunci, blokir integritas, privasi dan imutabilitas riwayat |
| Frontend Vitest | 15 test — lulus |
| `tsc --noEmit` (lint) | lulus |
| `npm run build:laravel` | berhasil (peringatan ukuran bundle > 500 kB sudah ada sejak sebelumnya) |

### E2E browser (`http://localhost/App_anggaran`, Apache + MySQL)

| Skenario | Hasil |
|---|---|
| Operator mengunduh template 2026 | 200, berkas .xlsx 95 KB |
| Mengunggah template → pratinjau | 2 baris valid, 1 usulan, total rincian Rp 210.000.000 |
| Konfirmasi import | Status `Selesai`, 1 Draft beserta 2 rincian, penghitung Draft bertambah |
| Mengunggah berkas yang sama lagi | Duplikat terdeteksi di kolom Kode_Subkegiatan dengan saran "Data lama tidak ditimpa", tombol konfirmasi nonaktif |
| Berkas teks yang diberi nama `.xlsx` | Ditolak oleh pemeriksaan isi (`text/plain`), berkas tidak disimpan |
| Laporan kesalahan | 200, .xlsx; `file_path` tidak ikut di respons API |
| Riwayat: filter status, detail, batalkan pratinjau | Berfungsi; status menjadi `Dibatalkan` |
| Verifikator: statistik, filter OPD/tanggal | Sesuai jumlah data |
| Mulai Periksa | Banner "Sedang diperiksa oleh …", notifikasi ke operator, tercatat di riwayat |
| Kembalikan dengan catatan 3 karakter | Ditolak di form ("minimal 5 karakter") |
| Kembalikan dengan catatan valid | Status `Dikembalikan`, notifikasi ke operator |
| Keputusan ulang lewat API | 409 "Pengajuan ini sudah diputus (Dikembalikan) oleh …" |
| Pengajuan ulang, lalu Setujui tanpa catatan | Status `Disetujui`, catatan default tersimpan, statistik diperbarui |

**Data uji dibersihkan:** entri uji #16 (beserta rincian, riwayat verifikasi, dan notifikasi), riwayat import #1 dan #2 (beserta baris), serta 2 berkas di `storage/app/private/imports`. Entri lain di database tidak disentuh. Log aktivitas dari pengujian **tetap ada** karena tabel `activity_logs` dirancang *append-only* sebagai jejak audit.

---

## 9. Masalah yang ditemukan & keterbatasan

1. **Upload gagal di Apache/PHP-CGI (sudah diperbaiki).** Di Laragon, berkas sementara PHP berada di `C:\Windows\Temp`, dan `realpath()` folder itu gagal. Akibatnya `UploadedFile::getRealPath()` dan `storeAs()` menghasilkan path kosong (error 500). Test SQLite tidak menangkap masalah ini. Perbaikannya: berkas disalin sebagai *stream* dari `getPathname()` ke penyimpanan privat, baru kemudian diperiksa; berkas yang ditolak langsung dihapus. Konfigurasi Laragon tidak diubah.
2. **Titik ganda pada nama bergelar (sudah diperbaiki).** Pesan seperti "oleh Ahmad Fauzi, S.Ak., M.M.." kini dirapikan dengan `rtrim`.
3. Verifikator melihat semua OPD sesuai keputusan saat ini. Pembatasan per OPD atau per wilayah membutuhkan data penugasan baru dan belum dibuat.
4. Kartu statistik verifikasi memakai ringkasan dashboard tahun aktif, sehingga tidak ikut berubah mengikuti filter OPD/tanggal.
5. Berkas import disimpan permanen di penyimpanan privat sebagai bukti. Belum ada kebijakan retensi atau pembersihan otomatis; sesuai aturan, data tidak dihapus otomatis.
6. Pratinjau yang ditinggalkan tetap berstatus `Pratinjau` sampai dibatalkan. Status ini aman, karena konfirmasi selalu memvalidasi ulang.
7. Ukuran bundle frontend sekitar 1 MB (peringatan Vite), sudah ada sejak sebelum FASE 5.

## 10. Pekerjaan yang belum selesai / di luar cakupan

- Rekapitulasi final dan laporan final (fase berikutnya).
- Deployment ke server produksi.
- Opsional: kebijakan retensi berkas import, penugasan verifikator per OPD, dan *code-splitting* bundle frontend.

**Status kesiapan FASE 5:** seluruh pengujian kritis (backend 85/85, Vitest 15/15, typecheck, build, dan E2E import serta verifikasi di Apache + MySQL) **lulus**. FASE 5 siap dipakai di lingkungan lokal.
