# FASE 4 — Modul Input & Pengajuan Anggaran

**Proyek:** RAPBD/RKA Perubahan 2026 · **Tanggal:** 2026-11-30
**Lingkup:** input anggaran, draft, dan pengajuan oleh Operator OPD. Import Excel penuh, workflow verifikasi penuh, rekap/laporan final, dan deployment **tidak** termasuk.

---

## 1. Pemeriksaan sebelum implementasi

| Item | Hasil |
|---|---|
| Dokumentasi FASE 1 (`AUDIT_REPORT.md`, `IMPLEMENTATION_PLAN.md`) | Dibaca. Skema `budget_entries` hanya memuat pagu KUA PPAS & RAPBD per Program/Kegiatan/Subkegiatan; **tidak ada rincian anggaran** dan **tidak ada field bidang/unit**. |
| FASE 2 (DB & backend) & FASE 3 (integrasi) | Berjalan: 43 test backend lulus, frontend terhubung API. |
| Celah yang ditemukan | Dropdown Program tidak disaring OPD; Prioritas Provinsi/Kabupaten menampilkan semua data bila tidak ada yang cocok; backend tidak memeriksa konsistensi hierarki, kepemilikan draft, periode pengajuan, maupun pengajuan ganda; audit log tanpa data sebelum/sesudah; gagal pengajuan setelah draft tersimpan membuat draft ganda saat dicoba ulang. |

### Keputusan bisnis (disetujui pengguna, 2026-11-30)

1. **Rincian anggaran ditambahkan.** Jumlah = Volume × Harga Satuan dihitung server; **total rincian menjadi Pagu RAPBD/RKA Perubahan Subkegiatan** dan tidak dapat diketik manual.
2. **Kepemilikan draft:** hanya **pembuat draft** yang dapat mengubah, menghapus, dan mengajukan. Operator lain di OPD yang sama hanya dapat melihat.
3. **Periode pengajuan:** pengajuan hanya bila ada periode berstatus **Dibuka** dan **tanggal hari ini (WIB) berada di antara tanggal mulai–selesai**.
4. **Duplikasi draft:** tidak diimplementasikan (tidak disetujui).
5. **Vitest** ditambahkan sebagai devDependency untuk test frontend (sesuai rekomendasi AUDIT_REPORT §7).

Aturan yang **tidak** diubah: pagu Program/Kegiatan/Subkegiatan tetap dicatat terpisah dan tidak dijumlahkan menjadi satu total (aturan `terpisah_konfirmasi`). Bidang/unit memakai field yang sudah ada, `pelaksana_opd` ("Pelaksana OPD / Bidang Teknis").

---

## 2. Fitur yang diimplementasikan

**Identitas:** Tahun anggaran, OPD (operator hanya OPD-nya), bidang/unit (`pelaksana_opd`), pengguna penginput (`created_by`, ditampilkan di form).

**Prioritas:** Nasional → Provinsi → Kabupaten, dengan relasi ketat:
- Provinsi hanya menampilkan anak dari Nasional terpilih, dan Kabupaten hanya anak dari Provinsi terpilih.
- Memilih Kabupaten lebih dulu tetap bisa dan otomatis mengisi Provinsi & Nasional.
- Mengganti induk mengosongkan anak.

**Struktur anggaran:**
- Program hanya yang menjadi kewenangan OPD (program tanpa OPD berlaku umum).
- Kegiatan mengikuti Program, Subkegiatan mengikuti Kegiatan.
- Indikator per tingkat hanya yang `referensi_id`-nya sesuai, dan tampil bersama **Tolok ukur, Target, dan Satuan**.
- Mengganti OPD mengosongkan Program/Kegiatan/Subkegiatan yang tidak lagi berwenang.
- Hanya master data **aktif** pada **tahun anggaran yang sama**.

**Rincian anggaran:** uraian, volume (≤ 2 desimal), satuan (default dari satuan standar Subkegiatan), harga satuan, jumlah, dan keterangan; maksimal 200 baris. Jumlah dan total tampil otomatis sebagai pratinjau.

**Draft:**
- Simpan, lihat daftar, detail (rincian + riwayat perubahan), edit, dan hapus (Draft milik sendiri).
- Pencarian, filter tahun, filter OPD, dan pagination server (dari FASE 3).
- Draft tersimpan permanen di MySQL dan tetap ada setelah logout.

**Pengajuan:**
- Tombol *Periksa Kelengkapan* menyimpan draft lalu menampilkan daftar periksa dari server, termasuk info periode.
- *Ajukan Verifikasi*: simpan → periksa → ajukan.
- Bila gagal diajukan, draft tetap tersimpan, dan percobaan berikutnya memperbarui draft yang sama (tidak membuat draft ganda).

**Pengaturan → Periode:**
- Tambahan form *Ubah Jadwal* (tanggal mulai/selesai, status, keterangan).
- Indikator "pengajuan dapat dilakukan hari ini" atau "di luar rentang tanggal".

---

## 3. Alur input anggaran

1. **Bagian A — Prioritas:** identitas (tahun, penginput, status) → OPD → PN → PP → PK.
2. **Bagian B — Program & Kegiatan:** Program → Kegiatan → Subkegiatan (atau langsung Subkegiatan, yang mengisi ke atas), lalu indikator per tingkat beserta tabel tolok ukur/target/satuan.
3. **Bagian C — Anggaran:**
   - pagu KUA PPAS (Program, Kegiatan, Subkegiatan);
   - RAPBD Perubahan Program & Kegiatan (diisi manual);
   - **Rincian anggaran**, yang totalnya otomatis menjadi RAPBD Subkegiatan (terkunci);
   - sumber dana, pelaksana/bidang, dan catatan.
4. **Simpan sebagai Draft:** `POST /budget-entries` (baru) atau `PUT /budget-entries/{id}`. Server menghitung ulang jumlah per baris dan total.

## 4. Alur pengajuan

```
Draft / Dikembalikan ──(operator pemilik, lolos pemeriksaan, periode dibuka)──▶ Diajukan
Diajukan ──(verifikator)──▶ Disetujui | Dikembalikan (catatan wajib)
```

Pemeriksaan server sebelum pengajuan (`submissionIssues`):

| Cek | Pesan bila gagal |
|---|---|
| Status Draft/Dikembalikan | "Data berstatus … tidak dapat diajukan." |
| Indikator Program/Kegiatan/Subkegiatan terisi | "… wajib dipilih sebelum pengajuan." |
| RAPBD Program & Kegiatan terisi | "Pagu RAPBD/RKA Perubahan … wajib diisi …" |
| Rincian ≥ 1 baris dan total = RAPBD Subkegiatan | "Rincian anggaran minimal satu baris …" |
| Master valid, aktif, satu tahun, dan sesuai relasi | per field, mis. "Program bukan kewenangan OPD yang dipilih." |
| OPD = OPD akun operator | "OPD data tidak sesuai dengan penugasan akun Anda." |
| Catatan bila selisih Subkegiatan > 50% (setelan `require_change_note_on_diff`) | "… alasan teknis wajib diisi." |
| Periode dibuka & tanggal dalam rentang (WIB) | "Periode pengajuan sedang ditutup …" |
| Pemilik draft | 403 "Hanya pembuat draft yang dapat mengajukan data ini." |
| Sudah Diajukan | 409 "Data ini sudah diajukan dan sedang menunggu verifikasi." |

**Proteksi data:**
- Data Diajukan dan Disetujui tidak dapat diubah atau dihapus (422).
- Belum ada mekanisme revisi setelah persetujuan, jadi data Disetujui terkunci penuh (lihat §9).

---

## 5. Perubahan database (aditif, tanpa kehilangan data)

| Migration | Isi |
|---|---|
| `2026_11_30_004732_create_budget_entry_details_table` | Tabel `budget_entry_details`: `budget_entry_id` (FK, cascade), `urutan`, `uraian` (500), `volume` DECIMAL(15,2), `satuan` (50), `harga_satuan` BIGINT UNSIGNED, `jumlah` BIGINT UNSIGNED, `keterangan`, timestamps, index (`budget_entry_id`, `urutan`). |
| `2026_11_30_004733_add_change_tracking_to_activity_logs_table` | `activity_logs` + `old_values` JSON, `new_values` JSON, `notes` TEXT (nullable), index (`module`, `record_id`). |

**Nominal:**
- Semua Rupiah disimpan sebagai BIGINT (bilangan bulat).
- Perhitungan memakai `bcmath` di server dan `BigInt` di pratinjau frontend.
- Pembulatan setengah ke atas ke Rupiah terdekat.
- Batas Rp 999 triliun per baris dan per total.

**Data:** periode Tahap II sempat diubah sementara untuk pengujian, lalu dikembalikan ke 2026-04-01 s.d. 2026-06-30 (Dibuka). Data uji E2E sudah dihapus.

---

## 6. Endpoint API

| Metode & path | Role | Keterangan |
|---|---|---|
| `GET /api/v1/budget-entries` | semua (operator: OPD sendiri) | daftar + filter + pagination (FASE 3) |
| `GET /api/v1/budget-entries/{id}` | semua (scoped) | kini menyertakan `details` |
| `POST /api/v1/budget-entries` | OPERATOR | buat draft + `details[]`; RAPBD Subkegiatan = total rincian |
| `PUT /api/v1/budget-entries/{id}` | OPERATOR pemilik | ubah Draft/Dikembalikan; `details[]` mengganti seluruh rincian |
| `DELETE /api/v1/budget-entries/{id}` | OPERATOR pemilik | soft delete, hanya Draft |
| `GET /api/v1/budget-entries/{id}/submission-check` | semua (scoped) | **baru** — `{can_submit, issues, period}` |
| `POST /api/v1/budget-entries/{id}/submit` | OPERATOR pemilik | transaksi + row lock; 409 bila sudah diajukan |
| `GET /api/v1/budget-entries/{id}/history` | semua (scoped) | **baru** — riwayat dengan `old_values`/`new_values`/`notes` |
| `POST /api/v1/budget-entries/{id}/verify` | VERIFIKATOR | kini dalam transaksi + row lock dan mencatat sebelum/sesudah |
| `PUT /api/v1/master/submission-periods/{id}` | ADMIN | dipakai form *Ubah Jadwal* |

Contoh `details[]`: `{"uraian":"Rehabilitasi ruang kelas","volume":"2.5","satuan":"Ruang","harga_satuan":1000001,"keterangan":null}`. Field `jumlah` dan `rapbd_subkegiatan` dari klien **diabaikan**.

**Audit log:** dibuat untuk Buat, Ubah (hanya field yang berubah, termasuk rincian), Hapus Draft (snapshot lengkap), Ajukan / Ajukan Ulang, Setujui, dan Kembalikan (dengan catatan). `ActivityLog` bersifat append-only: model menolak update/delete, dan tidak ada endpoint ubah/hapus log (405).

---

## 7. Komponen frontend

| File | Perubahan |
|---|---|
| `src/components/BudgetDetailEditor.tsx` | **baru** — tabel rincian (tambah/hapus baris, validasi per sel, pratinjau jumlah & total) |
| `src/lib/budgetCalc.ts` | **baru** — perhitungan pratinjau (BigInt, half-up) & validasi baris |
| `src/lib/budgetCalc.test.ts`, `src/utils/format.test.ts` | **baru** — unit test Vitest |
| `src/pages/InputBudgetPage.tsx` | dropdown relasional ketat, panel identitas, tabel tolok ukur indikator, rincian, RAPBD Subkegiatan terkunci, *Periksa Kelengkapan*, daftar periksa, simpan → periksa → ajukan tanpa draft ganda, error per field (termasuk per sel rincian) |
| `src/pages/BudgetListPage.tsx` | edit/hapus hanya untuk pemilik; modal detail memuat rincian & riwayat perubahan dari server |
| `src/pages/SettingsPage.tsx` | form *Ubah Jadwal* periode + indikator status periode hari ini |
| `src/context/AppContext.tsx` | `saveBudgetDraft`, `submitBudgetEntry`, `checkSubmission`, `fetchEntryHistory` |
| `src/lib/mappers.ts`, `src/types/budget.ts` | tipe & pemetaan `BudgetEntryDetail`, `createdById`, payload `details[]`, kunci error per baris |

---

## 8. Hasil testing

**Backend** (`php artisan test`, SQLite in-memory, terpisah dari MySQL): **58 test, 296 assertion — lulus semua**. File baru `tests/Feature/BudgetInputSubmissionTest.php` mencakup:

| # | Skenario | Test |
|---|---|---|
| 1, 3 | Membuat data & menyimpan draft (tetap ada setelah logout/login) | `test_operator_creates_draft_with_rincian_that_persists` |
| 2 | Mengedit data, rincian diganti | `test_owner_edits_draft_and_rincian_are_replaced` |
| 4 | Menghapus draft (hanya pemilik, soft delete, tercatat) | `test_only_owner_can_delete_a_draft_and_delete_is_soft_and_logged` |
| 5 | Hierarki master (PP↔PN, Kegiatan↔Program, Program↔OPD, indikator, nonaktif) | `test_master_selections_must_follow_their_hierarchy` |
| 6 | Perhitungan nominal (2,5 × 1.000.001 → 2.500.003; nilai klien diabaikan; batas) | `test_amounts_are_calculated_by_the_server_without_float_errors` |
| 7 | Validasi input (negatif, volume 0/3 desimal, field kosong) | `test_rincian_and_nominal_input_is_validated` |
| 8 | Pengajuan sampai antrean verifikator + notifikasi | `test_complete_draft_is_submitted_and_reaches_the_verifier_queue`, `test_incomplete_draft_cannot_be_submitted`, `test_large_subkegiatan_change_needs_an_operator_note` |
| 9 | Pengajuan saat periode ditutup / di luar tanggal | `test_submission_is_rejected_outside_an_open_period` |
| 10 | Pengajuan ganda (409, satu log, satu notifikasi) | `test_double_submission_is_rejected` |
| 11 | Pembatasan OPD & kepemilikan draft | `test_opd_scope_and_draft_ownership_are_enforced` |
| 12 | Proteksi data disetujui; pengembalian wajib catatan | `test_approved_entry_is_protected_from_changes` |
| 13 | Riwayat perubahan (sebelum/sesudah, catatan, tidak dapat dimanipulasi) | `test_change_history_records_before_and_after_values_and_is_immutable` |
| — | Ajukan ulang setelah dikembalikan | `test_returned_entry_is_resubmitted_with_its_own_log_action` |

**Frontend:**
- `npm run lint` (tsc) lulus.
- `npm test` (Vitest 5.1.2): **15 test lulus**, mencakup perhitungan rincian (kasus yang sama dengan backend), bebas galat floating point, validasi baris, dan format Rupiah.
- `npm run build:laravel` lulus.

**Uji end-to-end di browser** (`http://localhost/App_anggaran`, MySQL):

| Langkah | Hasil |
|---|---|
| Relasi dropdown | Tanpa PN → Provinsi kosong; PN-01 → hanya PP-01 (dari 4); PP-01 → 2 Kabupaten; Program hanya 1.01.02 (dari 5, sesuai OPD); Subkegiatan hanya milik program OPD. |
| Auto-isi | Memilih Subkegiatan mengisi Program, Kegiatan, dan 3 indikator; tabel tolok ukur tampil. |
| Rincian | 2,5 × Rp1.000.001 = Rp2.500.003 dan Rp15.000.000, total Rp17.500.003 otomatis menjadi RAPBD Subkegiatan. |
| Periksa Kelengkapan | Draft tersimpan (POST 201); daftar periksa: catatan wajib (>50%) + periode ditutup; field Catatan ditandai merah. |
| Ajukan saat periode tertutup | Memperbarui draft yang sama (PUT, tanpa draft ganda); pengajuan ditolak dengan pesan periode. |
| Admin *Ubah Jadwal* | Tahap II dibuka sementara (PUT 200) dan halaman menampilkan "Pengajuan anggaran dapat dilakukan hari ini". |
| Detail draft | Rincian dari server + riwayat (Buat, Ubah: catatan_operator). |
| Ajukan | PUT → periksa → `POST /submit` 200 → status "Menunggu Verifikasi"; tombol edit/hapus hilang. |
| Ke MySQL langsung | Ajukan ulang → 409; edit → 422; hapus → 422. |

Tidak ada error di console browser selama alur normal.

---

## 9. Masalah yang ditemukan & keterbatasan

| # | Temuan | Status |
|---|---|---|
| B1 | Program tidak disaring OPD; Provinsi/Kabupaten menampilkan semua data bila tidak ada yang cocok | Diperbaiki |
| B2 | Backend tidak memeriksa konsistensi hierarki, kepemilikan, periode, maupun pengajuan ganda | Diperbaiki |
| B3 | Gagal pengajuan setelah simpan → percobaan ulang membuat draft ganda | Diperbaiki (`savedEntryId`) |
| B4 | Audit log tanpa data sebelum/sesudah dan bisa diubah lewat model | Diperbaiki (kolom baru + model append-only) |
| B5 | Halaman Periode tidak bisa mengubah tanggal, padahal aturan periode memakai tanggal | Diperbaiki (*Ubah Jadwal*) |
| B6 | Test lama mengharapkan 422 untuk pengajuan ulang data Diajukan | Disesuaikan menjadi 409 (pengajuan ganda) |
| B7 | `npm install` gagal karena konflik peer **yang sudah ada sebelumnya** (`esbuild@^0.25` vs peer opsional Vite 8 `^0.27/0.28`) | Vitest dipasang dengan `--legacy-peer-deps`; dependency lama tidak diubah |
| B8 | Target indikator pada data seed masih kosong (`target = null`) | Data master; perlu diisi Admin |

---

## 10. Pekerjaan yang belum selesai

1. **Mekanisme revisi setelah disetujui:** belum ada aturan resmi, jadi data Disetujui terkunci penuh. Perlu keputusan: siapa yang membuka revisi, apakah membuat versi baru, dan apakah perlu persetujuan ulang.
2. **Baris hasil Import Excel** (fase berikutnya) belum memiliki rincian, sehingga harus dilengkapi rinciannya sebelum dapat diajukan.
3. **Periode saat ini:** Tahap II berstatus Dibuka tetapi tanggalnya sudah lewat (Apr–Jun 2026), sehingga saat ini **tidak ada operator yang dapat mengajukan**. Admin perlu memperbarui jadwal di *Pengaturan → Periode → Ubah Jadwal*.
4. Pembulatan volume desimal (setengah ke atas ke Rupiah) adalah asumsi teknis yang perlu dikonfirmasi bagian keuangan.
5. Test frontend baru mencakup unit logika; belum ada test komponen/E2E otomatis (Playwright). Uji E2E dilakukan manual di browser.
