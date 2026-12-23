# FASE 7 · Deployment Guide

Panduan ini disusun dari konfigurasi proyek yang sebenarnya. Server, domain, IP, dan kredensial produksi **belum diberikan**, sehingga semua nilai di bawah berupa placeholder (`<...>`) dan harus diisi oleh tim infrastruktur instansi. Tidak ada deployment otomatis yang dijalankan.

---

## 1. Arsitektur

```
Browser ──HTTPS──> Apache (mod_rewrite, mod_headers)
                     └─ DocumentRoot / Alias  -> <app>/backend/public
                          ├─ index.html + assets/   (React build, statis)
                          └─ index.php              (Laravel 13: /api/v1/*)
                                   └─ MySQL 8 (data) · storage/ (berkas privat)
```

- Satu origin: UI dan API dilayani dari folder `backend/public`, sehingga CORS tidak diperlukan.
- Frontend menghitung alamat API secara relatif dari halaman (`api/v1`). Karena itu aplikasi bisa dipasang di root domain (`https://<domain>/`) maupun sub-folder (`https://<domain>/App_anggaran/`) tanpa build ulang. `VITE_API_BASE_URL` hanya diisi bila API dipisah ke alamat lain.
- Autentikasi memakai token Bearer Sanctum (tanpa cookie sesi), dengan masa berlaku 8 jam (`SANCTUM_EXPIRATION`).
- Tidak memakai queue maupun scheduler. Semua proses (import, ekspor) berjalan sinkron.

## 2. Kebutuhan server

| Komponen | Versi | Catatan |
|---|---|---|
| PHP | ≥ 8.3 (diuji 8.5.12) | Ekstensi: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`; `gd` (disarankan, untuk dompdf/gambar) |
| Composer | 2.x (diuji 2.11) | Hanya saat instalasi/update |
| MySQL | 8.0 (diuji 8.0.30) | utf8mb4 |
| Apache | 2.4 | `mod_rewrite`, `mod_headers`; PHP lewat php-fpm/fcgid wajib meneruskan header `Authorization` |
| Node.js | ≥ 20.19 atau ≥ 22.12 (diuji 26) | **Hanya untuk build** frontend; tidak diperlukan di server bila build dibuat di mesin lain |
| Disk | ±300 MB aplikasi + ruang untuk `storage/` dan backup | Berkas import tersimpan permanen di `storage/app/private/imports` |

## 3. Menyiapkan kode

```bash
# di server (atau mesin build)
cd <app>
composer install --no-dev --optimize-autoloader --working-dir=backend
npm ci --legacy-peer-deps        # hanya di mesin build
npm run build:laravel            # menghasilkan backend/public/index.html + assets/
```

`--legacy-peer-deps` diperlukan karena ada konflik peer esbuild/Vitest (lihat FASE 4). Yang disalin ke server: seluruh folder `backend/` termasuk `public/` hasil build, **tanpa** `node_modules`.

## 4. Konfigurasi environment (`backend/.env`)

Salin `backend/.env.example` menjadi `backend/.env`, lalu isi. Jangan menyalin `.env` lokal ke produksi, dan jangan menyimpan `.env` di repositori.

| Kunci | Nilai produksi |
|---|---|
| `APP_NAME` | Nama aplikasi resmi |
| `APP_ENV` | `production` |
| `APP_DEBUG` | **`false`** (wajib) |
| `APP_KEY` | `php artisan key:generate` (hanya saat instalasi pertama; jangan diganti setelah ada data) |
| `APP_URL` | `https://<domain>[/<subfolder>]` |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `id` / `en` |
| `APP_TIMEZONE` | biarkan default UTC; tampilan & PDF memakai Asia/Jakarta |
| `LOG_CHANNEL` / `LOG_STACK` | `stack` / `daily` |
| `LOG_DAILY_DAYS` | `30` |
| `LOG_LEVEL` | `warning` |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `<dari tim infrastruktur>`. Pakai user khusus aplikasi dengan hak sebatas skema aplikasi. |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database` (bawaan; tabel sudah ada di migrasi) |
| `FILESYSTEM_DISK` | `local` (berkas privat di `storage/app/private`) |
| `SANCTUM_EXPIRATION` | `480` (menit) |
| `BCRYPT_ROUNDS` | `12` |

## 5. Instalasi pertama

```bash
cd <app>/backend
php artisan key:generate
php artisan migrate --force          # JANGAN migrate:fresh / db:wipe
# Data referensi wajib. Role/permission tidak menggandakan data bila diulang.
php artisan db:seed --class=RoleSeeder --force
php artisan db:seed --class=PermissionSeeder --force
php artisan db:seed --class=RolePermissionSeeder --force
# HANYA saat instalasi pertama: SettingSeeder menimpa nama aplikasi/instansi dan konfigurasi
# yang sudah diatur Admin bila dijalankan ulang.
php artisan db:seed --class=SettingSeeder --force
```

**Jangan** jalankan `php artisan db:seed` lengkap, `UserSeeder`, maupun seeder data contoh (OPD, Program, Kegiatan, Subkegiatan, Indikator, Prioritas, Periode, BudgetEntry) di produksi. Seeder tersebut berisi akun demo dengan password yang diketahui dan data contoh.

Buat akun admin pertama secara manual. Ganti `<...>` dan pakai password kuat yang disimpan di pengelola password instansi:

```bash
php artisan tinker
>>> App\Models\User::create(['name' => '<Nama Admin>', 'username' => '<username>', 'email' => '<email>', 'password' => '<password-kuat>', 'role_id' => 'ADMIN', 'status' => 'Aktif']);
```

Setelah itu, input data master resmi (OPD, Tahun Anggaran, Prioritas, Program, Kegiatan, Subkegiatan, Indikator, Periode) lewat menu Master Data, lalu buat akun Operator, Verifikator, dan Pimpinan lewat Pengaturan › Pengguna. Isi nama aplikasi dan nama instansi di Pengaturan › Konfigurasi.

Optimasi dan izin folder:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
# Linux: user web server harus bisa menulis storage dan bootstrap/cache
chown -R <web-user>:<web-group> storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache
```

## 6. Web server

### Apache (root domain atau VirtualHost)

```apache
<VirtualHost *:443>
    ServerName <domain>
    DocumentRoot "<app>/backend/public"
    <Directory "<app>/backend/public">
        AllowOverride All          # memakai backend/public/.htaccess
        Require all granted        # atau batasi ke jaringan instansi
    </Directory>
    SSLEngine on
    SSLCertificateFile    <path-sertifikat>
    SSLCertificateKeyFile <path-kunci>
</VirtualHost>
```

`backend/public/.htaccess` sudah berisi:
- rewrite ke `index.php`;
- penerusan header `Authorization`;
- `Cache-Control: no-cache` untuk `index.html`;
- cache 1 tahun untuk bundel ber-hash;
- header keamanan `nosniff`, `X-Frame-Options`, dan `Referrer-Policy`.

### Apache sub-folder (pola yang dipakai lokal)

Lihat `C:\laragon\etc\apache2\alias\app_anggaran.conf`: `Alias /<subfolder> "<app>/backend/public"` + `RewriteBase /<subfolder>/` + header yang sama. Pada PHP-FCGI tambahkan `FcgidPassHeader Authorization`.

### Catatan

- Folder di luar `backend/public` (termasuk `.env`, `storage`, `vendor`) **tidak boleh** dapat diakses dari web.
- Batas unggah PHP harus ≥ 6 MB: `upload_max_filesize = 8M`, `post_max_size = 10M` (aplikasi membatasi 5 MB).
- `memory_limit` ≥ 256M dan `max_execution_time` ≥ 120 untuk ekspor dan import besar.

## 7. Backup & pemulihan

### Yang dibackup

| Objek | Lokasi | Frekuensi saran |
|---|---|---|
| Database | skema MySQL aplikasi | Harian (sebelum jam kerja) + sebelum setiap update |
| Berkas import (bukti unggahan) | `backend/storage/app/private/imports/` | Harian |
| Konfigurasi | `backend/.env` | Saat berubah (simpan terenkripsi, terpisah dari backup data) |
| Kode aplikasi | rilis/tag yang dipasang | Setiap rilis |

### Backup database (diuji di FASE 7)

Gunakan berkas opsi agar password tidak muncul di riwayat perintah:

```bash
# ~/.my-backup.cnf  (izin 600)
[client]
user=<db_user>
password=<db_password>
host=<db_host>

mysqldump --defaults-extra-file=~/.my-backup.cnf --single-transaction --routines --triggers \
  --no-tablespaces --default-character-set=utf8mb4 <db_name> | gzip > backup_<db_name>_$(date +%Y%m%d_%H%M).sql.gz
```

Di Windows/Laragon: `C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe` dengan opsi yang sama. Uji FASE 7 menghasilkan dump lengkap: 31 tabel dan penanda "Dump completed".

Backup berkas:

```bash
tar -czf backup_storage_$(date +%Y%m%d).tar.gz -C <app>/backend storage/app/private
```

Penyimpanan backup:
- Salin ke lokasi kedua (server backup atau NAS instansi) di luar folder web.
- Enkripsi bila keluar dari jaringan instansi.
- Simpan 30 harian dan 12 bulanan.
- Batasi akses hanya untuk admin.

### Pemulihan (restore)

> Restore **menimpa** data. Jalankan hanya dengan persetujuan tertulis dan setelah membuat backup kondisi terakhir.

1. Hentikan akses pengguna: `php artisan down`.
2. Backup kondisi saat ini terlebih dahulu (langkah di atas).
3. Uji dulu di database terpisah:
   ```bash
   mysql --defaults-extra-file=~/.my-backup.cnf -e "CREATE DATABASE <db>_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   gunzip -c backup_<file>.sql.gz | mysql --defaults-extra-file=~/.my-backup.cnf <db>_restore_test
   ```
4. Verifikasi hasil restore: jumlah tabel 31; `SELECT COUNT(*)` tabel utama (`budget_entries`, `budget_entry_details`, `users`, `activity_logs`) sama dengan catatan backup; total pagu Disetujui sama dengan laporan terakhir.
5. Bila valid, pulihkan ke database utama (atau arahkan `DB_DATABASE` ke database hasil restore), lalu pulihkan `storage/app/private`.
6. Jalankan `php artisan migrate --force` (hanya menambah migrasi yang belum ada), `php artisan config:cache`, lalu `php artisan up`.
7. Uji login, dashboard, dan satu laporan; catat di log pemeliharaan.

Pemulihan aplikasi (kode rusak): pasang ulang rilis terakhir (§3), kembalikan `.env`, jalankan `composer install --no-dev`, `php artisan config:cache`, lalu periksa izin `storage`.

## 8. Update versi

```bash
php artisan down
# backup database + storage (§7)
# salin kode baru (backend/ + public build baru)
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

`index.html` dikirim dengan `no-cache`, sehingga pengguna langsung mendapat UI baru tanpa harus mengosongkan cache.

## 9. Checklist go-live

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, `config:cache`
- [ ] HTTPS aktif; akses dibatasi sesuai kebijakan jaringan
- [ ] Tidak ada akun/data seeder demo; admin dibuat manual dengan password kuat
- [ ] Nama aplikasi & instansi diisi (Pengaturan › Konfigurasi); logo instansi bila tersedia
- [ ] Data master resmi diinput; periode pengajuan diatur
- [ ] `storage/` dan `bootstrap/cache` dapat ditulis web server; folder lain tidak dapat diakses dari web
- [ ] Batas unggah PHP ≥ 8 MB
- [ ] Backup harian terjadwal dan **uji restore** dilakukan sekali sebelum go-live
- [ ] UAT ditandatangani (`FASE-7-USER-ACCEPTANCE-TEST.md`)
- [ ] (Opsional) jadwal `php artisan sanctum:prune-expired --hours=24`

## 10. Pemantauan & log

- Log aplikasi ada di `backend/storage/logs/laravel-YYYY-MM-DD.log` (channel daily, 30 hari).
- Log aktivitas pengguna (audit trail) ada di menu Pengaturan › Log Aktivitas (tabel `activity_logs`, tidak dapat diubah).
- Health check: `GET /up` (200 bila aplikasi hidup).
