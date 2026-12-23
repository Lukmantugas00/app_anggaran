# FASE 7 · Database Audit

Tanggal: 2026-12-03. Database: MySQL 8.0.30 (Laragon), skema `rapbd_rka_perubahan`.

Seluruh pemeriksaan bersifat **read-only** (query `information_schema` dan `SELECT COUNT`). Yang tidak dijalankan: `migrate:fresh`, `db:wipe`, DELETE/TRUNCATE, atau perubahan data. Pengujian yang membutuhkan perubahan data memakai database testing SQLite in-memory.

## 1. Migrasi

| Pemeriksaan | Hasil |
|---|---|
| Status migrasi | 30 migrasi `Ran`, 0 pending |
| Migrasi yang menghapus tabel/kolom/data di `up()` | **Tidak ada**. Satu `->change()` hanya melebarkan `import_histories.status` (enum → varchar(20)), tanpa kehilangan data. |
| Migrasi di database testing | Dijalankan ulang pada setiap test (112 test PASS) |
| Migrasi FASE 6 (indeks rekap) | Aditif, sudah diterapkan |

## 2. Struktur

| Pemeriksaan | Hasil |
|---|---|
| Jumlah tabel | 31 (InnoDB, utf8mb4) |
| Tabel tanpa primary key | 0 |
| Foreign key | 28 (mis. `budget_entries.opd_id/program_id/kegiatan_id/subkegiatan_id/prioritas_*` → RESTRICT; `budget_entry_details` → CASCADE; `import_rows.budget_entry_id` → SET NULL) |
| Indeks `budget_entries` | PK; UNIQUE `(nomor_urut, tahun, opd_id)`; `(status, tahun, opd_id)`; `(tahun, status, opd_id)`; `(tahun, opd_id, subkegiatan_id)`; `submitted_at`; indeks FK |
| Tipe nominal | `kua_ppas_*`, `rapbd_*`: BIGINT; `harga_satuan`, `jumlah`: BIGINT UNSIGNED; `volume`: DECIMAL(15,2). Tidak ada FLOAT untuk uang. |
| Nullable | `rapbd_program/kegiatan/subkegiatan` boleh NULL (Draft belum lengkap); KUA-PPAS NOT NULL |
| Soft delete | `budget_entries` dan tabel master memakai `deleted_at`; rekap mengabaikan baris terhapus |

## 3. Integritas data (MySQL, data aktual)

| Pemeriksaan | Jumlah masalah |
|---|---|
| Usulan yatim → OPD / Program / Kegiatan / Subkegiatan | 0 / 0 / 0 / 0 |
| Usulan mengacu master yang soft-deleted | 0 |
| Hierarki tidak cocok (Kegiatan↔Program, Subkegiatan↔Kegiatan, Program↔OPD) | 0 / 0 / 0 |
| Rincian yatim / rincian milik usulan terhapus | 0 / 0 |
| Riwayat verifikasi yatim / import_rows yatim / notifikasi yatim | 0 / 0 / 0 |
| Duplikat Tahun+OPD+Subkegiatan (aktif) | 0 |
| Duplikat nomor urut per Tahun+OPD | 0 |
| Duplikat username/email (case-insensitive) | 0 |
| Status tidak dikenal | 0 |
| Diajukan tanpa `submitted_at` | 0 |
| Diputus tanpa `verified_by/at` | 0 |
| Diputus tanpa riwayat verifikasi yang cocok | 0 |
| Disetujui tanpa rincian | 0 |
| `rapbd_subkegiatan` ≠ Σ rincian | 0 |
| Rincian `jumlah` ≠ ROUND(volume × harga) | 0 |
| Nominal negatif | 0 |
| Pagu Program berbeda antar-usulan | 0 |
| Operator tanpa OPD | 0 |
| Password bukan bcrypt | 0 |
| Periode dibuka | 1 (Tahap II, 2026-11-30 s.d. 2026-12-31) |
| Token lebih lama dari 8 jam (kini tidak berlaku) | 12. Pembersihan opsional dengan `sanctum:prune-expired`, perlu persetujuan. |

### Jumlah baris (saat audit)

users 4 · opds 6 · programs 5 · kegiatans 6 · subkegiatans 8 · indikators 33 · budget_entries 1 (Disetujui) · budget_entry_details 1 · verification_histories 1 · import_histories 0 · activity_logs 132 · notifications 2 · personal_access_tokens 12.

## 4. Konsistensi aturan anggaran

- Pagu Subkegiatan = Σ rincian, dihitung server dengan bcmath half-up (FASE 4). Terverifikasi 0 selisih.
- Persetujuan diblokir bila hierarki tidak valid, rincian kosong, total ≠ pagu, atau pagu RAPBD kosong (FASE 5).
- Rekap menghitung Program/Kegiatan sekali dan tidak menjumlahkan antar-tingkat (FASE 6). Diuji pada dataset yang totalnya diketahui dan pada 1.000 usulan.

## 5. Backup

Uji backup non-destruktif berhasil:
- `mysqldump --single-transaction --routines --triggers` menghasilkan berkas lengkap (31 `CREATE TABLE`, penanda "Dump completed").
- Kredensial dibaca dari konfigurasi lewat berkas opsi sementara yang langsung dihapus.

Uji **restore belum dijalankan** karena perlu persetujuan, termasuk bila targetnya database terpisah. Prosedur lengkap ada di `FASE-7-DEPLOYMENT-GUIDE.md` §7.

## 6. Kesimpulan

Database **konsisten**: tidak ada data yatim, duplikat, ketidaksesuaian status, maupun selisih nominal. Tidak ada migrasi destruktif.
