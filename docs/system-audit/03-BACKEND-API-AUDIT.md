# 03 · Backend API Audit

92 route di bawah `/api/v1`. Semua route selain `POST /login` memakai `auth:sanctum`, ditambah middleware `role:` per grup (`routes/api.php`). Pengujian berjalan di database testing lewat HTTP: **116 test / 933 assertion PASS** (setelah perbaikan). Request GET juga diuji langsung terhadap aplikasi lokal.

## Hasil per kelompok endpoint

| Kelompok | Method & URL | Auth/Role | Validasi | Status | Bukti |
|---|---|---|---|---|---|
| Autentikasi | `POST /login`, `POST /logout`, `GET /me` | publik (throttle 5/mnt) / token | 422 bahasa Indonesia | PASS | `Fase7AuditTest` |
| Dashboard | `GET /dashboard/summary` | 4 role, Operator dibatasi OPD | `tahun`, `status` | PASS | `RecapReportingTest` |
| Master data (9 entitas) | `GET/POST/PUT/DELETE /master/*` | baca: 4 role; tulis: ADMIN | ya; dependency guard | PASS | `IntegrationApiTest`, matriks |
| Periode | `/master/submission-periods` | tulis: ADMIN; hapus: tolak status Dibuka + log | ya | PASS (A-2, A-3 diperbaiki) | lihat bawah |
| Pengguna | `/users` | ADMIN | unik, OPD wajib Operator | PASS | `RoleRestApiTest` |
| Usulan anggaran | `/budget-entries` (CRUD, submit, history, submission-check) | Operator tulis; scope OPD | ya; total rincian dihitung server | PASS | `BudgetInputSubmissionTest` |
| Verifikasi | start-review, verification-check, verify, verification-histories | VERIFIKATOR | catatan wajib saat kembalikan; 409 keputusan ganda | PASS | `VerificationWorkflowTest` |
| Import | `/imports/*`, `/import-histories*` | Operator; riwayat juga Admin | MIME, ukuran, struktur, baris | PASS | `ExcelImportTest` (19) |
| Rekap & laporan | `/recap/opd`, `/recap/hierarki`, `/reports/preview`, `/reports/export` | 4 role, Operator dibatasi OPD | tipe, tingkat, format | PASS | `RecapReportingTest` (14) |
| Notifikasi | `/notifications*` | milik sendiri | – | PASS | IDOR test |
| Log aktivitas | `/activity-logs*` | ADMIN, PIMPINAN | – | PASS | matriks |
| Pengaturan | `GET/PUT /settings`, `GET /roles` | baca: 4 role; tulis: ADMIN | ya | PASS | |
| Health | `GET /up` | publik | – | PASS (200) | curl |

Format respons: JSON konsisten (`data`, pagination Laravel, `message`/`errors` untuk 4xx). Tanpa token → 401 JSON, termasuk request tanpa header Accept (diperbaiki di FASE 7). Error 5xx tidak menampilkan detail di frontend.

## Temuan

| ID | Endpoint | Masalah | Bukti | Tingkat | Rekomendasi |
|---|---|---|---|---|---|
| A-2 | `GET /master/submission-periods?search=&status=` | `orWhere` tanpa pengelompokan, sehingga filter status terlewati | `?search=Tahap&status=Ditutup` mengembalikan 3 periode (seharusnya 1) | Rendah | **Diperbaiki** (closure + escape wildcard), diuji |
| A-3 | `POST/PUT /master/submission-periods` | Tambah dan ubah periode tidak tercatat di log aktivitas (hapus sudah tercatat) | Telaah `SubmissionPeriodController` | Rendah | **Diperbaiki**, diuji |
| A-5 | `GET /reports/rekap`, `GET /roles`, `GET /*/{id}` (show master/log/notifikasi) | Tidak dipakai frontend | Pencarian di `src/` | Info | Endpoint lama aman dibiarkan; `/reports/rekap` dapat dihapus setelah dikonfirmasi tidak ada klien lain |

Tidak ditemukan endpoint yang memakai data dummy, endpoint tanpa pembatasan akses, atau endpoint yang menghasilkan error 5xx.
