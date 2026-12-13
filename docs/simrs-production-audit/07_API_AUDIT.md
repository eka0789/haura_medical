# 07 — API INVENTORY & SECURITY AUDIT (PHASE 1)

**Project:** SIMRS (`HAURA MEDICAL` / `simrs-api`)  
**Total Registered Routes:** `190` (`103` API + `87` Web)  
**Evidence:** `evidence/api/route-groups-summary.txt`  
**Audit Date:** 2026-12-13

---

## 1. Route Distribution Summary

| Prefix / Group | Count | Middleware Stack | Risk Assessment |
|---|---:|---|---|
| `/api/v1/bpjs/*` | ~38 | `throttle:api`, `client.api` | **MEDIUM/HIGH** (Token expiry ignored `P0-SEC-02`; external VClaim/e-MR proxy) |
| `/api/v1/satu-sehat/*` | ~22 | `throttle:api`, `client.api` | **CRITICAL** (`SyncLogController::retry` replays redacted `***` payload `P0-INT-01`) |
| `/api/v1/simrs/*` | 11 | `throttle:api`, `client.api` | **CRITICAL** (`P0-SEC-01`: zero RBAC/role checks across all clinical & financial endpoints) |
| `/api/v1/simulasi/*` | 11 | `SimulationResponse`, `throttle:api`, `client.api` | **LOW/MEDIUM** (Mock simulation responses) |
| `/api/v1/antrol/*` & `/api/v1/apm/*` | 10 | `throttle:api`, `client.api` | **HIGH** (Token expiry ignored `P0-SEC-02`; no role separation) |
| `/api/apm-api/*` | 7 | `throttle:120,1` (+ `kiosk.api` on 5 routes) | **CRITICAL** (`P0-SEC-03`: valid `X-KIOSK-TOKEN` leaked publicly on `GET /apm`) |
| `/simrs/*` (Web Inertia) | 39 | `web`, `auth`, `subscribed`, `role:...` | **HIGH** (`P1-SEC-05`: coarse roles violate SoD; `perawat` can TTE sign RME) |
| `/admin/*` (Web Inertia) | 26 | `web`, `auth`, `subscribed` (+ `role:` on some) | **MEDIUM** (Tester pages lack `role:` restriction; accessible to any subscriber/demo) |
| `/poli/panggil*`, `/display/antrean`, `/apm`, Auth, Public | 26 | Mixed (`auth`, `guest`, public) | **LOW/MEDIUM** (`DisplayAntreanController::state` properly strips `nama_pasien`/`nik`/`nomorkartu`) |

---

## 2. Confirmed API Security & Reliability Findings

### 2.1 `P0-SEC-01` [CONFIRMED — CRITICAL] Missing RBAC on All 11 `/api/v1/simrs/*` Endpoints
- **Routes (`routes/api.php:168-180`):**
  - `GET /api/v1/simrs/patients`, `POST /api/v1/simrs/patients`
  - `POST /api/v1/simrs/visits`
  - `POST /api/v1/simrs/rme/{visit}/soap`, `POST /api/v1/simrs/rme/{record}/sign`
  - `POST /api/v1/simrs/inpatient/admit`, `POST /api/v1/simrs/inpatient/{admission}/discharge`
  - `POST /api/v1/simrs/pharmacy/visits/{visit}/prescriptions`, `POST /api/v1/simrs/pharmacy/prescriptions/{prescription}/dispense`
  - `POST /api/v1/simrs/billing/invoices/{invoice}/pay`
  - `GET /api/v1/simrs/accounting/reports`
- **Root Cause:** Route group applies only `['throttle:api', 'client.api']`. `EnsureClientApiKey` authenticates any user with a Sanctum token (including publicly registered `client` users from `/register` and `demo` users from `/demo-login`), and `SimrsApiController` never checks roles or permissions.
- **Impact:** Complete breach of patient confidentiality (PHI), unauthorized medical record alteration/signing, unauthorized narcotic/drug dispensing, fraudulent invoice settlement, and financial statement exposure.

### 2.2 `P0-SEC-02` [CONFIRMED — CRITICAL] Sanctum Token Expiration Bypassed
- **Location:** `app/Http/Middleware/EnsureClientApiKey.php:151-159` & `app/Http/Middleware/EnsureKioskOrApiAuth.php:18-26`.
- **Root Cause:** Both middlewares call `PersonalAccessToken::findToken($rawToken)` directly instead of Laravel's `sanctum` guard or checking `$accessToken->expires_at` / `config('sanctum.expiration')`.
- **Impact:** Expired API keys remain permanently valid until explicitly deleted.

### 2.3 `P0-SEC-03` [CONFIRMED — CRITICAL] Public Exposure of `X-KIOSK-TOKEN` on `GET /apm`
- **Location:** `routes/web.php:45`, `app/Http/Controllers/Web/ApmKioskPageController.php:14-18`, `app/Http/Middleware/EnsureKioskOrApiAuth.php:28-51`.
- **Root Cause:** `ApmKioskPageController::index()` embeds `'kioskToken' => EnsureKioskOrApiAuth::expectedKioskToken()` inside the Inertia HTML page returned to unauthenticated visitors at `/apm`. Additionally, when `KIOSK_TOKEN` is empty (as in current `.env`), `expectedKioskToken()` falls back to a static HMAC of `APP_KEY`.
- **Impact:** Any unauthenticated external user can extract `X-KIOSK-TOKEN` from `/apm` and invoke `/api/apm-api/search-peserta`, `/check-in`, `/daftar-mandiri`, `/update-task`, and `/status-antrean`.

### 2.4 `P0-INT-01` [CONFIRMED — CRITICAL] SATUSEHAT Retry Endpoint Replays Masked `***` PII Payloads
- **Location:** `app/Http/Controllers/Api/SatuSehat/SyncLogController.php:40-83` & `app/SatuSehat/Http/FhirClient.php:142-145`.
- **Root Cause:** `FhirClient::recordSyncLog()` stores `PiiRedactor::redact($requestPayload)` in `integration_sync_logs.payload_summary['request']`. `SyncLogController::retry()` later reads that same redacted array and POSTs it directly to SATUSEHAT FHIR.
- **Impact:** Retried FHIR submissions send masked strings (`320**************02`, `[REDACTED]`) to Kemenkes SATUSEHAT, causing 400/422 failures or corrupting external health records.

---

## 3. Rate Limiting, CORS & Contract Observations
- **Rate Limiting (`AppServiceProvider.php:26-81`):** Well-structured named limiters (`login`: 5/min, `register`: 5/10min, `demo`: 5/min, `api`: 120/min per client ID, `uploads`: 10/5min, `simulation`: 60/min).
- **API Response Format:** `SimrsApiController` and `SatuSehat\*` use `App\Helpers\ApiResponse` (`success`, `message`, `data`), while `Bpjs\*`, `EnsureClientApiKey`, and `SimulationController` use BPJS-style `{ metaData: { code, message }, response: ... }`, and `EnsureKioskOrApiAuth` uses `{ success: false, message }`. Standardized documentation of these 3 envelopes is required.
- **CORS (`config/cors.php`):** Allows `allowed_origins` from `CORS_ALLOWED_ORIGINS` (defaults to `APP_URL`), `supports_credentials => true`. Safe provided `CORS_ALLOWED_ORIGINS` is never `*` in production.
