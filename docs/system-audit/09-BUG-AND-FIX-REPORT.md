# 09 · Bug & Fix Report

Status: A-1, A-2, A-3 **diperbaiki** (disetujui pengguna, 2026-12-07). A-4 s.d. A-8 menunggu keputusan.

| ID | Tingkat | Masalah | Penyebab | Dampak | Bukti | Rencana perbaikan | Aman tanpa ubah aturan bisnis? |
|---|---|---|---|---|---|---|---|
| A-1 | MEDIUM | Pimpinan melihat tab Pengguna, Periode Pengisian, Konfigurasi di Pengaturan; diklik menuju halaman error | `subTabs` di `SettingsPage.tsx` tidak disaring berdasarkan permission | Tombol tanpa fungsi, membingungkan pengguna; tidak ada kebocoran data (backend & rute menolak) | Browser: klik "Pengguna" → "Halaman ini tidak tersedia untuk peran Anda" | **DIPERBAIKI**: tab disaring dengan `canAccessRoute`; bar tab disembunyikan bila hanya satu. Test: `src/lib/permissions.test.ts` (3). Browser: Pimpinan langsung melihat Log tanpa tab lain. | Ya |
| A-2 | LOW | Filter `status` terlewati saat `search` dipakai di daftar periode | `orWhere` tanpa closure di `SubmissionPeriodController::index` | Hasil filter salah bagi klien API (frontend tidak terdampak) | `?search=Tahap&status=Ditutup` → 3 data, seharusnya 1 | **DIPERBAIKI**: pencarian dibungkus closure + wildcard `%`/`_` di-escape. Test: `test_period_search_does_not_bypass_the_status_filter`. MySQL: `?search=Tahap&status=Ditutup` kini hanya Tahap I. | Ya |
| A-3 | LOW | Tambah dan ubah periode tidak tercatat di log aktivitas | Hanya `destroy` yang menulis log | Jejak audit perubahan jadwal tidak lengkap | Telaah kode | **DIPERBAIKI**: log "Tambah/Ubah/Buka/Tutup Periode Pengisian" berisi nilai lama & baru (hanya field yang berubah; simpan tanpa perubahan tidak dicatat). Test: `test_adding_and_changing_periods_is_logged`. | Ya |
| A-4 | LOW | Token kedaluwarsa menumpuk (15) | Tidak ada pembersihan terjadwal | Tabel membesar (bukan risiko akses, token sudah tidak berlaku) | DB audit | Jadwalkan `sanctum:prune-expired --hours=24` | Menghapus baris, **perlu persetujuan** |
| A-5 | LOW | Kode tak terpakai: `src/data/mockData.ts`, endpoint `/reports/rekap` & `/roles` | Sisa fase awal | Beban perawatan; tidak berdampak ke pengguna | Pencarian impor & pemanggilan | Hapus berkas/endpoint | Menghapus kode, **perlu persetujuan** |
| A-6 | LOW | `xlsx` advisory high | Dependency frontend | Rendah (hanya menulis) | `npm audit` | Pindahkan ekspor Daftar Data ke server, hapus `xlsx` | Ya, tapi perubahan sedang |
| A-7 | LOW | Password minimal 6 karakter | Validasi `min:6` | Akun lebih mudah ditebak | Telaah kode | Naikkan ke 8+ | Kebijakan, **perlu persetujuan** |
| A-8 | INFO | Nama aplikasi placeholder; `APP_DEBUG` lokal; akun demo seeder | Konfigurasi | Hanya berdampak bila dibawa ke produksi | – | Checklist go-live | – |

Tidak ada bug **CRITICAL** maupun **HIGH** yang ditemukan pada fungsi aplikasi.

Bug yang sudah diperbaiki di fase sebelumnya (tercatat di `FASE-7-FINAL-TESTING.md`): masa berlaku token, error 500 tanpa header Accept, overflow di mobile, cache `index.html`, total pencarian Rekap OPD, ukuran PDF, upload di PHP-CGI.
