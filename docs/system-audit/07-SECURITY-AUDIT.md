# 07 · Security Audit

Uji non-destruktif terhadap aplikasi lokal dan database testing. Tidak ada secret, password, maupun token yang dicantumkan.

| Kategori | Uji | Hasil | Status |
|---|---|---|---|
| SQL Injection | `' OR 1=1 --`, `"; DROP TABLE…`, `%_\` di 4 endpoint pencarian; sort tidak valid | 0 hasil, tabel utuh, sort ditolak 422; raw SQL hanya memakai konstanta | PASS |
| XSS | `<script>` dalam data → PDF; `dangerouslySetInnerHTML` | Di-escape; tidak ada pemakaian berbahaya | PASS |
| CSRF | Arsitektur | Token Bearer di header, tanpa cookie sesi, sehingga tidak relevan | PASS |
| IDOR | Operator OPD 1 → usulan, riwayat, notifikasi, import milik orang lain | 403/404, data tidak berubah | PASS |
| Broken access control | 24 endpoint × 4 role | 0 pelanggaran | PASS |
| Mass assignment | Kirim `status`, `created_by`, `rapbd_subkegiatan`, `opd_id` lain | Diabaikan atau ditolak | PASS |
| Validasi backend | Semua endpoint tulis | 422 + pesan Indonesia | PASS |
| Upload | Ekstensi, MIME isi, ZIP, makro, zip bomb, 5 MB, disk privat | Ditolak sesuai aturan; berkas tidak dapat diakses dari web | PASS |
| Kebocoran data | Respons user; `.env`, `vendor`, `storage` dari web | Password/token tersembunyi; 404/403 | PASS |
| Password | bcrypt 12 rounds; 0 hash non-bcrypt | – | PASS |
| Sesi/token | Logout, nonaktif, kedaluwarsa 8 jam, token palsu | 401 | PASS |
| CORS | Hanya origin dev Vite; produksi satu origin | – | PASS |
| Rate limiting | Login 5/menit (429 terbukti), import 20, ekspor 30 | – | PASS |
| Header HTTP | `nosniff`, `X-Frame-Options`, `Referrer-Policy`, `no-cache` index.html | Aktif (curl) | PASS |
| Dependency | `composer audit`: 0 · `npm audit`: 1 high (`xlsx`, hanya untuk menulis ekspor) | – | PARTIAL (A-6) |

## Isu keamanan terbuka (tidak ada yang kritis)

| ID | Isu | Tingkat | Rekomendasi |
|---|---|---|---|
| A-6 | `xlsx` (SheetJS) memiliki advisory ReDoS/prototype pollution pada *parsing* | Rendah | Pindahkan ekspor "Daftar Data" ke server lalu hapus dependency |
| A-7 | Password minimal 6 karakter | Rendah | 8+ karakter (perubahan kebijakan, perlu persetujuan) |
| A-4 | Token kedaluwarsa tidak dibersihkan (15 baris) | Rendah | Jadwalkan `sanctum:prune-expired` (menghapus baris, perlu persetujuan) |
| A-8 | Seeder memuat akun demo dengan password diketahui; `APP_DEBUG=true` di lokal | Tinggi **hanya bila** dibawa ke produksi | Ikuti `FASE-7-DEPLOYMENT-GUIDE.md` §4–5 |
| – | Belum ada rate limit umum API | Rendah | `throttle:120,1` untuk grup terautentikasi |
