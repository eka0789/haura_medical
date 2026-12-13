# 19 — RISK REGISTER & APPROVAL-GATED REMEDIATION PROPOSALS

**Project:** SIMRS (`HAURA MEDICAL` / `simrs-api`)  
**Audit Date:** 2026-12-13  
**Summary Counts:** **17 Findings** — `5 P0 (CRITICAL)`, `8 P1 (HIGH)`, `3 P2 (MEDIUM)`, `1 P3 (LOW)`  
**Current Approval Status:** `APPROVED & REMEDIATED (15 VERIFIED in Software/Tests/UI; 2 PARTIAL — P1-DB-01 & P1-INFRA-01 pending live MySQL/Redis & backup restore drill in hospital staging)`

---

## 1. Master Risk Register (Evidence-Based)

| Finding ID | Module | Severity | Status | Approval State | Location | Summary |
|---|---|---|---|---|---|---|
| **P0-SEC-01** | Core SIMRS API | **P0 (CRITICAL)** | **VERIFIED** | `VERIFIED` | `routes/api.php:168-180`, `EnsureClientApiKey.php` | All 11 `/api/v1/simrs/*` endpoints enforced with granular `permission:` middleware (`SimrsAuditRemediationTest`). |
| **P0-SEC-02** | API Auth | **P0 (CRITICAL)** | **VERIFIED** | `VERIFIED` | `EnsureClientApiKey.php`, `EnsureKioskOrApiAuth.php` | Sanctum `expires_at` and global `sanctum.expiration` strictly enforced (`401` verified). |
| **P0-SEC-03** | APM Kiosk | **P0 (CRITICAL)** | **VERIFIED** | `VERIFIED` | `ApmKioskPageController.php`, `EnsureKioskOrApiAuth.php`, `Kiosk.vue` | Removed static `kioskToken` prop leak; replaced with IP-bound ephemeral `X-KIOSK-SESSION` HMAC token. |
| **P0-PRIV-01** | Repo / Privacy | **P0 (CRITICAL)** | **VERIFIED** | `VERIFIED` | `sampling.json`, `sampling.normalized.json`, `bundle-C20260214000001.json`, `bpjs-medical-record.template.json` | All 14 NIK-format & 20 phone-format matches scrubbed to synthetic dummy values with valid JSON verified. |
| **P0-INT-01** | SATUSEHAT Sync | **P0 (CRITICAL)** | **VERIFIED** | `VERIFIED` | `FhirClient.php`, `SyncLogController.php`, `IntegrationSyncLog.php` | Encrypted `retry_payload` added; retry replays unmasked payload & clears on reconciliation (`SimrsAuditRemediationTest`). |
| **P1-SEC-04** | Auth / Seeder | **P1 (HIGH)** | **VERIFIED** | `VERIFIED` | `RolePermissionSeeder.php`, `routes/console.php` | Production admin password guarded via `ADMIN_INITIAL_PASSWORD` / random password; plaintext password echo removed. |
| **P1-SEC-05** | Web RBAC / SoD | **P1 (HIGH)** | **VERIFIED** | `VERIFIED` | `routes/web.php:186-251`, `RolePermissionSeeder.php` | Granular `permission:` middleware enforced on all `/simrs/*` routes (`SimrsAuditRemediationTest` SoD verified). |
| **P1-ACC-01** | Billing / Farmasi / GL | **P1 (HIGH)** | **VERIFIED** | `VERIFIED` | `BillingService.php`, `PharmacyService.php`, `KasirController.php` | Deposit-to-revenue GL (`2101->4101`), return COGS reversal + invoice credit, opname GL variance, and refund method GL verified. |
| **P1-DB-01** | Database / Concurrency | **P1 (HIGH)** | **PARTIAL (Schema/Seq VERIFIED; Prod DB Pending)** | `PARTIAL` | `2026_12_13_000020`, `DocumentNumberService.php`, `.env` | Missing FK indexes added on 5 tables + `DocumentNumberService` verified; production `.env` switch from SQLite to MySQL/PostgreSQL still pending deploy. |
| **P1-UI-01** | SIMRS Frontend | **P1 (HIGH)** | **VERIFIED** | `VERIFIED` | `Kasir.vue`, `Registrasi.vue`, `Rme.vue`, `Farmasi.vue`, `Akuntansi.vue`, `Igd.vue` | Reactive `Kasir` fixed, missing controls wired, `ConfirmActionModal` added across irreversible actions, live UI verified. |
| **P1-INT-02** | Integration / Config | **P1 (HIGH)** | **VERIFIED (Local)** | `VERIFIED` | `SyncLocalSimrsToBpjsCommand.php`, `.env.example` | Antrol sync failure dedup/backoff/5-attempt cap verified; `.env.example` DEV URL mismatch fixed. Live sandbox UAT `NOT RUN`. |
| **P1-ENV-01** | Environment / VCS | **P1 (HIGH)** | **PARTIAL (Git/Tests VERIFIED; Backup Pending)** | `PARTIAL` | `c:\Users\LENOVO\SIMRS`, `public/storage` | Git initialized on `remediation/audit-hardening-hospital-ui`, storage linked, 178 PHPUnit tests passing; offsite backup/restore drill `NOT RUN`. |
| **P1-INFRA-01** | DevOps / Docker | **P1 (HIGH)** | **PARTIAL (Compose Hardened; Infra Pending)** | `PARTIAL` | `deploy/docker-compose.yml` | Weak default MySQL passwords replaced with `:?` required env errors; staging load test & live TLS deploy `NOT RUN`. |
| **P2-UX-01** | Hospital UI/UX | **P2 (MEDIUM)** | **VERIFIED** | `VERIFIED` | `AdminLayout.vue`, `app.blade.php`, `app.css`, `Pages/Simrs/*.vue`, `Login.vue` | *Clinical Hospital Precision* UI/UX, dynamic titles, role-filtered Inertia nav (0 403s), mobile `375px` & print views verified live. |
| **P2-PRIV-02** | PII Redaction | **P2 (MEDIUM)** | **VERIFIED** | `VERIFIED` | `app/Support/Security/PiiRedactor.php` | Added clinical/PHI keys + FHIR `identifier`/`name`/`telecom` pattern masking (`SimrsAuditRemediationTest` verified). |
| **P2-PERF-01** | Performance | **P2 (MEDIUM)** | **VERIFIED (Local)** | `VERIFIED` | `SimrsDashboardController.php`, FK indexes | Dashboard GL aggregation restricted to `simrs.akuntansi.view`; 5 FK child tables indexed. Staging `50-500 VU` load test `NOT RUN`. |
| **P3-CODE-01** | Code Hygiene | **P3 (LOW)** | **VERIFIED** | `VERIFIED` | `Poli/Panggil.vue`, `Kasir.vue`, `Rme.vue`, `AdminLayout.vue` | `Poli/Panggil.vue` wired to DB `poliOptions`; unused `itemForm`/`icd9List`/`tariffs`/`trialLimit` resolved. |

---

## 2. Detailed Evidence Records (Section 2.3 Format — P0 & P1)

### `P0-SEC-01` — Complete Missing RBAC on `/api/v1/simrs/*`
- **Module:** Core SIMRS API | **Severity:** P0 (CRITICAL) | **Status:** CONFIRMED
- **File / Symbol:** `routes/api.php:56,168-180`; `App\Http\Controllers\Api\Simrs\SimrsApiController` (`lines 23-190`); `App\Http\Middleware\EnsureClientApiKey`
- **API Endpoints:** All 11 endpoints under `/api/v1/simrs/*` (`patients`, `visits`, `rme/*/soap`, `rme/*/sign`, `inpatient/admit`, `inpatient/*/discharge`, `pharmacy/.../prescriptions`, `pharmacy/.../dispense`, `billing/invoices/*/pay`, `accounting/reports`)
- **Reproduction Steps:** 1) Register a free public client account via `POST /register` (or obtain `demo` session via `POST /demo-login`). 2) Copy Sanctum token from `/client/dashboard`. 3) Send `GET /api/v1/simrs/patients` or `POST /api/v1/simrs/rme/{record}/sign` with `Authorization: Bearer <token>`.
- **Expected Behavior:** HTTP `403 Forbidden` for any role lacking explicit permission (e.g. `client`, `demo`, `kasir` calling RME).
- **Actual Behavior:** Middleware `['throttle:api', 'client.api']` only verifies user existence + daily quota; controller and services execute the clinical/financial mutation.
- **Root Cause:** No `role:` or `permission:` middleware attached to `/api/v1/simrs/*` routes and no Policy/permission check in `SimrsApiController`.
- **Recommendation:** Enforce `permission:` middleware per endpoint group (matching `RolePermissionSeeder` matrix), block `client`/`demo` roles from `/api/v1/simrs/*`, and add `SimrsSecurityAndRbacTest` negative tests (`401`/`403`).

### `P0-SEC-02` — Sanctum Token Expiration Bypassed
- **Module:** API Authentication | **Severity:** P0 (CRITICAL) | **Status:** CONFIRMED
- **File / Symbol:** `app/Http/Middleware/EnsureClientApiKey.php:151-159`; `app/Http/Middleware/EnsureKioskOrApiAuth.php:18-26`; `config/sanctum.php:53`
- **Reproduction Steps:** 1) Issue a Sanctum token whose `expires_at` is in the past or `created_at` exceeds `config('sanctum.expiration')` (`43200` min). 2) Call any `/api/v1/*` route with `X-API-KEY` or `Bearer`.
- **Expected Behavior:** HTTP `401 Unauthorized`.
- **Actual Behavior:** `PersonalAccessToken::findToken($rawToken)` returns the token record regardless of `expires_at` or `sanctum.expiration`, and middleware resolves `$accessToken->tokenable` directly.
- **Root Cause:** Manual token resolution bypasses Sanctum's `Guard` expiration validation.
- **Recommendation:** Check `$accessToken->expires_at?->isPast()` AND `config('sanctum.expiration')` against `$accessToken->created_at` inside a shared token resolver, plus update `last_used_at`.

### `P0-SEC-03` — Public Exposure of `X-KIOSK-TOKEN` on `/apm`
- **Module:** APM Kiosk | **Severity:** P0 (CRITICAL) | **Status:** CONFIRMED
- **File / Symbol:** `routes/web.php:45`; `App\Http\Controllers\Web\ApmKioskPageController::index()`; `App\Http\Middleware\EnsureKioskOrApiAuth::expectedKioskToken()`
- **Reproduction Steps:** 1) Request `GET /apm` without authentication. 2) Inspect `data-page` JSON Inertia prop `kioskToken`. 3) Replay `X-KIOSK-TOKEN` against `POST /api/apm-api/search-peserta` or `POST /api/apm-api/daftar-mandiri`.
- **Expected Behavior:** Kiosk device secret must never be embedded in unauthenticated public HTML responses.
- **Actual Behavior:** `ApmKioskPageController` injects `'kioskToken' => EnsureKioskOrApiAuth::expectedKioskToken()` into `Apm/Kiosk` Inertia props, and falls back to static `hash_hmac('sha256', 'simrs-apm-kiosk-device', APP_KEY)` when `KIOSK_TOKEN` is unset.
- **Root Cause:** Convenience pass-through of server secret to unauthenticated client page.
- **Recommendation:** Issue short-lived signed/scoped device session tokens via authenticated kiosk provisioning (or short-TTL HMAC challenge with device binding + IP allowlist / rate limiting), remove raw `expectedKioskToken()` from public `/apm` props, and require explicit `KIOSK_TOKEN` in production.

### `P0-PRIV-01` — Root JSON Files Containing NIK & Phone Patterns
- **Module:** Data Privacy (UU PDP / PMK 24) | **Severity:** P0 (CRITICAL) | **Status:** CONFIRMED
- **File / Symbol:** `bpjs-medical-record.template.json`, `bundle-C20260214000001.json`, `sampling.json`, `sampling.normalized.json`, `config/services.php:65`
- **Evidence:** `evidence/security/root-json-pii-scan.txt` (`14` NIK-pattern matches, `20` phone-pattern matches).
- **Recommendation:** Verify whether identifiers are synthetic or real patient data; replace with clearly marked synthetic dummy values (`0000000000000000` / RFC/dummy identifiers) and relocate samples to `storage/app/samples/` or `tests/Fixtures/`.

### `P0-INT-01` — SATUSEHAT Retry Replays Masked (`***`) PII Payloads
- **Module:** SATUSEHAT Integration | **Severity:** P0 (CRITICAL) | **Status:** CONFIRMED
- **File / Symbol:** `App\SatuSehat\Http\FhirClient::recordSyncLog()` (`lines 142-145`); `App\Http\Controllers\Api\SatuSehat\SyncLogController::retry()` (`lines 50-56`)
- **Reproduction Steps:** 1) Trigger a failed SATUSEHAT FHIR POST (e.g. `Patient` or `Encounter`) so `FhirClient` writes `PiiRedactor::redact($requestPayload)` into `integration_sync_logs.payload_summary['request']`. 2) Call `POST /api/v1/satu-sehat/sync-logs/{syncLog}/retry`.
- **Expected Behavior:** Retry reconstructs fresh FHIR payload from source domain records or encrypted outbox payload.
- **Actual Behavior:** `SyncLogController::retry()` sends the redacted array containing `***` / `[REDACTED]` directly to SATUSEHAT FHIR.
- **Root Cause:** `integration_sync_logs` doubles as both human-readable audit view (redacted) and retry outbox (needs unredacted payload).
- **Recommendation:** Store encrypted `retry_payload` (using Laravel `Crypt::encryptString` via model `encrypted:array` cast) or regenerate payload from local entity ID before retry, keeping `payload_summary` strictly redacted.

---

## 3. Approval-Gated Change Proposals (11-Point Format)

### Proposal Package A — Immediate P0 Security, Privacy & Integration Hardening
1. **What is wrong:** `P0-SEC-01`, `P0-SEC-02`, `P0-SEC-03`, `P0-PRIV-01`, `P0-INT-01`.
2. **Where:** `routes/api.php`, `SimrsApiController.php`, `EnsureClientApiKey.php`, `EnsureKioskOrApiAuth.php`, `ApmKioskPageController.php`, `FhirClient.php`, `SyncLogController.php`, `IntegrationSyncLog.php`, root `*.json` sample files.
3. **Root cause:** Missing permission middleware on SIMRS API, manual Sanctum token lookup ignoring expiration, public prop leak of kiosk secret, plaintext sample files, and overloaded redacted log payload for retries.
4. **Business impact:** Unauthorized PHI/RME access, expired key reuse, kiosk API abuse, Kemenkes SATUSEHAT rejection/corruption, UU PDP exposure.
5. **Patient safety impact:** Unauthorized users could alter SOAP notes, sign RME, or dispense conflicting drugs via API.
6. **Proposed solution:**
   - Add granular `permission:` middleware to `/api/v1/simrs/*` routes and check user roles/permissions inside `SimrsApiController`.
   - Enforce `expires_at` and `sanctum.expiration` in `EnsureClientApiKey` and `EnsureKioskOrApiAuth`.
   - Replace raw `kioskToken` exposure in `/apm` with authenticated kiosk device provisioning / short-lived signed session token.
   - Add encrypted `retry_payload` column on `integration_sync_logs` (or rebuild from source entity) so `SyncLogController::retry()` never sends masked `***`.
   - Sanitize & relocate root sample JSON files with explicit synthetic dummy data.
7. **Files affected:** `routes/api.php`, `app/Http/Controllers/Api/Simrs/SimrsApiController.php`, `app/Http/Middleware/EnsureClientApiKey.php`, `app/Http/Middleware/EnsureKioskOrApiAuth.php`, `app/Http/Controllers/Web/ApmKioskPageController.php`, `app/SatuSehat/Http/FhirClient.php`, `app/Http/Controllers/Api/SatuSehat/SyncLogController.php`, `app/Models/IntegrationSyncLog.php`, new migration, `tests/Feature/Simrs/*`.
8. **Database impact:** Additive nullable `retry_payload` (`longText`) column on `integration_sync_logs` + reversible `down()` migration.
9. **Regression risk:** Medium for `/apm` kiosk & existing `SimrsEndToEndWorkflowTest` / `ApmKioskIntegrationTest` if test users lack assigned permissions or kiosk token flow changes.
10. **Testing strategy:** Run full PHPUnit suite (`SimrsSecurityAndRbacTest`, `ApmKioskIntegrationTest`, `SatuSehatIntegrationTest`, new negative 401/403/expired-token/retry tests).
11. **Rollback strategy:** Dedicated Git branch commit-per-fix + `php artisan migrate:rollback --step=1`.

### Proposal Package B — P1 Accounting, Database Indexes, SoD RBAC & Sync Reliability
1. **What is wrong:** `P1-SEC-04`, `P1-SEC-05`, `P1-ACC-01`, `P1-DB-01`, `P1-INT-02`, `P2-PRIV-02`, `P2-PERF-01`.
2. **Where:** `routes/web.php`, `routes/console.php`, `RolePermissionSeeder.php`, `BillingService.php`, `PharmacyService.php`, `PatientRegistrationService.php`, `InpatientService.php`, `AccountingService.php`, `IgdController.php`, `MasterDataController.php`, `SyncLocalSimrsToBpjsCommand.php`, `PiiRedactor.php`, `.env.example`, `config/services.php`.
3. **Root cause:** Coarse `role:` routes vs granular permissions, missing GL reclassification/reversal entries, unindexed FK columns, non-atomic 4-digit numbering, unthrottled Antrol log inserts, config key conflicts.
4. **Business & Patient safety impact:** Financial statement misstatements (deposit/return/opname/refund), duplicate RM/invoice numbers under concurrency, unauthorized TTE sign-off by nurses or dispensing by doctors.
5. **Proposed solution:**
   - Replace coarse `role:` middleware on `routes/web.php` with `permission:` middleware matching `RolePermissionSeeder`.
   - Fix deposit-to-revenue reclassification (`DR 2101 / CR 4101`), pharmacy return COGS reversal + invoice item credit, stock opname GL variance posting, and refund original payment method + status check.
   - Add DB migration for missing FK indexes (`journal_lines`, `prescription_items`, `bed_transfers`, `medical_record_addendums`, `payment_proofs`) and atomic DB sequence table or collision-safe generator.
   - Guard `RolePermissionSeeder` default password behind non-production + random/env password, fix `SyncLocalSimrsToBpjsCommand` failure deduplication/backoff, unify SATUSEHAT config, expand `PiiRedactor`.
6. **Files affected:** Controllers, Services, `routes/web.php`, `routes/console.php`, `RolePermissionSeeder.php`, `PiiRedactor.php`, `config/services.php`, `.env.example`, new index/sequence migration.
7. **Database impact:** Additive indexes + optional `document_sequences` table (100% reversible).
8. **Regression risk:** Medium on accounting tests & role tests; mitigated by full accounting invariant assertions (`Total Debit == Total Credit`, `Opening + In - Out + Adj == Closing`).
9. **Testing strategy:** PHPUnit feature & unit tests for deposit settlement, return COGS reversal, opname GL, refund method, RBAC negative tests (`403`), and concurrent numbering.
10. **Rollback strategy:** Revert Git commits + `migrate:rollback`.

### Proposal Package C — Hospital-Themed Professional & Elegant UI/UX Redesign (`P1-UI-01`, `P2-UX-01`, `P3-CODE-01`)
1. **What is wrong:** `Kasir.vue` stale `activeInvoice` reactivity bug, 1-click irreversible clinical/financial actions without confirmation, missing backend UI forms (`transferPoli`, `opname`, `icd9List`, `tariffs`, `discount`/`deposit`, multi-line journals), SaaS/Gateway static header on clinical pages, 403 links in sidebar, full page reloads (`<a href>`), accessibility & mobile overflow issues.
2. **Where:** `resources/views/app.blade.php`, `resources/css/app.css`, `resources/js/Layouts/AdminLayout.vue`, `resources/js/Pages/Auth/Login.vue`, all 10 `resources/js/Pages/Simrs/*.vue`, `resources/js/Pages/Poli/Panggil.vue`, reusable UI components (`ConfirmModal.vue`, `ToastContainer.vue`, `StatusBadge.vue`).
3. **Proposed solution:** Implement the 5-stage **Clinical Hospital Precision** design system documented in `05_FRONTEND_AUDIT.md` Section 2 (80-15-5 alabaster/slate/hospital-teal palette, role-filtered Inertia `<Link>` sidebar, dynamic page titles & role badges, accessible `<label>` + inline errors, confirmation modals with `Esc` + reason input, `@media print` Resume Medis & Invoice, fix `Kasir.vue` reactivity, wire all missing clinical/pharmacy/billing/accounting controls).
4. **Database & API impact:** None (pure frontend + optional controller props for `Poli/Panggil` dynamic polikliniks).
5. **Testing & Verification:** `npm run build` clean (0 errors), browser inspection across desktop (`1440px`) and mobile (`375px`) for all key hospital roles.
6. **Rollback strategy:** Dedicated Git commit for UI/UX upgrade; easy single-commit revert.
