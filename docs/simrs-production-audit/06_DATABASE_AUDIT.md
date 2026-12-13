# 06 — DATABASE SCHEMA & INTEGRITY AUDIT (PHASE 1)

**Project:** SIMRS (`HAURA MEDICAL` / `simrs-api`)  
**Database Engine Inspected:** SQLite `3.39.2` (`database/database.sqlite`)  
**Migrations Applied:** `25` | **Total Tables:** `51`  
**Audit Date:** 2026-12-13

---

## 1. Schema Inventory & Structural Metrics

Full read-only `PRAGMA` inspection (`evidence/database/schema-summary.txt`) confirms 51 materialized tables:
- **Zero real patient data:** `patients=0`, `visits=0`, `medical_records=0`, `inpatient_admissions=0`, `prescriptions=0`, `invoices=0`, `payments=0`, `journals=0`, `audit_logs=0`.
- **Seeded baseline data:** `users=2`, `roles=12`, `permissions=40`, `role_has_permissions=152`, `polikliniks=7`, `doctors=6`, `rooms=4`, `beds=8`, `medicines=4`, `medicine_batches=5`, `suppliers=2`, `insurers=3`, `tariffs=7`, `icd_codes=8`, `chart_of_accounts=11`, `fiscal_periods=1`, `antreans=1` (synthetic `JKN261001`).

---

## 2. Confirmed Database & Data Integrity Findings

### 2.1 `P1-DB-01` [CONFIRMED — HIGH] SQLite Single-Writer & Ineffective Pessimistic Locking in Production Config
- **Location:** `.env` (`DB_CONNECTION=sqlite`), `deploy/docker-compose.yml` (defaults to SQLite unless `mysql` profile enabled), and all 6 services in `app/Services/Simrs/*.php`.
- **Evidence:** Services rely heavily on `->lockForUpdate()` inside `DB::transaction()` (e.g., `InpatientService::admit()` locking beds, `PharmacyService::dispense()` locking `medicine_batches`, `BillingService::pay()` locking `invoices`, and all sequence number generators).
- **Risk:** SQLite has no row-level `SELECT ... FOR UPDATE`; it uses database-wide file locks that serialize all writes across the hospital and throw `database is locked` errors under concurrent clinical/cashier usage.

### 2.2 `P1-DB-01` [CONFIRMED — HIGH] Missing Indexes on Foreign Keys & Hot Query Columns
Direct `PRAGMA index_list` inspection revealed **5 relational child tables with `idxs=0` (zero explicit indexes)**, plus missing composite indexes on hot clinical tables:

| Table | Foreign Keys | Existing Indexes (`PRAGMA`) | Impact |
|---|---:|---:|---|
| `journal_lines` | 2 (`journal_id`, `account_id`) | **0** | Full table scan on `AccountingService::reports()` (`GROUP BY account_id` + `WHERE EXISTS journals`) and journal detail loading. |
| `prescription_items` | 2 (`prescription_id`, `medicine_id`) | **0** | Full table scan when loading prescription details or medicine usage history. |
| `bed_transfers` | 4 (`inpatient_admission_id`, `from_bed_id`, `to_bed_id`, `transferred_by`) | **0** | Full table scan when loading inpatient transfer history. |
| `medical_record_addendums` | 2 (`medical_record_id`, `author_id`) | **0** | Full table scan when rendering RME addendums. |
| `payment_proofs` | 2 (`user_id`, `verified_by`) | **0** | Full table scan on client payment verification queries. |

### 2.3 `P1-DB-01` [CONFIRMED — HIGH] Race-Prone & 4-Digit Wrapping Document Number Generators
- **Locations:**
  - `PatientRegistrationService.php:40-47` (`RM-YYYYMM-XXXX`) & `116-123` (`VST-YYYYMMDD-XXXX`)
  - `InpatientService.php:38-44` (`ADM-YYYYMMDD-XXXX`)
  - `PharmacyService.php:128-134` (`RX-YYYYMMDD-XXXX`)
  - `BillingService.php:31-37` (`INV-YYYYMMDD-XXXX`)
  - `AccountingService.php:83-90` (`JRN-YYYYMM-XXXX`)
- **Defect:** When no row exists yet for a prefix (first transaction of the day/month), `->lockForUpdate()` locks 0 rows; two concurrent transactions both compute `$nextSeq = 1` and collide on unique index constraints. Additionally, `substr($lastNo, -4)` silently resets to `0000`/`0001` or truncates once sequence reaches `10000` (e.g., >9,999 patients or journals in a month).

### 2.4 `P1-ACC-01` [CONFIRMED — HIGH] Accounting, Inventory & Payment Invariants
Static code verification of the 3 mandatory hospital financial/inventory invariants:

| Invariant | Formula | Code Verification Status | Finding |
|---|---|---|---|
| **Accounting Balance** | `Total Debit == Total Credit` | **PARTIAL PASS / GAP** | `AccountingService::postJournal()` enforces `abs($totalDebit - $totalCredit) <= 0.001` per journal. **However**, `BillingService` deposit settlement never posts `DR 2101 / CR 4101`, `PharmacyService::returnDispensed()` never reverses COGS (`DR 1104 / CR 5101`), and `stockOpname()` never posts variance GL entries. |
| **Inventory Balance** | `Opening + In - Out + Adj == Closing` | **PASSED in DB, GAP in Accounting** | `PharmacyService` updates `medicine_batches.stock_qty` and inserts signed `qty_delta` into `stock_movements` inside `DB::transaction()`. However, `returnDispensed()` picks the latest-expiry batch instead of the original dispensed batch, which can distort batch-level tracking & valuation. |
| **Payment Balance** | `Outstanding == Total - Valid Payments - Valid Adjustments` | **FAILED on Deposit/Refund Edge Cases** | `BillingService::refundPayment()` decrements `paid_amount` and sets `status = $locked->paid_amount <= 0 ? 'REFUNDED' : 'PARTIAL'` ignoring `deposit_amount > 0`, and posts cash GL `CR 1101` regardless of original payment method (`TRANSFER`/`QRIS`/`BPJS`). |

### 2.5 Soft-Delete & Audit Integrity
- `patients` and `visits` use `SoftDeletes` (`PatientRegistrationService` uses `withTrashed()` when scanning `RM-`/`VST-`), whereas `audit_logs` and `medical_record_addendums` are append-only without delete actions.
- `gateway_logs`, `bpjs_medical_record_payloads`, `satusehat_tokens`, and `antreans` store operational/integration payloads; encryption-at-rest for sensitive PII columns (`nik`, `bpjs_no`, `phone`, `address`) is **not implemented** at the application/DB column level (relevant to UU PDP compliance in Phase 10).
