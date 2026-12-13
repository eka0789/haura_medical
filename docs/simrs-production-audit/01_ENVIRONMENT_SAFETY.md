# 01 — ENVIRONMENT SAFETY REPORT (PHASE 0)

**Project:** SIMRS (`HAURA MEDICAL` / SIMRS Gateway & Core SIMRS)  
**Workspace:** `c:\Users\LENOVO\SIMRS`  
**Audit Date:** 2026-12-13  
**Phase Status:** **COMPLETED** (Read-Only Environment Inspection)

---

## 1. Environment & Runtime Summary

| Check Item | Finding | Status | Evidence |
|---|---|---|---|
| **Active Environment (`APP_ENV`)** | `local` (`APP_DEBUG=true`, `APP_URL=http://127.0.0.1:8000`) | **PASSED** (Safe non-production) | `.env`, `php artisan about` |
| **PHP Runtime** | PHP `8.2.12` CLI (`C:\xampp\php\php.exe`) | **PASSED** (`^8.2` met; note Docker uses `8.4`) | `php --version`, `deploy/Dockerfile:1` |
| **Laravel & Packages** | Laravel `12.77.0`, Inertia `^2.0`, Sanctum `^4.3`, Spatie Permission `7.2.2`, Composer `2.9.5` | **PASSED** | `composer.json`, `php artisan about` |
| **Frontend Runtime** | Node `v24.13.0`, npm `11.12.1`, Vue `3.5.30`, Tailwind CSS `^4.0.0`, Vite `7.0.7` | **PASSED** | `package.json`, `node --version` |
| **Database Target** | SQLite `3.39.2` at `database/database.sqlite` (`DB_CONNECTION=sqlite`) | **CONFIRMED** (Safe local DB, but `P1` risk for prod) | `.env`, `evidence/database/schema-summary.txt` |
| **SATUSEHAT Endpoint Mode** | `SATUSEHAT_ENV=DEV`; `DEV` & `PROD` `CLIENT_ID`, `CLIENT_SECRET`, `ORG_ID` are empty (`len=0`) | **PASSED** (No live credentials active) | `.env` sanitized scan, `config/satusehat.php` |
| **BPJS Endpoint Mode** | `BPJS_V3_BASE_URL` (len 11) and `BPJS_V3_CONS_ID` (len 15) match `.env.example` placeholder strings (`URL_BPJS_V3`, `CONS_ID_BPJS_V3`) | **PASSED** (No live BPJS credentials active) | `.env` sanitized scan vs `.env.example:74-77` |
| **Database Data & Synthetic Status** | 51 tables, 25 migrations. `patients=0`, `visits=0`, `medical_records=0`, `invoices=0`, `payments=0`, `journals=0`. 1 synthetic Antrean (`JKN261001`) + seeded master data | **PASSED** (No real patient records in DB) | `evidence/database/schema-summary.txt`, `RolePermissionSeeder.php:207-236` |
| **Root JSON PII Scan (`P0-PRIV-01`)** | 4 root JSON files (`sampling.json`, `sampling.normalized.json`, `bundle-C20260214000001.json`, `bpjs-medical-record.template.json`) contain 14 NIK-format & 20 phone-format pattern matches | **CONFIRMED (P0)** — Requires provenance verification & scrubbing | `evidence/security/root-json-pii-scan.txt` |
| **Git Version Control (`P1-ENV-01`)** | Workspace is **NOT a Git repository** (`fatal: not a git repository`) | **CONFIRMED (P1)** — Zero branch/rollback safety | `git status -sb` (exit 1) |
| **Storage Link & Backups (`P1-ENV-01`)** | `public/storage` is `NOT LINKED`; no database backup or restore script exists in workspace | **CONFIRMED (P1)** | `php artisan about`, root directory listing |
| **Automated Test Runner** | 40 PHP test files discovered (`37 Feature`, `3 Unit`); 0 JS/E2E tests. `phpunit` execution inside sandbox is `BLOCKED` (`is_readable('vendor/autoload.php')` returns `false` on Windows NTFS sandbox ACL) | **BLOCKED** (PHPUnit in sandbox) / **CONFIRMED (P2)** (No JS tests) | `php vendor\phpunit\phpunit\phpunit --list-tests` |

---

## 2. Detailed Phase 0 Findings

### 2.1 Configuration Drift Between `.env` and `.env.example`
- `.env` is **missing 13 hardening/integration environment variables** defined in `.env.example`:
  - `CORS_ALLOWED_ORIGINS` (falls back to `APP_URL` in `config/cors.php:10`)
  - `SANCTUM_TOKEN_EXPIRATION` (defaults to `43200` minutes in `config/sanctum.php:53`)
  - `KIOSK_TOKEN` (empty fallback triggers deterministic HMAC from `APP_KEY` in `EnsureKioskOrApiAuth.php:48-50`)
  - `BPJS_VERIFY_SSL`, `BPJS_TIMEOUT`
  - `SATUSEHAT_STG_AUTH_URL`, `SATUSEHAT_STG_FHIR_URL`, `SATUSEHAT_VERIFY_SSL`, `SATUSEHAT_TIMEOUT`, `SATUSEHAT_CONNECT_TIMEOUT`, `SATUSEHAT_MAX_RETRIES`
  - `TRUSTED_PROXIES` is empty (`len=0`).
- **Environment URL Mismatch in `.env.example` (`P1-INT-02`)**:
  - `.env.example:90` sets `SATUSEHAT_DEV_AUTH_URL=https://api-satusehat-dev.dto.kemkes.go.id/oauth2/v1`
  - `.env.example:91` sets `SATUSEHAT_DEV_FHIR_URL=https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1` (mixes `dev` auth server with `stg` FHIR resource server!).
  - Furthermore, `config/services.php:68-82` retains legacy `SATUSEHAT_AUTH_DEV` / `SATUSEHAT_FHIR_DEV` keys which override `config/satusehat.php` inside `App\SatuSehat\Support\Config::credentials()` (`app/SatuSehat/Support/Config.php:30-42`).

### 2.2 Safe Command Verification Executed in Phase 0
- `php --version`, `composer --version`, `node --version`, `npm --version`, `php artisan --version`: **PASSED**.
- `php artisan about`: **PASSED** (confirmed `APP_ENV=local`, `APP_DEBUG=true`, `DB_CONNECTION=sqlite`, `public/storage` not linked).
- `php artisan route:list --json`: **PASSED** (190 routes exported).
- `php artisan simrs:sync-antrol --dry-run`: **PASSED** (processed 1 synthetic queue `JKN261001`, previewed Task 1 & Task 2 without sending outbound HTTP; output saved to `evidence/integration/antrol-dry-run.txt`).
- `php vendor\phpunit\phpunit\phpunit --list-tests`: **BLOCKED** inside sandbox (`Cannot open bootstrap script "C:\Users\LENOVO\SIMRS\vendor/autoload.php"` — `is_readable('vendor/autoload.php')` returns `NOT_READABLE` under Windows NTFS sandbox ACL even though `Test-Path` is `True` and `php artisan` runs).

---

## 3. Approval-Gated Boundaries

Per Section 2.2 of the audit charter, **no modifications** were performed during Phase 0 & Phase 1. The following operations remain strictly gated pending explicit authorization:
1. Initializing Git (`git init`) and creating a dedicated remediation branch.
2. Modifying any PHP, Vue, CSS, Blade, config, migration, or `.env` files.
3. Scrubbing or moving root JSON sample files (`sampling.json`, `bundle-C20260214000001.json`, etc.).
4. Executing database migrations, seeders, or PHPUnit tests outside the sandbox ACL restriction.
5. Connecting to any SATUSEHAT or BPJS sandbox/production API.
