# FASE 6 · Rekapitulasi Anggaran & Sistem Laporan

Tanggal: 2026-12-02 · Laravel 13 (PHP 8.5) · React 19 + Vite · MySQL 8 (Laragon) · dompdf 3.1.2

Dokumen ini mencatat modul rekapitulasi, jenis laporan, rumus, sumber data, endpoint, struktur Excel/PDF, hasil pengujian, masalah yang ditemukan, dan pekerjaan yang belum selesai. Deployment produksi **tidak** dilakukan.

---

## 1. Pemeriksaan awal

- FASE 4 (input & pengajuan) dan FASE 5 (import & verifikasi) sudah selesai dan teruji, sehingga FASE 6 dapat dikerjakan.
- Yang sudah ada sebelumnya:
  - `GET /reports/rekap` menyediakan rekap per prioritas, Program, Kegiatan, Subkegiatan, dan perbandingan.
  - Dashboard sudah ada, tetapi nominalnya menjumlahkan semua status menjadi satu angka.
  - Ekspor Excel dibuat di browser (`xlsx`), dan PDF hanya lewat `window.print()`.
  - Belum ada rekap per OPD, filter gabungan, hierarki bertingkat, maupun PDF dari server.
- Data KUA-PPAS tersimpan di setiap usulan (`kua_ppas_program/kegiatan/subkegiatan`). Perbandingan dihitung dari data asli, tanpa angka buatan.
- Setiap usulan memiliki **tepat satu** PN, PP, dan PK (kolom FK tunggal). Karena itu, rekap prioritas tidak berisiko menghitung satu usulan dua kali.
- Logo instansi belum tersedia di proyek; yang ada hanya ikon aplikasi generik. PDF memakai identitas teks dari Pengaturan, dan **tidak** dibuat logo baru.

### Keputusan bisnis (disetujui pengguna, 2026-12-02)

| Topik | Keputusan |
|---|---|
| Library PDF | `barryvdh/laravel-dompdf` ^3.1 (dependency baru, disetujui) |
| Total anggaran OPD | Jumlah pagu **Subkegiatan** (= total rincian). Pagu Program/Kegiatan ditampilkan terpisah. |
| KUA-PPAS = 0 | Persentase **tidak dihitung** (tampil "-") dengan keterangan "KUA-PPAS 0, persentase tidak dapat dihitung". Aturan lama (100%) diganti. |
| Cakupan status default | Angka utama = **Disetujui**; total Draft, Diajukan, Dikembalikan selalu ditampilkan terpisah dengan label. |

---

## 2. Modul rekapitulasi

| Modul | Lokasi UI | Isi |
|---|---|---|
| Dashboard rekapitulasi | Dashboard | Total OPD, Program, Kegiatan, Subkegiatan (master aktif TA); jumlah pengajuan, Draft, menunggu, dikembalikan, disetujui; total pagu (status utama) dan pagu per status; grafik per prioritas, status, distribusi per OPD (KUA vs RAPBD); tabel ringkasan per OPD |
| Rekap OPD | Rekapitulasi › Rekap OPD | No, nama OPD, jumlah Program/Kegiatan/Subkegiatan/usulan, KUA-PPAS, total anggaran, persentase, status pengajuan; pencarian, sorting, paginasi server, modal detail (hierarki), ekspor Excel/PDF |
| Rekap prioritas | Rekap Nasional / Provinsi / Kabupaten | Kode, nama, jumlah OPD/Program/Kegiatan/Subkegiatan, KUA-PPAS, RAPBD, distribusi (%) |
| Rekap Program / Kegiatan / Subkegiatan | tab masing-masing | Pagu per tingkat; Program/Kegiatan diberi tanda bila pagu berbeda antar-usulan |
| Rekap hierarki | Rekap Hierarki | Program → Kegiatan → Subkegiatan → usulan → rincian, dibuka bertingkat, dengan indikator per tingkat |
| Perbandingan | Perbandingan Pagu | KUA-PPAS vs RAPBD per OPD / Program / Kegiatan / Subkegiatan / usulan |
| Laporan | Laporan (Export Excel / PDF / Cetak) | 9 jenis laporan, filter, pratinjau server, unduh Excel/PDF, cetak pratinjau |

**Filter** (dipakai bersama oleh Rekapitulasi dan Laporan, dan dapat digabung):
- tahun anggaran (mengikuti pemilih tahun global);
- status;
- OPD;
- Prioritas Nasional → Provinsi → Kabupaten (bertingkat);
- Program → Kegiatan → Subkegiatan (bertingkat).

Tersedia tombol **Reset Filter**. Setiap perubahan filter memicu permintaan baru ke backend.

---

## 3. Rumus & aturan agregasi

Semua perhitungan ada di satu kelas, `app/Http/Controllers/Api/RecapQuery.php`. Dashboard, halaman Rekapitulasi, pratinjau laporan, Excel, dan PDF semuanya memakai kelas ini, sehingga hasilnya tidak mungkin berbeda.

| Aturan | Rumus / perilaku |
|---|---|
| Pagu Subkegiatan | `SUM(rapbd_subkegiatan)` per usulan (sama dengan total rincian, dihitung server sejak FASE 4) |
| Total OPD | `SUM(pagu Subkegiatan)` usulan OPD tersebut |
| Total prioritas | `SUM(pagu Subkegiatan)` usulan dengan prioritas tersebut. Satu usulan hanya punya satu prioritas per tingkat, sehingga jumlah semua baris = total cakupan. |
| Distribusi (%) | `RAPBD prioritas ÷ Σ RAPBD seluruh baris pada filter × 100`; bila basis 0 → "-" |
| Pagu Program / Kegiatan | Tercatat berulang di setiap usulan, sehingga dihitung **sekali** per Program/Kegiatan (`MAX`). Bila nilai antar-usulan berbeda → `konsisten = false` dan diberi catatan. |
| Hierarki | Induk menampilkan pagu tingkatnya sendiri dan **tidak** menjumlahkan anak. Subkegiatan = jumlah usulannya. Total laporan per OPD hanya menjumlahkan baris Subkegiatan. |
| Antar-tingkat | Program + Kegiatan + Subkegiatan **tidak pernah** dijumlahkan menjadi satu angka |
| Selisih | `RAPBD Perubahan − KUA-PPAS` |
| Persentase perubahan | `Selisih ÷ KUA-PPAS × 100%`, dibulatkan 2 desimal |
| Pembagian nol | KUA-PPAS = 0 → persentase `null` ("-"), selisih tetap tampil |
| RAPBD kosong | Selisih dan persentase `null`, keterangan "RAPBD Perubahan belum diisi" |
| Keterangan | Naik / Turun / Tetap (+ catatan khusus di atas) |
| Presisi | Nominal Rupiah = bilangan bulat (BIGINT) dan dijumlahkan di MySQL. Tidak ada float untuk uang; persentase saja yang dibulatkan. |

### Aturan status

- Filter status: `Disetujui` (default), `Diajukan`, `Dikembalikan`, `Draft`, `non_draft`, `semua`.
- Angka utama mengikuti filter. **Ringkasan per status** (jumlah, KUA-PPAS, RAPBD) selalu disertakan dengan label masing-masing di layar, Excel, dan PDF.
- Laporan *Status Pengajuan* memakai default `semua`, karena tujuannya memantau seluruh status.
- `GET /dashboard/summary` kini juga mengikuti `status` (default Disetujui). `status=semua` mengembalikan perilaku lama, yaitu semua status dijumlahkan.

### Hak akses

- Operator **selalu** dikunci ke OPD-nya di server. Parameter `opd_id` lain diabaikan, termasuk untuk dashboard, rekap, hierarki, pratinjau, dan ekspor.
- Admin, Verifikator, dan Pimpinan melihat seluruh OPD. Semua endpoint FASE 6 hanya membaca data (GET), sehingga Pimpinan tetap read-only.
- Total tidak pernah dihitung di browser; frontend hanya menampilkan angka dari API.

---

## 4. Sumber data

| Data | Tabel |
|---|---|
| Usulan, pagu, status, prioritas, hierarki | `budget_entries` (tanpa yang soft-deleted) |
| Rincian | `budget_entry_details` |
| Nama master | `opds`, `prioritas_*`, `programs`, `kegiatans`, `subkegiatans`, `indikators` |
| Verifikator & tanggal | `users`, `budget_entries.submitted_at/verified_at` |
| Identitas laporan | `settings` (`instansi_name`, `app_name`, `app_subtitle`) |

---

## 5. Endpoint API (`/api/v1`, Bearer Sanctum, peran ADMIN/OPERATOR/VERIFIKATOR/PIMPINAN)

Parameter filter bersama: `tahun` (wajib), `status`, `opd_id`, `prioritas_nasional_id`, `prioritas_provinsi_id`, `prioritas_kabupaten_id`, `program_id`, `kegiatan_id`, `subkegiatan_id`.

| Metode & path | Fungsi |
|---|---|
| `GET /dashboard/summary?tahun&status` | Statistik dashboard; tambahan `total_program`, `total_kegiatan`, `total_subkegiatan`, `nominal_per_status`, `per_opd`, `nominal.selisih/pct` |
| `GET /recap/opd?…&search&sort&direction&page&per_page` | Rekap per OPD (paginasi + sorting di SQL), `totals` (mengikuti pencarian), `status_summary` |
| `GET /recap/hierarki?…` | Pohon Program → Kegiatan → Subkegiatan → usulan (rincian per usulan diambil lewat `GET /budget-entries/{id}`) |
| `GET /reports/preview?type&tingkat&…&page&per_page` | Pratinjau laporan, `meta` (judul, kolom, total, filter, ringkasan status, catatan) + baris per halaman |
| `GET /reports/export?type&tingkat&format=xlsx\|pdf&…` | Unduh Excel/PDF dari builder yang sama (throttle 30/menit, dicatat di log aktivitas) |
| `GET /reports/rekap` (lama) | Tetap tersedia; aturan persentase kini sama dengan FASE 6 |

---

## 6. Jenis laporan

| # | `type` | Judul | Orientasi PDF |
|---|---|---|---|
| 1 | `opd_semua` | Rekapitulasi Seluruh OPD | Landscape |
| 2 | `opd_detail` (wajib `opd_id`) | Rekapitulasi per OPD (hierarki) | Landscape |
| 3 | `prioritas` (`tingkat=nasional\|provinsi\|kabupaten`) | Rekapitulasi Prioritas | Landscape |
| 4 | `program` | Rekapitulasi Program | Landscape |
| 5 | `kegiatan` | Rekapitulasi Kegiatan | Landscape |
| 6 | `subkegiatan` | Rekapitulasi Subkegiatan | Landscape |
| 7 | `rincian` | Rincian Anggaran | Landscape |
| 8 | `status` | Status Pengajuan | Landscape |
| 9 | `perbandingan` (`tingkat=opd\|program\|kegiatan\|subkegiatan\|usulan`) | Perbandingan KUA-PPAS dan RAPBD Perubahan | Landscape |

Laporan dengan ≤ 6 kolom otomatis dicetak portrait. Saat ini semua jenis memiliki lebih dari 6 kolom.

### Struktur Excel (`RecapExcel`)

- Baris judul: nama instansi, judul laporan, dan keterangan rumus (digabung selebar tabel).
- Blok info: setiap filter (tahun, status, dan filter lain yang aktif) serta "Dibuat: tanggal WIB oleh pengguna".
- Header tabel tebal dengan latar gelap, **freeze pane** di bawah header, dan **auto filter**.
- Format sel:
  - Rupiah: `"Rp" #,##0`, nilai negatif berwarna merah;
  - persen: `0.00"%"`;
  - tanggal: `dd/mm/yyyy hh:mm` (WIB);
  - kode: disimpan sebagai teks.
- Baris **TOTAL** di bawah tabel, diikuti ringkasan per status dan catatan aturan.
- Lebar kolom disesuaikan dengan isi (maks. 60), *rows to repeat* untuk cetak, dan *fit to width*.

### Struktur PDF (`resources/views/reports/pdf.blade.php`)

- Kop berisi identitas instansi dan aplikasi (dari Pengaturan), judul, keterangan rumus, info filter, serta tanggal pembuatan.
- Tabel dengan header gelap; **header berulang** di setiap halaman (`thead { display: table-header-group }`) dan baris tidak terpotong di tengah.
- Rupiah ditulis `Rp 1.234.567` atau `-Rp …`; baris Program/Kegiatan tebal dan diberi indentasi.
- Baris **TOTAL**, ringkasan per status, dan catatan.
- Footer di setiap halaman: aplikasi · judul · dicetak tanggal/jam WIB oleh pengguna, serta **"Halaman X dari Y"**.
- Font DejaVu Sans dengan *font subsetting* (±27 KB per laporan kecil); resource remote dinonaktifkan.
- Batas 3.000 baris per PDF. Di atas batas itu, server menolak dengan 422 dan menyarankan Excel.

---

## 7. Perubahan database & dependency

| Perubahan | Keterangan |
|---|---|
| Migrasi `2026_12_02_023453_add_recap_indexes_to_budget_entries_table` | Indeks `(tahun, status, opd_id)` dan `(tahun, opd_id, subkegiatan_id)` untuk agregasi; aditif, sudah dijalankan di MySQL |
| `composer.json` | `barryvdh/laravel-dompdf: ^3.1` (dompdf 3.1.2), disetujui pengguna |
| Data | Tidak ada data anggaran yang diubah. Pengujian E2E hanya membaca, kecuali pencatatan "Ekspor Laporan" di log aktivitas (lihat bagian 9). |

---

## 8. Hasil pengujian

### Otomatis

| Suite | Hasil |
|---|---|
| Backend PHPUnit (SQLite in-memory, terpisah dari MySQL) | **99 test, 673 assertion, lulus** |
| `RecapReportingTest` (baru, 14 test) | Dataset dengan total yang diketahui (lihat di bawah) |
| `IntegrationApiTest` | Disesuaikan: tes dashboard lama kini meminta `status=semua` secara eksplisit |
| Frontend Vitest | 15 test, lulus |
| `tsc --noEmit` | lulus |
| `npm run build:laravel` | berhasil |

Dataset uji: 5 usulan TA 2026 di 2 OPD, 4 status, KUA-PPAS 0 pada satu usulan, RAPBD kosong pada satu usulan, ditambah 1 usulan TA 2025 yang tidak boleh ikut terhitung. Yang diverifikasi:

- Total Disetujui KUA 500.000 → RAPBD 570.000, selisih 70.000 (14%); semua status: RAPBD 670.000.
- Program dihitung sekali: 1.200.000 + 2.500.000 = 3.700.000 (bukan per usulan).
- Rekap OPD: jumlah Program/Kegiatan/Subkegiatan, status per OPD, OPD tanpa usulan, pencarian (total ikut pencarian), sorting, dan paginasi.
- Filter gabungan (OPD + PK + Program + Kegiatan) mempersempit semua angka (300.000 → 270.000, −10%).
- Prioritas: jumlah PN = total cakupan (670.000), distribusi 85,07% + 14,93%.
- Hierarki: induk tidak menjumlahkan anak; indikator dan jumlah rincian tersedia.
- Program dengan pagu berbeda antar-usulan ditandai tidak konsisten.
- Perbandingan: +25%, −10%, Tetap, KUA 0 → persentase null, RAPBD kosong → null.
- Hak akses: operator dikunci ke OPD sendiri di rekap, dashboard, pratinjau, dan hierarki; tanpa login → 401.
- Excel: total RAPBD di berkas = total pratinjau = 570.000; jumlah baris sama; freeze pane, auto filter, dan format Rp sesuai.
- PDF: berkas `%PDF`, attachment, HTML yang dirender memuat total pratinjau, dan header berulang.
- Validasi: jenis laporan salah, `opd_detail` tanpa OPD, format salah, dan status salah → 422.

### E2E browser (`http://localhost/App_anggaran`, Apache + MySQL)

Data MySQL saat uji: 1 usulan Disetujui (DISDIKBUD, KUA Rp 4.000.000.000, RAPBD Rp 25.755.542, 1 rincian 122 × Rp 211.111).

| Pemeriksaan | Hasil |
|---|---|
| Dashboard vs query SQL langsung | Sama: KUA Rp 4.000.000.000, RAPBD Rp 25.755.542, selisih −Rp 3.974.244.458 (−99,36%), Program Rp 12,9 M; grafik per PN, status, dan OPD tampil |
| Rekap OPD: 6 OPD, sorting, pencarian, total | Sesuai (ditemukan dan diperbaiki: total belum mengikuti pencarian) |
| Detail OPD → hierarki → rincian | Program 12,9 M · Kegiatan 10 M · Subkegiatan 25.755.542 · rincian 122 × 211.111 |
| Rekap Nasional | PN-01 = 100,00%, PN lain 0 |
| 11 varian laporan × pratinjau/Excel/PDF | Semua 200; RAPBD pratinjau = berkas; nama berkas sesuai judul |
| Laporan Status Pengajuan | Default "Semua status", tanggal diajukan/diputus dan verifikator tampil |
| PDF 90 baris (data sintetis, tanpa menulis DB) | 7 halaman, header berulang, nomor "Halaman X dari 7", ±1 detik |
| Console browser | Tidak ada error |

---

## 9. Masalah yang ditemukan & keterbatasan

1. **Total Rekap OPD tidak mengikuti pencarian (sudah diperbaiki).** Footer "TOTAL seluruh hasil filter" sebelumnya tetap menampilkan total semua OPD. Kini total dihitung dari OPD hasil pencarian, dan sudah diuji.
2. **Ukuran PDF 860 KB (sudah diperbaiki)** karena font tertanam penuh. Setelah *font subsetting* aktif, ukurannya ±27 KB.
3. **Format angka negatif** di PDF diseragamkan menjadi `-Rp …` seperti di layar. Tanda "+" pada kolom Distribusi (%) dihilangkan karena porsi distribusi tidak punya arah.
4. **Composer macet** di tahap akhir (audit jaringan) saat memasang dompdf. Paket sudah terpasang dan lock sudah ditulis; constraint ditetapkan `^3.1`, lalu autoload dan package discovery dijalankan ulang.
5. **Perubahan perilaku dashboard.** Nominal kini mengikuti status (default Disetujui), tidak lagi mencampur semua status. Seluruh tampilan diberi label status.
6. **Log aktivitas dari pengujian.** Uji ekspor di browser (sebagai Verifikator) dan pembuatan berkas contoh (atas nama Kepala Badan) menambah baris "Ekspor Laporan XLSX/PDF" di `activity_logs`. Tabel ini *append-only*, sehingga baris tersebut tetap ada sebagai jejak audit.
7. **Logo instansi** belum tersedia di proyek, sehingga PDF hanya memuat identitas teks. Logo bisa ditambahkan nanti bila berkas resminya diberikan.
8. **Batas PDF 3.000 baris**; laporan yang lebih besar diarahkan ke Excel.
9. **Kelengkapan data uji MySQL.** Hanya ada 1 usulan, sehingga uji volume besar di MySQL belum dilakukan. Uji volume dilakukan dengan PDF sintetis dan uji otomatis.
10. `src/lib/reports.ts` (hook rekap FASE 3) dihapus karena tidak dipakai lagi; seluruh halaman memakai `src/lib/recap.ts`.

## 10. Belum selesai / di luar cakupan

- Deployment produksi (fase berikutnya).
- Logo instansi resmi di kop PDF (menunggu berkas).
- Opsional: cache hasil rekap untuk data sangat besar, ekspor Excel *streaming* per *chunk* untuk ratusan ribu baris rincian, dan pemisahan bundle frontend (peringatan Vite > 500 kB).

**Status FASE 6:** seluruh perhitungan diuji terhadap dataset yang totalnya diketahui dan terhadap data MySQL aktual. Pratinjau, Excel, dan PDF terbukti memakai angka yang sama, dan tidak ada kesalahan nominal yang tersisa. FASE 6 siap untuk lingkungan lokal.
