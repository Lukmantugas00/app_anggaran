# 04 · Database Audit

MySQL `rapbd_rka_perubahan`. Pemeriksaan **read-only** pada 2026-12-07. Uji tulis (simpan, ubah, hapus, total) dijalankan di database testing.

## Struktur

| Item | Hasil | Status |
|---|---|---|
| Migrasi | 30 `Ran`, 0 pending; tidak ada migrasi destruktif di `up()` | PASS |
| Tabel | 31, semua punya primary key | PASS |
| Foreign key | 28 (RESTRICT untuk master; CASCADE untuk rincian; SET NULL untuk import_rows) | PASS |
| Index | `budget_entries`: UNIQUE `(nomor_urut, tahun, opd_id)`, `(tahun, status, opd_id)`, `(tahun, opd_id, subkegiatan_id)`, `(status, tahun, opd_id)`, `submitted_at` + index FK | PASS |
| Tipe nominal | BIGINT (KUA/RAPBD), BIGINT UNSIGNED (harga, jumlah), DECIMAL(15,2) volume; tanpa FLOAT | PASS |
| Nullable/default | RAPBD boleh NULL saat Draft; KUA NOT NULL; status default sesuai alur | PASS |

## Integritas data aktual

Semua pemeriksaan bernilai **0 masalah**:
- usulan yatim (OPD, Program, Kegiatan, Subkegiatan) dan acuan ke master yang terhapus;
- hierarki yang tidak cocok;
- rincian, riwayat verifikasi, import_rows, dan notifikasi yatim;
- duplikat Tahun+OPD+Subkegiatan, nomor urut, dan username/email;
- status tidak dikenal; Diajukan tanpa `submitted_at`; diputus tanpa verifikator atau riwayat; Disetujui tanpa rincian;
- `rapbd_subkegiatan` ≠ Σ rincian; `jumlah` ≠ volume × harga; nominal negatif; pagu Program yang tidak konsisten;
- Operator tanpa OPD; password non-bcrypt.

Catatan: ada **15 token kedaluwarsa** di `personal_access_tokens`. Token itu sudah tidak berlaku, tetapi tidak pernah dibersihkan (A-4).

Jumlah baris: users 4 · opds 6 · programs 5 · kegiatans 6 · subkegiatans 8 · indikators 33 · budget_entries 1 (Disetujui) · details 1 · verification_histories 1 · activity_logs 141 · notifications 2.

## Uji simpan, ubah, hapus (database testing)

| Uji | Hasil | Status | Test |
|---|---|---|---|
| Data baru tersimpan beserta rincian, pemilik, dan nomor urut | ya | PASS | `BudgetInputSubmissionTest` |
| Edit mengubah nilai; terkunci saat Diajukan/Disetujui | ya | PASS | `Fase7AuditTest` (alur bisnis) |
| Hapus hanya Draft milik sendiri (soft delete); periode Dibuka tidak dapat dihapus | ya | PASS | FASE 4, `Fase7AuditTest` |
| Nonaktifkan akun mencabut token | ya | PASS | `Fase7AuditTest` |
| Total anggaran (Σ rincian, half-up bcmath) tersimpan benar | 315.000.002 dari 4×75 jt + 1,5×10.000.001 | PASS | `test_mass_assignment…` |
| Import gagal tidak tersimpan sebagian (transaksi + rollback) | ya | PASS | `ExcelImportTest::test_failure_while_saving_rolls_back_everything` |

## Backup & restore

Backup: dump lengkap (31 tabel) dibuat pada 2026-12-07 dengan user aplikasi. **Restore BLOCKED**: user aplikasi hanya berhak atas skemanya sendiri, dan akses `root` tidak diizinkan. Pemilik server perlu membuat database `rapbd_rka_perubahan_restore_test` dan memberi hak ke user aplikasi.
