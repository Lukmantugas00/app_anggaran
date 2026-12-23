# Audit Report — RAPBD/RKA Perubahan 2026

**Project:** `D:\app\App_anggaran` (extracted from `nama-aplikasi-rapbd-rka-perubahan-2026-nov-26-2026-9-32-52-am.zip`)
**Scope:** FASE 1 — audit only. No source code has been modified.
**Date:** 2026-11-26

---

## 1. Project Overview

| Item | Detail |
|---|---|
| Type | Frontend-only SPA (no backend, no database, no tests) |
| Stack | Vite 8 + React 19 + TypeScript 7 + Tailwind CSS 4 + Chart.js 4 + xlsx + motion (Framer) + lucide-react |
| Entry | `index.html` → `/src/main.tsx` |
| Routing | Client-side via `AppContext` (query-param `?route=`), not a router library |
| State | Single in-memory React context (`AppContext.tsx`, 723 lines) |
| Persistence | `localStorage` draft recovery only (`rapbd_wip_${fiscalYear}_${userId}`) |
| Auth | Mock — no password check; `loginWithCredentials` only matches email/username + active status |
| Tests | None (`npm test` not defined; only `npm run lint` = `tsc --noEmit`) |
| Backend | None present anywhere in the repo (no PHP/Laravel, no API calls) |

Source files audited: `src/types/budget.ts`, `src/context/AppContext.tsx`, `src/data/mockData.ts`, `src/App.tsx`, `src/components/Layout.tsx`, `src/components/NotificationCenter.tsx`, `src/components/ui/*` (12 components), `src/pages/*` (10 pages), `src/utils/format.ts`, plus scaffold config (`package.json`, `vite.config.ts`, `tsconfig.json`, `.env.example`, `metadata.json`, `README.md`, `.gitignore`).

A prior AI Studio artifact (`implementation_plan.md`) exists under `.aistudio/`; it only describes a UX simplification of the input/import flow and is not a backend plan.

---

## 2. Module Inventory

| # | Module (Route) | Page file | Notes |
|---|---|---|---|
| 1 | Dashboard | `DashboardPage.tsx` | Stat cards, charts, recent activity |
| 2 | Master — Tahun Anggaran | `MasterDataPage.tsx` | |
| 3 | Master — OPD | `MasterDataPage.tsx` | |
| 4 | Master — Prioritas Nasional/Provinsi/Kabupaten | `MasterDataPage.tsx` | 3-level hierarchy with parent linkage |
| 5 | Master — Program | `MasterDataPage.tsx` | OPD-scoped |
| 6 | Master — Kegiatan | `MasterDataPage.tsx` | Program-scoped |
| 7 | Master — Subkegiatan | `MasterDataPage.tsx` | Kegiatan-scoped |
| 8 | Master — Indikator | `MasterDataPage.tsx` | Program/Kegiatan/Subkegiatan-scoped |
| 9 | Input Data (3-step) | `InputBudgetPage.tsx` | Auto-cascade, draft auto-save, KUA→Perubahan copy, 50% delta note |
| 10 | Daftar Data | `BudgetListPage.tsx` | Paginated list, detail modal, delete draft |
| 11 | Draft | (route `data-draft`) | Filtered view of Draft-status entries |
| 12 | Import Excel | `ImportExcelPage.tsx` | Header validation, per-row revalidation, inline fix dropdowns, error report export, history tab |
| 13 | Riwayat Import | (route `data-import-history`) | Tab within ImportExcelPage |
| 14 | Verifikasi — Auto Check | `VerificationPage.tsx` | 4 auto-checks, approve/return |
| 15 | Verifikasi — Pengajuan/Menunggu/Dikembalikan/Disetujui | `VerificationPage.tsx` | Status-filtered queues |
| 16 | Rekapitulasi (Nasional/Provinsi/Kabupaten/Program/Kegiatan/Subkegiatan/Perbandingan) | `RecapitulationPage.tsx` | OPD-scoped for operators |
| 17 | Laporan Excel/PDF/Cetak | `ReportsPage.tsx` | 8 report types, Excel export + `window.print()` |
| 18 | Pengaturan — Pengguna | `SettingsPage.tsx` | |
| 19 | Pengaturan — Role | `SettingsPage.tsx` | |
| 20 | Pengaturan — Periode | `SettingsPage.tsx` | |
| 21 | Pengaturan — Log | `SettingsPage.tsx` | |
| 22 | Pengaturan — Konfigurasi | `SettingsPage.tsx` | AppConfig (opdEnabled, autoSaveDraft, aggregation rule, etc.) |

Role matrix (`canAccessRoute` in `AppContext.tsx`):
- **ADMIN**: all routes.
- **OPERATOR**: all except `master-*`, `pengaturan-*`, `verif-auto`, `verif-menunggu`.
- **VERIFIKATOR**: all except `master-*`, `data-input`, `data-draft`, `data-import`, `pengaturan-*`.
- **PIMPINAN** (pemimpin viewer, default = **Kepala Badan / Kepala BKAD**): `dashboard`, `rekap-*`, `laporan-*`, `data-list` only.

---

## 3. Mock Data Inventory

All seed data lives in `src/data/mockData.ts` (648 lines) and is loaded into React state on mount (`AppContext.tsx`). There is no fetch/API layer.

| Seed | Count | Used by |
|---|---|---|
| `INITIAL_USERS` | 4 (ADMIN, OPERATOR, VERIFIKATOR, PIMPINAN = Kepala Badan/BKAD) | Auth, settings |
| `INITIAL_CONFIG` | 1 AppConfig | Settings |
| `INITIAL_TAHUN_ANGGARAN` | 3 | Master data, entries |
| `INITIAL_OPD` | 5 | Master data, entries |
| `INITIAL_PRIORITAS_NASIONAL` | 4 | Hierarchy cascade |
| `INITIAL_PRIORITAS_PROVINSI` | 4 (parent → nasional) | |
| `INITIAL_PRIORITAS_KABUPATEN` | 5 (parent → provinsi) | |
| `INITIAL_PROGRAM` | 5 (OPD-scoped) | |
| `INITIAL_KEGIATAN` | 6 (program-scoped) | |
| `INITIAL_SUBKEGIATAN` | 8 (kegiatan-scoped) | |
| `INITIAL_INDIKATOR` | 13 (program/kegiatan/subkegiatan) | |
| `INITIAL_BUDGET_ENTRIES` | 8 | Daftar/Verifikasi/Rekap/Laporan |
| `INITIAL_IMPORT_HISTORY` | 2 | Riwayat Import |
| `INITIAL_LOGS` | 7 | Pengaturan Log |
| `INITIAL_NOTIFICATIONS` | 4 | Notification center |
| `INITIAL_PERIODS` | 3 | Pengaturan Periode |

Data model types are defined in `src/types/budget.ts` (250 lines): `UserAccount`, `TahunAnggaranItem`, `MasterPrioritasItem`, `MasterProgramItem`, `MasterKegiatanItem`, `MasterSubkegiatanItem`, `MasterIndikatorItem`, `MasterOpdItem`, `BudgetEntry`, `ImportHistoryRecord`, `ActivityLog`, `AppNotification`, `SubmissionPeriod`, `AppConfig`, `AutoCheckResult`, `BudgetAllocationValues`.

**Conclusion:** Mock data is the only storage. On reload, all edits are lost (except localStorage draft recovery). No persistence layer exists.

---

## 4. Broken / Non-Conforming Features

1. **No persistence of any domain data.** All CRUD (master data, budget entries, users, periods, config, logs, notifications, import history) lives in React state. Browser refresh wipes everything except the in-progress draft in localStorage. The "Draft" module is just a status filter, not a persistence tier.
2. **No API integration.** Grep for `fetch(`, `XMLHttpRequest`, `axios`, `$.ajax` across `src/` returned zero matches. There is no HTTP client anywhere.
3. **Draft auto-save is browser-local only.** `InputBudgetPage.tsx` writes to `window.localStorage` under `rapbd_wip_${fiscalYear}_${userId}`. Recovery prompt on reopen. This is not a server-side draft and is per-browser.
4. **ID generation is client-side and non-unique across clients.** New records use `bdg-<timestamp>`, `bdg-imp-<timestamp>-<idx>`, `log-<timestamp>-<rand>`. Collisions and ordering issues are inevitable with multiple users.
5. **Nomor urut (`nomorUrut`) is assigned client-side.** Not a DB sequence; can collide or skip.
6. **Import Excel is entirely client-side.** `xlsx` parses in the browser; validation, inline fixes, and commit all happen in memory. No server-side validation, no file storage, no audit.
7. **Reports are client-side.** Excel export builds in browser; PDF = `window.print()`. No server-generated documents.
8. **No real search/pagination on the server.** `Pagination` component slices in-memory arrays.
9. **`switchRoleForDemo` allows instant role switching** in the UI (demo affordance) — must not ship to production.
10. **No tests.** No test runner, no test files, no CI. `lint` only type-checks.
11. **No error boundaries / loading states wired to real async.** `LoadingState`/`ErrorState` components exist but are not connected to any async data source.
12. **App name/instansi are placeholders** (`[ NAMA APLIKASI ]`, `Pemerintah Daerah Kabupaten — Bappeda & BPKAD`) in `metadata.json`, `index.html`, and `INITIAL_CONFIG`.

---

## 5. Security Findings

| # | Severity | Finding | Location |
|---|---|---|---|
| S1 | Critical | **No password verification.** `loginWithCredentials` matches email/username + active status only; never compares a password. `UserAccount` has no `passwordHash` field. Default password `pemda2026` is hardcoded in `LoginPage.tsx` state. | `AppContext.tsx:240-256`, `types/budget.ts:68-79`, `LoginPage.tsx:10` |
| S2 | Critical | **Role enforcement is 100% client-side.** `canAccessRoute` is a pure function in the browser; trivially bypassable (route param `?route=`, console, devtools). No backend guard exists. | `AppContext.tsx:281-304` |
| S3 | Critical | **No authentication token/session.** `currentUser` is a React state object; no JWT/cookie/session. Refresh = logged out. | `AppContext.tsx:133` |
| S4 | High | **No CSRF protection** (no backend at all). | n/a |
| S5 | High | **No rate limiting** on login or any endpoint. | n/a |
| S6 | High | **OPD boundary not enforced.** Operator data scoping is done in UI (filtering lists by `opdId`); a user can manipulate client state to see other OPDs' data. Backend must enforce row-level scoping. | `RecapitulationPage`, `BudgetListPage`, `ReportsPage` |
| S7 | High | **No audit trail persistence.** `logs` is in-memory; `addLog` prepends to state. No immutable server-side log. | `AppContext.tsx:160` |
| S8 | Medium | **File upload (Excel) processed client-side only** — no server validation, no malware/size checks, no storage. | `ImportExcelPage.tsx` |
| S9 | Medium | **No input sanitization / server-side validation.** All validation is client-side Zod-free custom code; bypassable. | All pages |
| S10 | Medium | **Plaintext demo credentials exposed** in seed data and UI default password. | `mockData.ts`, `LoginPage.tsx` |
| S11 | Low | **No HTTPS/CORS/headers config** (frontend-only Vite dev server). | `vite.config.ts` |
| S12 | Low | **`switchRoleForDemo` ships a role-switcher** that must be removed for production. | `AppContext.tsx:268-279` |

---

## 6. Database Relation Mapping (MySQL)

Proposed relational schema (to be implemented in FASE 2 via Laravel migrations). All tables: `id` (UUID or auto-increment PK), `created_at`, `updated_at`, `deleted_at` (soft delete where noted), indexes on FKs and query columns, unique constraints where applicable.

### Core / Auth
- `users` (id, name, username UNIQUE, email UNIQUE, nip, password_hash, role_id FK→roles, opd_id FK→opds NULL, status, last_login_at, timestamps, soft delete)
- `roles` (id, code UNIQUE: ADMIN/OPERATOR/VERIFIKATOR/PIMPINAN, name, description, timestamps)
- `permissions` (id, code UNIQUE, name, module, timestamps)
- `role_permissions` (role_id, permission_id, PK composite, FKs) — many-to-many

### Master Data
- `tahun_anggaran` (id, tahun UNIQUE, keterangan, status ENUM Aktif/Arsip, timestamps, soft delete)
- `opds` (id, kode UNIQUE, nama, singkatan, kepala_opd, status, timestamps, soft delete)
- `prioritas_nasional` (id, kode, nama, deskripsi, tahun, status, timestamps, soft delete)
- `prioritas_provinsi` (id, kode, nama, deskripsi, tahun, prioritas_nasional_id FK, status, timestamps, soft delete)
- `prioritas_kabupaten` (id, kode, nama, deskripsi, tahun, prioritas_provinsi_id FK, status, timestamps, soft delete)
- `programs` (id, kode, nama, urusan, opd_id FK, tahun, status, timestamps, soft delete)
- `kegiatans` (id, kode, nama, program_id FK, tahun, status, timestamps, soft delete)
- `subkegiatans` (id, kode, nama, kegiatan_id FK, satuan_default, tahun, status, timestamps, soft delete)
- `indikators` (id, kode, tingkat ENUM, referensi_id, nama, target, satuan, tahun, timestamps, soft delete) — polymorphic FK to program/kegiatan/subkegiatan

### Budget / Operations
- `budget_entries` (id, nomor_urut, tahun, opd_id FK, prioritas_nasional_id FK, prioritas_provinsi_id FK, prioritas_kabupaten_id FK, program_id FK, indikator_program_id FK, kegiatan_id FK, indikator_kegiatan_id FK, subkegiatan_id FK, indikator_subkegiatan_id FK, kua_ppas_program, kua_ppas_kegiatan, kua_ppas_subkegiatan, rapbd_program NULL, rapbd_kegiatan NULL, rapbd_subkegiatan NULL, catatan_operator, catatan_verifikator NULL, sumber_dana, pelaksana_opd, status ENUM, created_by FK→users, verified_by FK→users NULL, verified_at NULL, timestamps, soft delete)
- `budget_allocations` (optional normalization of kua/rapbd values if a 1:N model is preferred; default keeps them as columns on `budget_entries` per existing type)
- `submission_periods` (id, tahap, mulai, selesai, status, keterangan, timestamps)
- `verification_histories` (id, budget_entry_id FK, verifier_id FK, decision, notes, timestamps) — audit of every approve/return
- `import_histories` (id, file_name, uploaded_by FK, uploaded_at, total_rows, valid_rows, invalid_rows, status, timestamps)
- `import_rows` (optional: id, import_history_id FK, row_number, raw_data JSON, status, error_message, budget_entry_id FK NULL)
- `activity_logs` (id, timestamp, user_id FK, user_name (denormalized), user_role, action, module, detail, severity, category, record_id NULL, record_label NULL, target_route NULL, timestamps) — append-only, no soft delete
- `notifications` (id, user_id FK, title, message, timestamp, read_at NULL, target_route NULL, record_id NULL, record_number NULL, status_change NULL, actor_name NULL, type, timestamps)

### Key constraints
- FKs with `ON DELETE RESTRICT` for master data referenced by entries; `ON DELETE CASCADE` only for pure child/audit rows where appropriate.
- Unique: `(kode, tahun)` on master tables; `(username)`, `(email)` on users; `(nomor_urut, tahun, opd_id)` on budget_entries (or DB sequence).
- Indexes: FK columns, `status`, `opd_id`, `tahun`, `created_by`, `verified_by`, `timestamp`.
- Soft delete (`deleted_at`) on master data and budget entries (recoverable); hard delete only via admin purge job.
- All monetary values stored as `BIGINT` (Rupiah, no decimals) or `DECIMAL(18,2)` — recommend `BIGINT` to match frontend integer parsing.
- Timestamps in UTC; display formatted to `id-ID` on the client.

---

## 7. Architecture Needs (Backend)

- **Framework:** Laravel (PHP) REST API, separate from the Vite frontend (or as a monorepo `backend/` + `frontend/`).
- **Pattern:** Clean architecture — `Controller` → `Service` (business logic) → `Model` (Eloquent) + `FormRequest` (validation) + `Resource` (serialization). No business logic in controllers.
- **Auth:** Laravel Sanctum (SPA cookie-based) or JWT; password hashing via `Hash::make` (bcrypt/argon2); login throttling (rate limit); session/cookie with CSRF token for SPA.
- **Authorization:** Policies/Gates per role + OPD scoping middleware; never trust client role claims.
- **Validation:** `FormRequest` with rules mirroring frontend; server is source of truth.
- **File upload:** Excel import validated server-side (mime, size, header schema), stored temporarily, processed in a queued job or synchronous service, audit recorded.
- **Audit:** Immutable `activity_logs` written by a service/middleware; never deletable via API.
- **Notifications:** Created server-side on status transitions (approve/return); delivered via polling or websocket.
- **Reporting:** Server-side Excel/PDF generation (Laravel Excel, DomPDF) for authoritative documents; frontend print remains for convenience.
- **Config:** `AppConfig` moved to a `settings` table or `config` endpoint; editable only by ADMIN.
- **Testing:** PHPUnit/Pest feature tests per module; frontend keeps `tsc --noEmit` + (add) Vitest unit tests for utils.
- **Migrations:** Non-destructive, additive only; seeders for initial master data and demo users (with hashed passwords).

---

## 8. Out of Scope for FASE 1

- No source code edits, no migrations, no API, no tests added. This report + `IMPLEMENTATION_PLAN.md` only.
- Frontend design/layout/colors/components/UX must be preserved in FASE 2+ (no rebuild).
- No invented financial rules; aggregation rule (`terpisah_konfirmasi` vs `subkegiatan_saja`) stays as-is until business confirms.

---

## 9. Recommended Next Step

Review this report and `IMPLEMENTATION_PLAN.md`. On approval, proceed to FASE 2 (backend scaffold + DB migrations + auth) without touching frontend source except to add an API client layer.
