# Implementation Plan — RAPBD/RKA Perubahan 2026

**Companion to:** `docs/AUDIT_REPORT.md`
**Mode:** FASE 1 deliverable — plan only, no code changes yet.
**Constraint:** Preserve existing frontend design, layout, colors, components, UX. No frontend rebuild. Add API client layer only where needed.

---

## Guiding Principles

1. **Frontend untouched except API wiring.** All pages/components stay. Replace in-memory state mutations with API calls behind the existing `AppContext` shape where possible.
2. **Backend is new.** Create `backend/` (Laravel) alongside `frontend/` (move current root into `frontend/` or keep root as frontend and add `backend/`). Recommend: keep current root as frontend, add `backend/` directory.
3. **Non-destructive migrations.** Additive only; seeders for initial data; never drop columns/tables in production migrations.
4. **Role + OPD enforcement on the server.** Frontend `canAccessRoute` becomes a UX hint only; backend is authoritative.
5. **Modular, tested per feature.** Each phase ends with `php artisan test` (backend) + `npm run lint`/`npm run build` (frontend) green.
6. **No mock data as storage.** Seeders populate initial master data; runtime reads/writes go through API.

---

## Phase Overview

| Phase | Name | Deliverable | Depends on |
|---|---|---|---|
| 0 | Repo restructure | `backend/` scaffold, frontend untouched | — |
| 1 | Database & migrations | All tables + seeders (hashed passwords) | 0 |
| 2 | Auth & authorization | Login, Sanctum session, role/OPD guards, rate limit, CSRF | 1 |
| 3 | Master data API | CRUD endpoints for all master entities + audit log | 2 |
| 4 | Budget entries API | Save/verify/delete/import-history + OPD scoping + notifications | 3 |
| 5 | Import Excel API | Server-side parse/validate/store + history | 4 |
| 6 | Reporting API | Server-generated Excel/PDF | 4 |
| 7 | Frontend API integration | Replace in-memory mutations with API calls; keep UI | 2–6 |
| 8 | Settings/periods/logs/users/roles API | Admin endpoints | 3 |
| 9 | Hardening & tests | Security review, feature tests, E2E smoke, deploy config | 7,8 |
| 10 | Cutover | Remove mock data from runtime, remove `switchRoleForDemo`, finalize | 9 |

---

## Phase 0 — Repo Restructure

- Create `backend/` with `composer create-project laravel/laravel`.
- Keep frontend at repo root (or move to `frontend/` and update CI). Recommend keeping root as frontend to avoid breaking the existing Vite setup; add `backend/` sibling.
- Add root `README.md` section pointing to both. Add `.gitignore` entries for `backend/vendor`, `backend/.env`.
- Verify `npm run build` still passes (no changes).
- **Exit criteria:** both `npm run dev` and `php artisan serve` run independently.

## Phase 1 — Database & Migrations

- Create migrations for all tables in `AUDIT_REPORT.md §6` (users, roles, permissions, role_permissions, tahun_anggaran, opds, prioritas_*, programs, kegiatans, subkegiatans, indikators, budget_entries, submission_periods, verification_histories, import_histories, import_rows, activity_logs, notifications, settings).
- Add soft deletes (`deleted_at`) to master + budget_entries; `activity_logs` append-only (no soft delete).
- Add indexes + unique constraints + FKs (RESTRICT on referenced master data, CASCADE on pure children).
- Seeders: roles, permissions, role_permissions matrix, 4 demo users with `Hash::make('pemda2026')` (dev only, documented), master data from `mockData.ts` values, AppConfig → `settings` table.
- **Exit criteria:** `php artisan migrate:fresh --seed` succeeds; `php artisan test` (smoke) green.

## Phase 2 — Auth & Authorization

- Install Laravel Sanctum; configure SPA cookie auth for the Vite dev origin.
- Endpoints: `POST /api/login` (throttled), `POST /api/logout`, `GET /api/me`.
- Middleware: `auth:sanctum`, `role:...`, `opd.scope` (injects OPD filter into queries based on user role).
- Policies: `BudgetEntryPolicy`, `MasterDataPolicy`, etc. — OPERATOR may only touch own-OPD entries; VERIFIKATOR cannot create/edit entries; PIMPINAN read-only on reports/rekap/data-list.
- Rate limiting: login 5/min per IP; global API 60/min per user.
- CSRF: Sanctum cookie + `X-XSRF-TOKEN` header (Vite proxy or CORS allowlist).
- Frontend: add `src/lib/api.ts` (fetch wrapper with credentials + CSRF), `src/context/AuthContext` (or extend AppContext) to call `/api/login`, store user from `/api/me`; remove `switchRoleForDemo` from production build (keep behind `import.meta.env.DEV` if needed, then delete).
- **Exit criteria:** login works end-to-end; role switching via URL/console is rejected by API (403).

## Phase 3 — Master Data API

- REST endpoints for each master entity: `GET/POST/PUT/DELETE /api/master/{entity}` with pagination, search, filter by tahun/opd/status.
- Soft-delete on DELETE; restore endpoint for ADMIN.
- Audit log entry on every create/update/delete (via service).
- Validation via `FormRequest` per entity (kode unique per tahun, required fields, FK existence).
- Frontend: `MasterDataPage.tsx` calls API instead of `set*List`; keep UI.
- **Exit criteria:** all master CRUD works through API; tests per entity.

## Phase 4 — Budget Entries API

- Endpoints: `GET /api/budget-entries` (paginated, filtered by status/opd/tahun/search), `POST`, `PUT /{id}`, `DELETE /{id}` (draft only), `POST /{id}/verify` (approve/return), `POST /{id}/submit` (draft→diajukan).
- `saveBudgetEntry` logic moved to `BudgetEntryService`: assign `nomor_urut` via DB (transaction), validate hierarchy FKs, enforce OPD boundary, write audit log + notification on status change.
- `runAutoCheck` becomes a server endpoint or stays client-side as UX hint (recommend: keep client-side hint + server re-validates on submit).
- `verifyBudgetEntry` writes a `verification_histories` row and updates entry; notifies operator.
- **Exit criteria:** full input→submit→verify→return flow works via API.

## Phase 5 — Import Excel API

- `POST /api/import/budget` accepts multipart file; validates mime/size; parses with PhpSpreadsheet; validates headers + rows; returns preview payload with per-row errors.
- `POST /api/import/budget/commit` persists valid rows (transaction), creates `import_histories` + `import_rows`, audit log.
- Frontend: `ImportExcelPage.tsx` uploads file, shows server-returned preview, inline fixes re-validate via `POST /api/import/validate-row`, commit calls commit endpoint. Keep UI.
- **Exit criteria:** import flow works end-to-end; invalid files rejected server-side.

## Phase 6 — Reporting API

- `GET /api/reports/excel?type=...&filters=...` returns generated xlsx (Laravel Excel).
- `GET /api/reports/pdf?type=...` returns PDF (DomPDF).
- Frontend: `ReportsPage.tsx` triggers download links; keep `window.print()` as convenience.
- **Exit criteria:** all 8 report types generate server-side.

## Phase 7 — Frontend API Integration

- Replace `AppContext` state mutations with API calls; keep state as cache for UI responsiveness (optimistic updates optional).
- Add loading/error states wired to real async using existing `LoadingState`/`ErrorState`.
- Remove all `INITIAL_*` from runtime except as fallback seeds (dev).
- Add `VITE_API_BASE_URL` to `.env.example`.
- **Exit criteria:** app fully functional against backend; no in-memory-only domain data.

## Phase 8 — Settings / Periods / Logs / Users / Roles API

- Endpoints for `users`, `roles`, `permissions`, `submission_periods`, `activity_logs` (read-only + filter), `settings` (AppConfig).
- Frontend `SettingsPage.tsx` wired to API.
- **Exit criteria:** admin settings fully persisted.

## Phase 9 — Hardening & Tests

- Security review: OWASP top 10 (auth, injection, file upload, rate limit, headers, CORS).
- Feature tests (Pest) for each module: auth, master CRUD, budget entry lifecycle, import, reports, OPD boundary (cross-OPD access must return 403).
- Frontend: add Vitest for `utils/format.ts` and pure helpers; keep `tsc --noEmit`.
- E2E smoke (Playwright optional) for login→input→submit→verify.
- Deploy config: Nginx/Apache vhost, queue worker (if async import), storage link for uploads.
- **Exit criteria:** test suite green; security checklist signed off.

## Phase 10 — Cutover

- Remove `mockData.ts` from runtime (keep as seeder reference only, or delete after seeders verified).
- Remove `switchRoleForDemo` entirely.
- Seed user `PIMPINAN` → **Kepala Badan / Kepala BKAD** (nama & NIP riil, `opdId` = OPD BKAD); ganti nama instansi dari `[ NAMA APLIKASI ]` / `Pemerintah Daerah Kabupaten — Bappeda & BPKAD` via settings.
- Final `npm run build` + `php artisan test` + smoke test.
- **Exit criteria:** production-ready build, no mock data in bundle.

---

## Per-Feature Test Checklist (apply to each phase)

- [ ] Backend feature tests pass (`php artisan test`).
- [ ] Frontend type-check passes (`npm run lint`).
- [ ] Frontend build passes (`npm run build`).
- [ ] Manual smoke of affected module in browser.
- [ ] OPD boundary verified (operator cannot read/write other OPD data) where applicable.
- [ ] Audit log entry created for mutating actions.
- [ ] No regression in unrelated modules.

---

## Risks & Mitigations

| Risk | Mitigation |
|---|---|
| Frontend state shape tightly coupled to mock data | Keep `AppContext` interface stable; swap implementation behind it |
| OPD scoping bugs | Centralize in `opd.scope` middleware + policy; test cross-OPD access explicitly |
| Import performance | Queue large imports; keep synchronous for small files with timeout |
| Data migration from mock → DB | Seeders reuse mockData values; provide a one-off import script if needed |
| Frontend build breaks due to API env | Add `VITE_API_BASE_URL` with sensible default; proxy in dev |

---

## Decision Points for User Review

1. **Repo layout:** keep frontend at root + `backend/` sibling (recommended) vs. `frontend/`+`backend/`.
2. **Auth mechanism:** Sanctum cookie (recommended for SPA) vs. JWT.
3. **Monetary type:** `BIGINT` (recommended, matches frontend) vs. `DECIMAL(18,2)`.
4. **Import processing:** synchronous (simpler) vs. queued (scalable) — recommend synchronous for ≤5k rows, queued above.
5. **Real app/instansi name** to replace `[ NAMA APLIKASI ]`.
6. **Role enum rename**: keep `PIMPINAN` as technical role code (label ditampilkan sebagai "Kepala Badan") atau rename ke `KEPALA_BADAN` di `UserRole`, `mockData.ts`, `AppContext.tsx`, semua page yang cek role, dan DB tabel `roles` (hanya jika diputuskan; impacts lebih besar, di FASE 10 cutover).

---

## Approval

On approval of this plan + `AUDIT_REPORT.md`, FASE 2 begins with Phase 0 (repo restructure) and Phase 1 (migrations). No frontend source will be modified until Phase 7.
