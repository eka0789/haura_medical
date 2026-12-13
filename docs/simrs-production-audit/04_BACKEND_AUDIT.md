# 04 — LARAVEL BACKEND AUDIT (PHASE 1)

**Project:** SIMRS (`HAURA MEDICAL` / `simrs-api`)  
**Audit Date:** 2026-12-13  
**Scope:** `app/Http/Controllers/`, `app/Http/Middleware/`, `app/Services/`, `app/Models/`, `routes/`, `database/seeders/`, `app/Console/Commands/`

---

## 1. Architecture & Separation of Concerns Assessment

- **Strengths:**
  - Core clinical/financial domain logic is largely encapsulated inside 6 dedicated service classes under `app/Services/Simrs/` (`PatientRegistrationService`, `MedicalRecordService`, `InpatientService`, `PharmacyService`, `BillingService`, `AccountingService`).
  - Domain services wrap multi-table writes in `DB::transaction()`, throw typed `DomainException` on business rule violations, and record immutable entries via `AuditTrailService`.
  - `MedicalRecordService::signAndLock()` computes a SHA-256 hash over clinical fields + signer ID + timestamp and locks the record so subsequent updates require an append-only `MedicalRecordAddendum`.
  - `PharmacyService::createPrescription()` checks patient allergy tags against medicine allergen tags and blocks prescribing without a clinical override reason.
  - `BillingService::pay()` supports `idempotency_key` replay protection.

- **Defects & Architectural Gaps (`CONFIRMED`):**
  1. **Controller Layer Leakage (`P2`):**
     - `IgdController::updateTriage()` (`app/Http/Controllers/Simrs/IgdController.php:67-81`) updates `Visit` directly in the controller without `DB::transaction()` or `lockForUpdate()`, bypassing service-layer state transition validation (e.g., allowing reopening a `COMPLETED` or `CANCELLED` visit).
     - `MasterDataController::storeRoom()` (`app/Http/Controllers/Simrs/MasterDataController.php:86-119`) creates a `Room` and loops to create `Bed` rows without `DB::transaction()`.
  2. **0 Dedicated FormRequest Classes for Core SIMRS:**
     - `Bpjs/` (30) and `SatuSehat/` (20) use `FormRequest` classes, whereas all 10 `Simrs\*Controller` classes and `SimrsApiController` validate inline with `$request->validate(...)`.
     - **Validation Drift (`P2`):** `RegistrasiController::storePatient()` (`line 59`) validates `'allergies' => ['nullable', 'string', 'max:300']`, whereas `SimrsApiController::storePatient()` (`line 45`) validates `'allergies' => ['nullable', 'array']`.
  3. **Coarse RBAC & Unused Granular Permissions (`P1-SEC-05`):**
     - `RolePermissionSeeder` seeds 40 granular permissions (e.g., `simrs.rme.sign`, `simrs.farmasi.dispense`, `simrs.kasir.void`, `simrs.akuntansi.close`), yet `routes/web.php:186-251` uses coarse `role:...` middleware and **zero `permission:` middleware or Laravel `Policy` classes** (`app/Policies/` does not exist).
     - Consequence:
       - `perawat` can call `POST /simrs/rme/record/{record}/sign` (medical TTE sign-off) and `POST /simrs/rme/visit/{visit}/prescription`.
       - `dokter` can call `POST /simrs/farmasi/receive-stock`, `dispense`, `return`, `opname`.
       - `manajemen` (read-only executive role per seeder) can mutate `MasterData` (`poliklinik`, `doctor`, `tariff`, `room`) and post/reverse journals or close fiscal periods.
       - `akuntansi` can add billing items, apply discounts, process payments, void, and refund in `Kasir`.
  4. **Critical Missing RBAC on `/api/v1/simrs/*` (`P0-SEC-01`):**
     - `SimrsApiController` has zero role or permission checks on all 11 clinical, pharmacy, inpatient, billing, and accounting endpoints. Any registered `client` or `demo` token can invoke them.
  5. **Accounting & Financial Logic Bugs (`P1-ACC-01`):**
     - **Deposit never recognized as revenue:** `BillingService::applyDiscountAndDeposit()` posts `DR 1101 / CR 2101`. Neither `pay()` nor `recalculate()` posts `DR 2101 / CR 4101` when deposit settles the invoice.
     - **Pharmacy Return does not reverse COGS or Invoice Item:** `PharmacyService::returnDispensed()` adds qty to latest-expiry batch instead of original dispensed batch, never posts `DR 1104 / CR 5101`, and leaves `MEDICINE` items billed on the patient invoice.
     - **Stock Opname has no GL entry:** `PharmacyService::stockOpname()` alters physical stock quantity without posting inventory variance to GL.
     - **Refund method & status flaw:** `BillingService::refundPayment()` hardcodes `method = 'CASH'` and `CR 1101` even for `TRANSFER`/`QRIS`/`BPJS` payments, and sets `status = 'REFUNDED'` even when `deposit_amount > 0`.
  6. **Sequence Generation & Concurrency (`P1-DB-01`):**
     - `PatientRegistrationService`, `InpatientService`, `PharmacyService`, `BillingService`, and `AccountingService` all generate `RM-`, `VST-`, `ADM-`, `RX-`, `INV-`, `JRN-` numbers via `lockForUpdate()` + `substr($lastNo, -4) + 1`. On SQLite (`DB_CONNECTION=sqlite`), `lockForUpdate()` is a no-op; on empty prefix or >9,999 records/month or day, numbers wrap or collide on unique constraints.
  7. **Credentials & Privacy Hardening (`P1-SEC-04`, `P2-PRIV-02`, `P0-INT-01`):**
     - `RolePermissionSeeder.php:186-193` seeds `admin@simrs.local` with password `password` even when `app()->isProduction()` is true.
     - `routes/console.php:35-52` (`subscription:create`) defaults `--password=password` and prints the plaintext password to CLI output.
     - `PiiRedactor` (`app/Support/Security/PiiRedactor.php`) does not redact `bpjs_no`, `medical_record_no`, `norm`, `email`, `emergency_contact_*`, `subjective`, `objective`, `assessment`, `plan`, `nursing_notes`, `discharge_summary`, `kiosk_token`, or `authorization`.
     - `FhirClient::recordSyncLog()` stores redacted payloads (`***`) in `integration_sync_logs`, and `SyncLogController::retry()` submits that redacted payload to SATUSEHAT (`P0-INT-01`).
  8. **Scheduler & Integration Sync Gaps (`P1-INT-02`):**
     - `routes/console.php:8` schedules `simrs:sync-antrol` every minute. On failed syncs, `SyncLocalSimrsToBpjsCommand.php:128-156` inserts a new `IntegrationSyncLog` row every minute without retry cap, backoff, or deduplication.
     - Core SIMRS services (`PatientRegistrationService`, `MedicalRecordService`, `PharmacyService`, `BillingService`) emit zero automatic SATUSEHAT FHIR or BPJS VClaim sync jobs.
  9. **Performance N+1 / Unnecessary Dashboard Aggregation (`P2-PERF-01`):**
     - `SimrsDashboardController::index()` executes `AccountingService::reports()` on every dashboard hit regardless of user role (even for `dokter`/`perawat`/`pendaftaran`), and `HandleInertiaRequests` + `app.blade.php` query `SiteSetting` per request.
