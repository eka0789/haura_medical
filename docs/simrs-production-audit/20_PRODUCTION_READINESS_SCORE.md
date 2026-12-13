# 20 — PRODUCTION READINESS SCORE (UPDATED POST-REMEDIATION)

**Project:** SIMRS (`HAURA MEDICAL`)  
**Branch:** `remediation/audit-hardening-hospital-ui`  
**Evaluation Date:** 2026-12-13

---

## 1. Domain Scoring Breakdown (Verified Coverage vs Unverified External/Infra Gates)

| Domain | Weight | Score (0–100) | Weighted | Verification Status | Basis of Evidence |
|---|---:|---:|---:|---|---|
| **Functional Completeness** | 15% | 90 | 13.50 | **VERIFIED** | Core SIMRS (Master, Registrasi, IGD, RME, Ranap, Farmasi, Kasir, Akuntansi, Audit Trail) + APM/Display/Poli complete & UI-wired. |
| **Clinical Workflow & RME** | 15% | 92 | 13.80 | **VERIFIED** | `SimrsEndToEndWorkflowTest` + `SimrsAuditRemediationTest`: allergy guard, FEFO, TTE SHA-256 lock, addendums, SoD RBAC enforced. |
| **Database & Data Integrity** | 10% | 88 | 8.80 | **VERIFIED** | 51 tables, FK indexes added on all 5 child tables, monotonic `DocumentNumberService`, GL/Inventory invariants verified (`-12` for local SQLite dev runtime). |
| **SATUSEHAT Integration** | 10% | 78 | 7.80 | **PARTIAL (Mock Verified)** | `FhirClient` + encrypted `retry_payload` + `OAuth2Client` verified via `Http::fake()`; live Kemenkes UAT `NOT RUN`. |
| **BPJS Integration** | 10% | 78 | 7.80 | **PARTIAL (Mock Verified)** | Auto cipher HMAC/AES/LZ-String + Antrol dedup/backoff verified via `Http::fake()` & dry-run; live BPJS UAT `NOT RUN`. |
| **Security & Privacy** | 15% | 92 | 13.80 | **VERIFIED** | All 4 `P0` security/privacy flaws fixed & regression-tested (`401`/`403`/ephemeral kiosk/FHIR PII redaction/headers). `npm audit` `NOT RUN` (offline). |
| **Performance & Scalability** | 8% | — | — | **NOT VERIFIED** | Dashboard GL query scoped; FK indexes added. Excluded from verified score because `50–500 VU` staging load test is `NOT RUN`. |
| **Infrastructure & DevOps** | 7% | — | — | **NOT VERIFIED** | Docker Compose hardened (`:?` required passwords), Git initialized. Excluded because live DB backup/restore drill & production TLS deploy are `NOT RUN`. |
| **Testing & QA** | 5% | 90 | 4.50 | **VERIFIED** | `178 passed, 0 failed` PHPUnit tests (`1,469 assertions`), Vite build passed, browser responsive check passed. |
| **UX & Operational Readiness** | 5% | 92 | 4.60 | **VERIFIED** | *Clinical Hospital Precision* UI/UX verified live across desktop (`1280x800`) & mobile (`375x812`) with zero console/HTTP errors. |

---

## 2. Final Calculated Score & Coverage

- **Verified Domain Weight Coverage:** **85%** (`15 + 15 + 10 + 10 + 10 + 15 + 5 + 5 = 85%`)  
- **Unverified / Excluded Weight (Load Test & Live Infra DR):** **15%** (`8% + 7%`)  
- **Weighted Score Across Verified Domains:** **74.60 / 85.00** (**Normalized Software & Functional Score: `87.76 / 100`**)
- **Overall Hospital Go-Live Verdict:** **CONDITIONALLY READY (Software & UI Ready; Pending Staging Load Test, MySQL/Redis Infra Setup, Backup Restore Drill & External Sandbox/Prod UAT)**
