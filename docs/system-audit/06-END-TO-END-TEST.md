# 06 · End-to-End Test

Simulasi memakai **data uji di database testing** (`Fase7AuditTest::test_complete_business_flow_from_master_data_to_recap`), bukan data anggaran resmi. Semua permintaan memakai login dan token asli.

## Alur 13 langkah

| # | Langkah | Hasil aktual | Status |
|---|---|---|---|
| 1 | Admin mengubah master Program | 200, tersimpan | PASS |
| 2 | Admin membuat akun Operator | 201 | PASS |
| 3 | Operator login | token diterbitkan | PASS |
| 4–5 | Operator input + rincian, simpan Draft | 201, total rincian 315.000.002 dihitung server | PASS |
| 6 | Operator ajukan; ajukan lagi | 200 Diajukan; kedua kalinya 409 | PASS |
| 7 | Verifikator melihat antrean | usulan ada di `status=Diajukan` | PASS |
| 8 | Verifikator mulai periksa | 200, notifikasi ke operator | PASS |
| 9 | Kembalikan tanpa catatan / dengan catatan | 422 / 200 Dikembalikan | PASS |
| 10 | Operator memperbaiki | 200 (saat Diajukan sempat terkunci, 422) | PASS |
| 11 | Ajukan ulang lalu disetujui; keputusan ulang | 200 Disetujui; 409 | PASS |
| 12 | Masuk rekap | `recap/opd` & dashboard = 315.000.002 | PASS |
| 13 | Pimpinan melihat; mencoba ubah/verifikasi | 200 baca; 403 tulis | PASS |
| Audit trail | log aktivitas + riwayat verifikasi + notifikasi | Buat, Ajukan, Mulai Pemeriksaan, Ubah tercatat; riwayat [Dikembalikan, Disetujui]; ≥3 notifikasi | PASS |

## Modul import Excel (database testing, `ExcelImportTest` + `Fase7AuditTest`)

| Uji | Hasil | Status |
|---|---|---|
| Upload valid → pratinjau → konfirmasi | Draft + rincian tersimpan; riwayat Selesai | PASS |
| Format salah (bukan .xlsx, berkas teks bernama .xlsx, makro, berkas rusak) | Ditolak 422 berdasarkan isi berkas | PASS |
| Berkas kosong / tanpa data | Ditolak | PASS |
| Sheet atau header tidak lengkap | Ditolak dengan nama kolom | PASS |
| Data tidak valid (kode master, relasi, nominal, Jumlah ≠ Volume×Harga) | Sel ditandai + saran | PASS |
| Duplikat (dalam berkas & dengan database) | Ditolak; data lama tidak ditimpa | PASS |
| Ada baris salah → konfirmasi | Ditolak; 0 data tersimpan | PASS |
| Gagal saat menyimpan | Rollback penuh, status Gagal | PASS |
| 2.000 baris (maksimum) | Pratinjau 6,1 dtk, tanpa penyimpanan | PASS |
| Riwayat, laporan kesalahan, pembatalan, hak akses pengunggah | Sesuai | PASS |

## Modul verifikasi (`VerificationWorkflowTest`, 10 test)

Daftar dan filter, detail (rincian, cek integritas, riwayat), mulai periksa, persetujuan (diblokir bila total rincian ≠ pagu), pengembalian (alasan ≥ 5 karakter), status terkunci, riwayat tidak dapat diubah, hanya Verifikator yang berwenang: **PASS**.

## Dashboard & rekapitulasi (hitung ulang)

Dataset dengan total yang diketahui (`RecapReportingTest`): Disetujui KUA 500.000 → RAPBD 570.000 (+14%); semua status 670.000; Program dihitung sekali (3.700.000); distribusi PN 85,07% + 14,93%; filter gabungan 270.000 (−10%); KUA 0 → persentase "-"; Operator tidak melihat OPD lain; volume 1.000 usulan cocok dengan hitungan manual. **PASS**.

Data MySQL aktual (1 usulan Disetujui) dibandingkan dengan dashboard: KUA Rp 4.000.000.000, RAPBD Rp 25.755.542, selisih −99,36%. Sama dengan SQL langsung. **PASS**.

## Ekspor laporan

| Uji | Hasil | Status |
|---|---|---|
| Excel: berkas dibuka & isinya dibaca (PhpSpreadsheet) | Jumlah baris = pratinjau; TOTAL = 570.000 = pratinjau; freeze pane, auto filter, format "Rp" | PASS |
| PDF: berkas `%PDF`, isi HTML berisi total pratinjau; PDF 90 baris dibuka | 7 halaman, header tabel berulang, "Halaman X dari Y", judul, tanggal, kop | PASS |
| 11 varian laporan (MySQL, browser) | Semua 200; total sama dengan pratinjau | PASS |
| Filter laporan (OPD, status, prioritas, tingkat) | Total menyempit sesuai filter | PASS |
