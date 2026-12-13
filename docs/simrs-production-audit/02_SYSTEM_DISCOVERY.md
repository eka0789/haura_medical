# 02 — COMPLETE SYSTEM DISCOVERY (PHASE 1)

**Project:** SIMRS (`HAURA MEDICAL` / `simrs-api`)  
**Audit Date:** 2026-12-13  
**Phase Status:** **COMPLETED** (Read-Only Code & Schema Discovery)

---

## 1. Repository Inventory Summary

| Component Layer | Count | Key Locations |
|---|---:|---|
| **Routes (Total)** | **190** | `routes/web.php` (87 web/SIMRS/admin routes), `routes/api.php` (103 API routes) |
| **Controllers** | **49** | `Simrs/` (10), `Api/Simrs/` (1), `Web/` (18), `Api/SatuSehat/` (21), `Api/Bpjs/` (5), `Api/Antrol/` (1), `Api/Apm/` (1), `Api/SimulationController` (1), `Controller` (1) |
| **Models** | **36** | `app/Models/Simrs/` (24 domain models) + `app/Models/` (12 core/gateway models) |
| **Services** | **31** | `Services/Simrs/` (6), `Services/Bpjs/` (7), `Services/SatuSehat/` (20), `Services/Antrian/` (1), `Services/Audit/` (1) |
| **Form Requests** | **50** | `Http/Requests/Bpjs/` (30), `Http/Requests/SatuSehat/` (20); **0 Form Requests for Core SIMRS** |
| **Middleware (Custom)** | **6** | `EnsureClientApiKey`, `EnsureKioskOrApiAuth`, `EnsureActiveSubscription`, `SecurityHeadersMiddleware`, `HandleInertiaRequests`, `SimulationResponse` |
| **SATUSEHAT Engine** | **26** | `app/SatuSehat/` (`Auth/OAuth2Client`, `Http/FhirClient`, `Http/HttpClient`, 20 `FHIR/*Builder`, `Support/*`) |
| **Database Migrations** | **25** | `database/migrations/` (51 tables materialized in `database/database.sqlite`) |
| **Seeders & Factories** | **4** | `DatabaseSeeder`, `RolePermissionSeeder`, `SimrsMasterSeeder`, `UserFactory` |
| **Frontend (Vue 3 / Inertia)** | **28** | `Layouts/AdminLayout.vue` (1) + `Pages/` (27 Vue pages: 10 `Simrs/`, 6 `Admin/`, 2 `Auth/`, 2 `Bpjs/`, `SatuSehat/Tester`, `Apm/Kiosk`, `Display/Antrean`, `Poli/Panggil`, `Client/Dashboard`, `Landing`, `Error`) |
| **Automated Tests (PHP)** | **40** | `tests/Feature/` (37 files) + `tests/Unit/` (3 files) |
| **Automated Tests (JS / E2E)** | **0** | None configured in `package.json` |

---

## 2. Discovered Module Inventory & Readiness Baseline

Unlike an earlier legacy audit note that assumed Core SIMRS modules were missing, direct repository inspection confirms that **Core SIMRS modules (migrations `2026_12_13_000010`–`000015`, 6 domain services, 10 web controllers, 11 REST API endpoints, and 10 Vue pages) ARE implemented**, alongside the **BPJS/SATUSEHAT Gateway, APM Kiosk, Display TV, Poli Panggil, and SaaS Client Portal**. However, significant functional, security, accounting, and UX gaps remain:

| Module | UI Pages | Backend Controllers / Services | Database Tables | Current Implementation Status | Key Gaps Identified |
|---|---|---|---|---|---|
| **A. Master Data** | `Simrs/MasterData.vue` | `MasterDataController` | `polikliniks`, `doctors`, `rooms`, `beds`, `tariffs`, `insurers`, `suppliers`, `icd_codes` | **Implemented (Partial CRUD)** | Create-only for Poli, Doctor, Tariff, Room; no Edit/Deactivate UI, no Insurer/Supplier/ICD CRUD UI, `storeRoom` lacks `DB::transaction()`. |
| **B. Registration** | `Simrs/Registrasi.vue` | `RegistrasiController`, `SimrsApiController`, `PatientRegistrationService` | `patients`, `visits`, `antreans` | **Implemented (Gaps)** | Transfer Poli route exists (`transferPoli`) without UI; Cancel Visit executes in 1 click with hardcoded reason; API missing RBAC (`P0-SEC-01`); SQLite `lockForUpdate()` ineffective (`P1-DB-01`). |
| **C. Electronic Medical Records (RME)** | `Simrs/Rme.vue` | `RmeController`, `SimrsApiController`, `MedicalRecordService` | `medical_records`, `medical_record_addendums`, `icd_codes` | **Implemented (Gaps)** | `perawat` role can sign/lock TTE (`P1-SEC-05`); `icd9List` & `tariffs` props unused in UI (`P3-CODE-01`); 1-click TTE lock without confirmation modal; no direct SATUSEHAT FHIR dispatch on sign. |
| **D. Outpatient (Rawat Jalan)** | `Simrs/Registrasi.vue`, `Poli/Panggil.vue`, `Simrs/Rme.vue` | `RegistrasiController`, `PoliPanggilController`, `RmeController` | `visits`, `antreans`, `medical_records`, `prescriptions` | **Implemented (Gaps)** | `Poli/Panggil.vue` uses hardcoded 6-item `poliList` instead of DB `polikliniks`; Lab/Radiology order-result workflow is tariff-only (no dedicated Lab/Rad order & result tables). |
| **E. Inpatient (Rawat Inap)** | `Simrs/RawatInap.vue` | `RawatInapController`, `SimrsApiController`, `InpatientService` | `inpatient_admissions`, `bed_transfers`, `rooms`, `beds` | **Implemented (Gaps)** | Daily room charge only bills Day 1 on admission (`ROOM-ADM-{id}`); no automated daily room billing cron or nursing MAR / visit log table. |
| **F. Emergency (IGD)** | `Simrs/Igd.vue` | `IgdController`, `PatientRegistrationService` | `visits`, `patients` | **Implemented (Gaps)** | Zero-blocking Mr/Ms X registration works; `updateTriage` mutates DB directly in controller without transaction/lock or disposition workflow modal. |
| **G. Pharmacy (Farmasi)** | `Simrs/Farmasi.vue` | `FarmasiController`, `SimrsApiController`, `PharmacyService` | `medicines`, `medicine_batches`, `prescriptions`, `prescription_items`, `stock_movements` | **Implemented (Bugs)** | FEFO dispense works, **but** `returnDispensed()` does not reverse COGS journal or credit invoice, `stockOpname()` lacks UI + GL adjustment journal, no Purchase Order / Medicine Master CRUD UI (`P1-ACC-01`, `P1-UI-01`). |
| **H. Cashier & Billing** | `Simrs/Kasir.vue` | `KasirController`, `SimrsApiController`, `BillingService` | `invoices`, `invoice_items`, `payments` | **Implemented (Bugs)** | **`Kasir.vue` stale `activeInvoice` reactivity bug**; `itemForm` dead code; no Discount/Deposit UI; deposit never reclassified to revenue on settlement; `refundPayment()` hardcodes `CASH` (`P1-ACC-01`, `P1-UI-01`). |
| **I. Accounting** | `Simrs/Akuntansi.vue` | `AkuntansiController`, `SimrsApiController`, `AccountingService` | `chart_of_accounts`, `fiscal_periods`, `journals`, `journal_lines` | **Implemented (Gaps)** | Balanced double-entry enforced; **but** manual journal UI fixed at 2 lines (`+ Add Line` missing), `reverseJournal`/`closePeriod` 1-click without confirmation, no AP/AR subledger or supplier payment module. |
| **J. Audit Trail & Sync** | `Simrs/AuditTrail.vue` | `AuditTrailController`, `SyncLogController` | `audit_logs`, `integration_sync_logs` | **Implemented (Bugs)** | Append-only audit log exists, **but** `PiiRedactor` omits clinical/RM keys (`P2-PRIV-02`); `SyncLogController::retry()` replays redacted `***` payload (`P0-INT-01`). |
| **K. BPJS Bridging (VClaim, Antrol, e-MR)** | `Bpjs/Tester.vue`, `Bpjs/MedicalRecord.vue`, `Admin/Antrol/Monitor.vue`, `Admin/Sep/Index.vue` | `BpjsVClaimController`, `BpjsReferensiController`, `BpjsRujukanController`, `BpjsSukonController`, `BpjsMedicalRecordController`, `AntreanRsController`, `BaseBridgingV3`, `ProcessBpjsMedicalRecordJob` | `antreans`, `bpjs_medical_record_jobs`, `bpjs_medical_record_payloads`, `integration_sync_logs` | **Implemented (Siloed)** | Auto cipher HMAC-SHA256 / AES-256-CBC / LZ-String present; **but** disconnected from local SIMRS clinical visits; `simrs:sync-antrol` inserts duplicate failed sync logs every minute without backoff (`P1-INT-02`). |
| **L. SATUSEHAT FHIR R4** | `SatuSehat/Tester.vue` | 21 `Api\SatuSehat\*` controllers, `OAuth2Client`, `FhirClient`, 20 `FHIR\*Builder` | `satusehat_tokens`, `integration_sync_logs` | **Implemented (Broken Retry)** | 20 FHIR resource builders implemented; **but** `SyncLogController::retry()` sends redacted payload (`P0-INT-01`), config keys conflict (`config/services.php` vs `config/satusehat.php`), and Core SIMRS events do not emit FHIR sync jobs. |
| **M. APM Kiosk / Display TV / Poli Panggil** | `Apm/Kiosk.vue`, `Display/Antrean.vue`, `Poli/Panggil.vue` | `ApmController`, `ApmKioskPageController`, `DisplayAntreanController`, `PoliPanggilController` | `antreans`, `polikliniks`, `doctors` | **Implemented (P0 Leak)** | **`/apm` exposes `X-KIOSK-TOKEN` publicly in Inertia HTML props (`P0-SEC-03`)**; Display TV masks PII properly; Poli Panggil hardcodes poli list. |
| **N. SaaS Portal & Admin** | `Admin/*`, `Client/Dashboard.vue`, `Landing.vue`, `Auth/*` | `Admin*Controller`, `Client*Controller` | `users`, `payment_proofs`, `site_settings`, `gateway_logs`, `personal_access_tokens` | **Implemented (Leaks)** | Sanctum tokens never expire (`P0-SEC-02`); `app.blade.php` embeds SaaS pricing JSON-LD on clinical pages; `AdminLayout.vue` exposes 403 admin/tester links to clinical roles (`P2-UX-01`). |
