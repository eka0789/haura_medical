# 03 — SYSTEM ARCHITECTURE MAP (PHASE 1)

**Project:** SIMRS (`HAURA MEDICAL` / `simrs-api`)  
**Audit Date:** 2026-12-13

---

## 1. Backend Architecture

Laravel 12 monolith serving both Inertia SSR/SPA web routes (`routes/web.php`) and JSON REST API routes (`routes/api.php`), backed by domain services in `app/Services/Simrs/`, bridging services in `app/Services/Bpjs/` & `app/SatuSehat/`, and Eloquent models in `app/Models/`.

```mermaid
flowchart TD
    HTTP["HTTP Request (Web / API)"] --> MW["Middleware Pipeline\n(SecurityHeaders, HandleInertiaRequests,\nEnsureActiveSubscription, EnsureClientApiKey,\nEnsureKioskOrApiAuth, Spatie Role)"]
    MW --> WebCtrl["Web & SIMRS Controllers\n(10 Simrs/* + 18 Web/*)"]
    MW --> ApiCtrl["API Controllers\n(SimrsApiController, Bpjs/*,\nSatuSehat/*, Antrol/*, Apm/*)"]
    WebCtrl --> DomainSvc["Core SIMRS Services\n(PatientRegistration, MedicalRecord,\nInpatient, Pharmacy, Billing, Accounting)"]
    ApiCtrl --> DomainSvc
    ApiCtrl --> BridgeSvc["Bridging Engines\n(BaseBridgingV3 / BridgingV3,\nAntrianBridgingService, SatuSehat FhirClient)"]
    DomainSvc --> AuditSvc["AuditTrailService\n(PiiRedactor -> audit_logs)"]
    DomainSvc --> Models["Eloquent Models (36)\nSQLite / MySQL"]
    BridgeSvc --> Ext["External Endpoints\n(BPJS VClaim / Antrol / e-MR\n& Kemenkes SATUSEHAT FHIR)"]
    BridgeSvc --> SyncLog["IntegrationSyncLog / GatewayLog"]
    Queue["Queue Worker & Scheduler\n(ProcessBpjsMedicalRecordJob,\nsimrs:sync-antrol everyMinute)"] --> BridgeSvc
```

---

## 2. Frontend Architecture

Vue 3 (`3.5.30`) + Inertia.js v2 (`@inertiajs/vue3 ^2.3.18`) + Tailwind CSS v4 (`@tailwindcss/vite`) compiled by Vite 7 (`vite.config.js`).

```mermaid
flowchart TD
    Blade["resources/views/app.blade.php\n(Root HTML + SEO + SaaS JSON-LD)"] --> AppJS["resources/js/app.js\n(Inertia + Vue 3 Mount)"]
    AppJS --> PublicPages["Public / Kiosk Pages\n(Landing, Auth/Login, Auth/Register,\nApm/Kiosk, Display/Antrean, Error)"]
    AppJS --> AdminShell["resources/js/Layouts/AdminLayout.vue\n(Shared App Shell - Currently Static Header)"]
    AdminShell --> SimrsPages["10 Core SIMRS Pages\n(Dashboard, MasterData, Registrasi, Rme,\nRawatInap, Igd, Farmasi, Kasir, Akuntansi, AuditTrail)"]
    AdminShell --> AdminPages["Admin / Tester Pages\n(Admin/*, Bpjs/*, SatuSehat/Tester, Client/Dashboard)"]
    PublicPages --> FetchAPI["Direct fetch() to /api/apm-api/*\n(Apm/Kiosk & Display/Antrean)"]
    SimrsPages --> InertiaRouter["Inertia useForm() & router.post/get\n(Session + CSRF Cookie)"]
```

---

## 3. Database Architecture (51 Tables)

SQLite `3.39.2` (`database/database.sqlite`, 25 migrations) with 6 logical table domains:

```mermaid
flowchart LR
    subgraph Auth["Auth, RBAC & SaaS (10)"]
        users --> model_has_roles --> roles --> role_has_permissions --> permissions
        users --> personal_access_tokens
        users --> payment_proofs
        site_settings
        sessions
    end

    subgraph Master["Master Data RS (8)"]
        polikliniks --> doctors
        rooms --> beds
        medicines --> medicine_batches
        suppliers --> medicine_batches
        tariffs
        insurers
        icd_codes
    end

    subgraph Clinical["Patient, Visit & RME (6)"]
        patients --> visits
        polikliniks --> visits
        doctors --> visits
        insurers --> visits
        visits --> medical_records --> medical_record_addendums
        visits --> inpatient_admissions --> bed_transfers
    end

    subgraph PharmacyBilling["Pharmacy & Billing (6)"]
        visits --> prescriptions --> prescription_items
        medicine_batches --> stock_movements
        visits --> invoices --> invoice_items
        invoices --> payments
    end

    subgraph Accounting["Double-Entry GL (4)"]
        fiscal_periods --> journals --> journal_lines
        chart_of_accounts --> journal_lines
    end

    subgraph Integration["Audit & Integration (7)"]
        audit_logs
        integration_sync_logs
        gateway_logs
        antreans
        satusehat_tokens
        bpjs_medical_record_jobs --> bpjs_medical_record_payloads
    end
```

---

## 4. API Architecture

103 API routes registered in `routes/api.php` across 3 security zones:
1. **`/api/v1/simulasi/*`** (11 routes): `SimulationResponse` + `throttle:api` (120/min/client) + `client.api`.
2. **`/api/v1/*`** (83 routes): `throttle:api` + `client.api` covering:
   - `/api/v1/bpjs/*` (VClaim, Referensi, Rujukan, Surat Kontrol, SPRI, Rekam Medis)
   - `/api/v1/antrol/*` & `/api/v1/apm/*`
   - `/api/v1/satu-sehat/*` (Token, SyncLog, 20 FHIR resource submission endpoints)
   - `/api/v1/simrs/*` (**11 Core SIMRS clinical/financial endpoints — CRITICAL: no RBAC checks**)
3. **`/api/apm-api/*`** (7 routes): `throttle:120,1`; `jadwal-hari-ini` & `display-state` open; 5 mutating/query routes behind `kiosk.api` (**CRITICAL: token leaked in `/apm` HTML props**).

---

## 5. External Integration Architecture (Current State vs Target)

```mermaid
flowchart TD
    SimrsCore["Core SIMRS Services\n(Registrasi, RME, Farmasi, Kasir)"] -. "NO AUTOMATIC SYNC HOOKS\n(Disconnected Silo)" .-> Outbox["IntegrationSyncLog Outbox"]
    CliSync["Cron: simrs:sync-antrol\n(Every 1 Minute)"] --> AntreanTbl["antreans Table"]
    AntreanTbl --> AntrolSvc["AntrianBridgingService\n(HMAC-SHA256 + AES-256-CBC)"]
    AntrolSvc --> Bpjs["BPJS Antrean Online"]
    AntrolSvc --> Outbox
    TesterAPI["Manual API / Studio Tester\n(/api/v1/bpjs/*, /api/v1/satu-sehat/*)"] --> FhirClient["FhirClient + OAuth2Client"]
    FhirClient --> SatuSehat["Kemenkes SATUSEHAT FHIR R4"]
    FhirClient -- "Logs Redacted Request (***)" --> Outbox
    SyncRetry["POST /api/v1/satu-sehat/sync-logs/{id}/retry"] -- "BUG: Replays Redacted ***" --> FhirClient
```

---

## 6. Authentication & Authorization Flow

```mermaid
sequenceDiagram
    participant U as Client / Staff Browser
    participant Web as Web Middleware (auth + subscribed + role)
    participant API as API Middleware (client.api / kiosk.api)
    participant Ctrl as Controller / Service

    Note over U,Ctrl: Web Session Flow (Inertia)
    U->>Web: POST /login (or /demo-login in non-prod)
    Web->>Web: Check session + EnsureActiveSubscription + coarse role:...
    Web->>Ctrl: Allows perawat to sign RME, dokter to dispense, akuntansi to void!

    Note over U,Ctrl: REST API Flow (/api/v1/simrs/*)
    U->>API: Bearer <SanctumToken> or X-API-KEY (even if expired!)
    API->>API: EnsureClientApiKey checks user + daily trial quota ONLY (no role check, no expires_at check)
    API->>Ctrl: SimrsApiController executes clinical/billing mutations for ANY registered client!

    Note over U,Ctrl: APM Kiosk Flow (/apm -> /api/apm-api/*)
    U->>Web: GET /apm (Unauthenticated)
    Web-->>U: Returns kioskToken in public Inertia props!
    U->>API: POST /api/apm-api/* with X-KIOSK-TOKEN
    API->>Ctrl: Accepted by EnsureKioskOrApiAuth
```

---

## 7. Critical Business Data Flow (Clinical to General Ledger)

```mermaid
flowchart LR
    Reg["1. PatientRegistrationService\nCreate Patient (RM-YYYYMM-XXXX)\nCreate Visit (VST-YYYYMMDD-XXXX)\n+ Admin Invoice Item"] --> Rme["2. MedicalRecordService\nSave SOAP & Vitals + Doctor Fee\nSign & Lock (SHA-256 Hash)\nImmutable + Addendums"]
    Rme --> Rx["3. PharmacyService::createPrescription\nAllergy Tag Intersection Check\n(Override requires clinical reason)"]
    Rx --> Disp["4. PharmacyService::dispense\nStrict FEFO Batch Deduction\nStockMovement (DISPENSE)\nAdd MEDICINE Invoice Item\nGL: DR 5101 HPP / CR 1104 Persediaan"]
    Disp --> Pay["5. BillingService::pay\nIdempotency Key Check\nUpdate paid_amount & status\nGL: DR 1101/1102/1103 / CR 4101\nMark RAJAL Visit COMPLETED"]
```

**Observed Broken Loops in Flow:**
- **Deposit Reclassification Gap:** `applyDiscountAndDeposit()` posts `DR 1101 / CR 2101`, but when `pay()` or `recalculate()` settles the invoice, `2101` (Deposit Pasien) is never debited to `4101` (Pendapatan).
- **Pharmacy Return Gap:** `returnDispensed()` restores stock to latest expiry batch and marks `RETURNED`, but does not reverse `5101/1104` COGS journal or credit the invoice item.
- **Stock Opname Gap:** `stockOpname()` updates `medicine_batches.stock_qty` and inserts `StockMovement`, but posts no GL inventory variance journal.
