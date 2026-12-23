# 08 · Performance Audit

## Kondisi pengukuran

Laptop pengembang (Windows 11), Apache 2.4 + PHP-CGI 8.5 (Laragon), MySQL 8.0.30 lokal, panel browser Chromium, login Pimpinan. Data MySQL: 1 usulan, 141 log. Median dari 3 percobaan, 2026-12-07.

## Hasil di MySQL (data aktual)

| Pengukuran | Waktu | Ukuran |
|---|---|---|
| Muat halaman (DOMContentLoaded / load) | 64 / 66 ms | bundle 307 kB gzip (cache 1 tahun) |
| `GET /me` | 79 ms | 0,9 KB |
| `GET /dashboard/summary` | 99 ms | 1,2 KB |
| `GET /budget-entries?per_page=10` | 78 ms | 3,1 KB |
| `GET /recap/opd` | 97 ms | 3,0 KB |
| `GET /recap/hierarki` | 88 ms | 1,7 KB |
| `GET /reports/preview?type=status` | 82 ms | 2,0 KB |
| `GET /activity-logs?per_page=20` | 92 ms | 11,8 KB |
| Ekspor Excel | 156 ms | 7,7 KB |
| Ekspor PDF | 648 ms | 26,9 KB |

## Hasil volume (database testing)

| Skenario | Hasil | Status |
|---|---|---|
| 1.000 usulan + 1.000 rincian: rekap OPD, dashboard, prioritas, rincian | 0,01–0,02 dtk; total tepat | PASS |
| Hierarki 1.000 usulan | 0,16 dtk | PASS |
| Ekspor Excel 1.000 baris | 3,2 dtk | PASS |
| Pratinjau import 2.000 baris | 6,1 dtk | PASS |
| PDF 90 baris (7 halaman) | ~1 dtk | PASS |
| N+1: jumlah query tidak bertambah dari 3 ke 48 usulan (7 endpoint) | ≤ 16 query | PASS |
| Pagination server | Semua daftar besar (usulan, rekap OPD, pratinjau, log, import) | PASS |

Catatan: angka volume diukur di SQLite in-memory. Angka di MySQL produksi dengan data nyata perlu diukur ulang saat UAT. Rekomendasi opsional: *code-splitting* frontend dan pembatasan Excel > 10.000 baris dengan *streaming*.
