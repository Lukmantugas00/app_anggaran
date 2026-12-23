# FASE 7 · User Acceptance Test (UAT)

Dokumen ini dipakai pengguna sebenarnya (Admin, Operator OPD, Verifikator/TAPD, Pimpinan) untuk menerima aplikasi sebelum go-live. Jalankan di lingkungan staging atau produksi yang **belum** berisi data resmi, atau di salinan database. Gunakan akun UAT, bukan akun demo seeder.

Kolom **Hasil** diisi `Sesuai` / `Tidak sesuai` (dengan catatan). Kolom **Status uji teknis** berisi hasil FASE 7 oleh tim pengembang (otomatis dan browser). Kolom itu bukan pengganti UAT.

## Data persiapan

- [ ] 1 akun per peran: Admin, Operator OPD A, Operator OPD B, Verifikator, Pimpinan.
- [ ] Master data minimal: 2 OPD, 1 PN → PP → PK, 1 Program per OPD dengan Kegiatan, Subkegiatan, dan indikator.
- [ ] Periode pengajuan berstatus Dibuka dengan rentang tanggal yang mencakup hari uji.
- [ ] Berkas Excel dari tombol **Unduh Template** (diisi 2 usulan).

## A. Autentikasi

| No | Skenario | Langkah | Hasil yang diharapkan | Status uji teknis | Hasil | Paraf |
|---|---|---|---|---|---|---|
| A1 | Login benar | Masuk dengan username/email + password | Dashboard sesuai peran | PASS | | |
| A2 | Password salah | Masuk dengan password keliru | Pesan "Email/username atau kata sandi salah." | PASS | | |
| A3 | Akun tidak terdaftar | Masuk dengan identitas tidak terdaftar (mis. NIP) | Pesan sama seperti A2 | PASS | | |
| A4 | Akun nonaktif | Admin menonaktifkan akun, akun itu mencoba masuk | Pesan akun nonaktif; sesi aktif akun itu ikut keluar | PASS | | |
| A5 | Logout | Klik Logout lalu tombol Back di browser | Kembali ke halaman login, data tidak tampil | PASS | | |
| A6 | Sesi berakhir | Biarkan login > 8 jam atau hapus token | Otomatis ke login dengan pesan sesi berakhir | PASS | | |
| A7 | URL langsung tanpa login | Buka `…/api/v1/budget-entries` di tab baru | Respons 401 (tidak ada data) | PASS | | |

## B. Admin

| No | Skenario | Hasil yang diharapkan | Status uji teknis | Hasil | Paraf |
|---|---|---|---|---|---|
| B1 | Tambah/ubah/nonaktifkan pengguna (Operator wajib OPD) | Tersimpan; validasi muncul bila OPD kosong | PASS | | |
| B2 | Kelola master data (tambah, ubah, hapus yang belum dipakai) | Tersimpan; master yang sudah dipakai tidak bisa dihapus | PASS | | |
| B3 | Atur periode pengajuan | Status Dibuka + tanggal berlaku | PASS | | |
| B4 | Lihat data seluruh OPD, rekap, laporan, log aktivitas | Semua OPD tampil | PASS | | |
| B5 | Isi nama aplikasi & instansi di Konfigurasi | Tampil di judul, laporan, dan PDF | PASS | | |

## C. Operator OPD

| No | Skenario | Hasil yang diharapkan | Status uji teknis | Hasil | Paraf |
|---|---|---|---|---|---|
| C1 | Input usulan + rincian, simpan draft | Total rincian = Pagu RAPBD Subkegiatan; draft tersimpan | PASS | | |
| C2 | Validasi form (kosongkan field wajib, nominal negatif, hierarki salah) | Pesan kesalahan per field dalam Bahasa Indonesia | PASS | | |
| C3 | Ajukan; klik Ajukan dua kali | Status Diajukan; tidak terjadi pengajuan ganda | PASS | | |
| C4 | Ubah data berstatus Diajukan/Disetujui | Ditolak (terkunci) | PASS | | |
| C5 | Lihat status & riwayat usulan | Riwayat mencatat setiap langkah | PASS | | |
| C6 | Coba buka data OPD lain (filter/URL) | Tidak tampil | PASS | | |
| C7 | Import Excel valid → pratinjau → konfirmasi | Draft terbentuk beserta rincian; riwayat import "Selesai" | PASS | | |
| C8 | Import Excel bermasalah (kode salah, Jumlah ≠ Volume×Harga, duplikat, berkas bukan Excel, kosong) | Ditolak; sel bermasalah ditandai; laporan kesalahan dapat diunduh; tidak ada data tersimpan | PASS | | |
| C9 | Perbaiki usulan yang dikembalikan lalu ajukan ulang | Status kembali Diajukan | PASS | | |

## D. Verifikator / TAPD

| No | Skenario | Hasil yang diharapkan | Status uji teknis | Hasil | Paraf |
|---|---|---|---|---|---|
| D1 | Lihat antrean, filter OPD/tanggal | Pengajuan Diajukan tampil | PASS | | |
| D2 | Buka detail: rincian, cek integritas, riwayat; klik Mulai Periksa | Operator mendapat notifikasi "sedang diperiksa" | PASS | | |
| D3 | Kembalikan tanpa catatan / catatan < 5 karakter | Ditolak dengan pesan | PASS | | |
| D4 | Kembalikan dengan catatan | Status Dikembalikan; operator mendapat notifikasi | PASS | | |
| D5 | Setujui | Status Disetujui; data terkunci; masuk rekap | PASS | | |
| D6 | Putuskan pengajuan yang sudah diputus | Ditolak: "sudah diputus oleh …" | PASS | | |

## E. Pimpinan

| No | Skenario | Hasil yang diharapkan | Status uji teknis | Hasil | Paraf |
|---|---|---|---|---|---|
| E1 | Lihat dashboard, rekapitulasi, laporan | Data seluruh OPD tampil | PASS | | |
| E2 | Tidak ada tombol ubah/hapus/verifikasi; akses langsung API tulis ditolak | Read-only (403) | PASS | | |

## F. Rekapitulasi & laporan

| No | Skenario | Hasil yang diharapkan | Status uji teknis | Hasil | Paraf |
|---|---|---|---|---|---|
| F1 | Bandingkan angka dashboard dengan hitungan manual dari daftar usulan Disetujui | Sama persis | PASS | | |
| F2 | Rekap OPD: cari, urutkan, halaman, detail OPD | Total mengikuti filter/pencarian | PASS | | |
| F3 | Rekap prioritas N/P/K: jumlah semua baris = total cakupan | Tidak ada penghitungan ganda | PASS | | |
| F4 | Rekap hierarki: buka sampai rincian | Pagu Program/Kegiatan tidak menjumlahkan anak | PASS | | |
| F5 | Perbandingan KUA-PPAS vs RAPBD | Selisih & persentase benar; KUA 0 → "-" | PASS | | |
| F6 | Filter gabungan (OPD + prioritas + program + status) lalu Reset | Angka menyempit sesuai filter; reset mengembalikan | PASS | | |
| F7 | Unduh Excel dan PDF tiap jenis laporan | Berkas terbuka; total sama dengan pratinjau; PDF berheader & bernomor halaman | PASS | | |
| F8 | Ringkasan per status | Draft, Diajukan, Dikembalikan, Disetujui terpisah | PASS | | |

## G. Tampilan

| No | Skenario | Hasil yang diharapkan | Status uji teknis | Hasil | Paraf |
|---|---|---|---|---|---|
| G1 | Buka di desktop, tablet, ponsel | Tidak ada tampilan terpotong; tabel dapat digeser | PASS | | |
| G2 | Navigasi sidebar ke semua menu sesuai peran | Tidak ada halaman kosong/tombol mati | PASS | | |

## Keputusan penerimaan

| Peran | Nama | Keputusan (Diterima / Diterima dengan catatan / Ditolak) | Tanggal | Tanda tangan |
|---|---|---|---|---|
| Admin | | | | |
| Operator OPD | | | | |
| Verifikator/TAPD | | | | |
| Pimpinan | | | | |

Catatan temuan UAT:

| No | Skenario | Temuan | Prioritas | Tindak lanjut |
|---|---|---|---|---|
| | | | | |
