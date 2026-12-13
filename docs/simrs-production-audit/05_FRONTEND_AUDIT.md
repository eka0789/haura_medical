# 05 — VUE 3 FRONTEND AUDIT & HOSPITAL UI/UX REDESIGN BLUEPRINT (PHASE 1)

**Project:** SIMRS (`HAURA MEDICAL` / `simrs-api`)  
**Audit Date:** 2026-12-13  
**Scope:** `resources/views/app.blade.php`, `resources/css/app.css`, `resources/js/Layouts/AdminLayout.vue`, and 27 pages under `resources/js/Pages/`

---

## 1. Frontend Technical & UX Audit Findings

### 1.1 Confirmed Bugs & Functional Gaps
| ID | Severity | File | Issue Description |
|---|---|---|---|
| **P1-UI-01a** | **HIGH** | `Pages/Simrs/Kasir.vue:14-24` | **Stale `activeInvoice` reactivity bug:** `activeInvoice = ref(props.invoices[0] || null)` is never synced via `watch(() => props.invoices, ...)` when Inertia reloads after `pay`, `void`, or `refund`, leaving old unpaid totals & form visible after payment. |
| **P1-UI-01b** | **HIGH** | `Pages/Simrs/Kasir.vue:16` | **Dead code & missing Cashier controls:** `itemForm` is declared but never rendered; no UI exists to add manual items (`POST /simrs/kasir/invoice/{invoice}/item`) or apply discounts/deposits (`POST /simrs/kasir/invoice/{invoice}/discount`). |
| **P1-UI-01c** | **HIGH** | `Registrasi.vue`, `Rme.vue`, `Farmasi.vue`, `Kasir.vue`, `Akuntansi.vue` | **1-Click Irreversible Clinical/Financial Actions:** Cancel Visit (`Registrasi.vue:128` hardcodes reason `'Dibatalkan petugas pendaftaran'`), TTE Sign & Lock (`Rme.vue:110`), FEFO Dispense & Return (`Farmasi.vue:75-76`), Void & Refund (`Kasir.vue:105-106`), Reverse Journal & Close Period (`Akuntansi.vue:100,118`) fire immediately without a confirmation dialog or custom reason input. |
| **P1-UI-01d** | **HIGH** | `Rme.vue`, `Registrasi.vue`, `Farmasi.vue`, `Akuntansi.vue` | **Backend Features Missing from UI:** `RegistrasiController::transferPoli`, `FarmasiController::opname`, `RmeController` (`icd9List` & `tariffs` props), and multi-line `Akuntansi` journal rows (`+ Tambah Baris` + live balance indicator) are absent in Vue UI. |
| **P2-UX-01a** | **MEDIUM** | `Layouts/AdminLayout.vue:7-16,385-390` | **Static Header & SaaS Identity Clash:** All 10 `Pages/Simrs/*.vue` omit `:title` and `:subtitle` props on `<AdminLayout>`, so every hospital module displays `"Admin / Dashboard Gateway & Telemetri API"` and `"Console Administrator"` in the sidebar. |
| **P2-UX-01b** | **MEDIUM** | `Layouts/AdminLayout.vue:33-174` | **403 Navigation Links Exposed to Staff:** Menu Utama unconditionally shows `/admin/dashboard` (superadmin-only), `/admin/antrol-monitor`, `/admin/sep`, `/poli/panggil`, plus Developer Suite (`/admin/bpjs-tester`, `/admin/satusehat-tester`, `/client/dashboard`, `Postman Collection`) to doctors, nurses, pharmacists, cashiers, and accountants. Clicking them causes HTTP `403`. |
| **P2-UX-01c** | **MEDIUM** | `Layouts/AdminLayout.vue:212,325` | **Full Page Reloads:** Sidebar navigation uses plain `<a :href>` instead of Inertia `<Link>`, destroying SPA smoothness and resetting client state on every module switch. |
| **P2-UX-01d** | **MEDIUM** | `resources/views/app.blade.php:38-53` | **Commercial SaaS JSON-LD on Clinical Pages:** Root template injects Schema.org `SoftwareApplication` offer (`Rp 450.000 IDR`) on internal hospital `/simrs/*` routes. |
| **P2-UX-01e** | **MEDIUM** | `Simrs/*.vue` (all 10 pages) | **Accessibility, Responsive & Form Validation Gaps:** Inputs rely on `placeholder` without `<label>`/`for` associations; per-field `form.errors.*` messages are not rendered inline; tables in `Igd.vue`, `RawatInap.vue`, `Farmasi.vue`, `Akuntansi.vue`, `AuditTrail.vue`, `MasterData.vue` lack `overflow-x-auto` wrappers (causing horizontal overflow at `375px`); modals in `RawatInap.vue:101-131` lack `Escape` key closing, `role="dialog"`, `aria-modal="true"`, and focus trapping. |
| **P3-CODE-01** | **LOW** | `Pages/Poli/Panggil.vue:24-31`, `AdminLayout.vue:24` | `Poli/Panggil.vue` hardcodes 6 polyclinics instead of reading from `polikliniks` table; `AdminLayout.vue` defines unused `trialLimit`. |

---

## 2. Hospital-Themed Professional & Elegant UI/UX Redesign Blueprint (Approval-Gated)

To fulfill the goal of making the SIMRS UI/UX **professional, elegant, modern, dynamic, interactive, and genuinely aligned with an enterprise hospital theme** (following the `frontend-uiux-craft` 5-stage engineering standard), the following cohesive redesign is proposed for **explicit user approval before implementation**:

### Stage 1 — Design Direction: *Clinical Hospital Precision*
- **Domain Character:** Serene, high-trust, sterile medical workspace built for long clinical shifts (doctors, nurses, pharmacists, cashiers, front-desk, management) — never cluttered, never neon/AI-slop, never looking like a SaaS marketing template.
- **80-15-5 Color Architecture:**
  - **80–85% Neutral Clinical Surfaces:** Cool medical alabaster canvas (`#F4F7F9`), crisp elevated white cards (`#FFFFFF`), soft recessed panel wells (`#F8FAFC`), hairline borders (`#E2E8F0`).
  - **10–15% Hierarchical Ink:** Deep slate-navy headings (`#0F172A`, contrast ≥ 14:1), secondary clinical slate (`#475569`, contrast ≥ 7:1), muted metadata (`#64748B`, contrast ≥ 4.6:1, strictly WCAG AA compliant).
  - **5% Authoritative Medical Accent + Clinical Semantics:** Deep Hospital Teal (`#0F766E` / `#115E59`) for primary clinical actions and active navigation; strictly semantic status pills:
    - **Emerald (`#059669`)**: Available Bed, Paid Invoice, TTE Locked, Normal Vitals.
    - **Amber (`#D97706`)**: Waiting Queue, Urgent Triage (Kuning), Low Stock / Near Expiry, Partial Payment.
    - **Rose (`#DC2626`)**: Emergency Resuscitation (Merah), Allergy Alert Banner, Void / Error.
    - **Sky (`#0284C7`)**: In-Examination, Outpatient Active, Info.
- **Typography & Numeric Precision:**
  - `Satoshi` (already hosted locally in `/fonts/satoshi/`) with system fallback; form labels `12px–13px` semibold, clinical input fields `13px–14px` comfortable padding (`min-h-[40px]`, `44px` tap targets on mobile/kiosk).
  - Strict `tabular-nums` + monospace font on No. RM, NIK, SEP, ICD-10, vitals, stock quantities, and Rupiah currency.

### Stage 2 — Unified Hospital App Shell (`AdminLayout.vue`)
- **Role-Based Clean Navigation (Zero 403 Links):**
  - Show only routes the logged-in role is authorized to access:
    - **SIMRS Operasional** (grouped cleanly into *Pelayanan Pasien*, *Klinis & Farmasi*, *Keuangan & Tata Kelola*).
    - **Bridging & Kiosk RS** (`/admin/antrol-monitor`, `/admin/sep`, `/poli/panggil`, `/display/antrean`, `/apm` shown only to authorized roles).
    - **Developer & SaaS Console** (`/admin/dashboard`, `/admin/clients`, `/admin/pricing`, Tester Studios, Postman) hidden from clinical/operational hospital roles and shown only to `superadmin` / `demo` / `client`.
- **Dynamic Header & Context:**
  - Every `Pages/Simrs/*.vue` passes `:title` and `:subtitle` into `<AdminLayout>`.
  - Header displays hospital brand (`HAURA MEDICAL` or `config('app.name')`), active role badge (e.g., `Dokter`, `Perawat`, `Farmasi`, `Kasir`), Inertia `<Link>` SPA transitions, collapsible desktop sidebar, and quick keyboard command search (`Ctrl/Cmd + K` module switcher).

### Stage 3 & 4 — Interactive Motion, Safety Confirmations & Full UX States
- **Safe Clinical & Financial Confirmation Modals (with `Esc`, focus trap, ARIA):**
  - Replacing 1-click destructive actions with lightweight confirmation drawers requiring mandatory `reason` for Cancel Visit, Return Prescription, Void Invoice, Refund Payment, Reverse Journal, and Close Fiscal Period, plus explicit TTE attestation checkbox/confirmation on RME Lock.
- **Dynamic State Handling Across All Pages:**
  - Smooth `150ms` cubic-bezier transitions (`prefers-reduced-motion` respected).
  - Skeleton loading bar/state during Inertia visits (`router.on('start'/'finish')`) + disabled submit buttons with spinner (anti-double-submit).
  - Inline field-level validation (`form.errors[field]`) and floating toast notifications with dismiss/retry.
  - Meaningful clinical empty states with direct CTA buttons.
  - Dedicated `@media print` stylesheets on **RME Resume Medis** and **Kasir Kwitansi/Invoice** (clean hospital letterhead, zero sidebar/buttons printed).

### Stage 5 — Page-by-Page Hospital UI/UX Upgrades
1. **`Auth/Login.vue`:** Refined medical login portal with split hospital identity panel, clear role guidance, accessible password toggle (`aria-label`), and inline validation.
2. **`Simrs/Dashboard.vue`:** Executive & clinical bento overview with visual Bed Occupancy Progress Bar, Today's Visit Breakdown (Rajal/Ranap/IGD), Pharmacy & Sync Alert Banner, and quick clinical shortcuts tailored to the user's role.
3. **`Simrs/Registrasi.vue`:** Step-numbered accessible patient & encounter forms with `<label>` tags, inline field errors, Transfer Poli modal, and Cancel Visit modal.
4. **`Simrs/Rme.vue`:** Sticky clinical patient summary bar with high-contrast red Allergy Alert pill, Vital Signs grid with visual normal/abnormal highlight badges, tabbed clinical workspace (*SOAP & Vitals*, *ICD-10 & Tindakan/Tarif*, *E-Resep*, *Addendum*), TTE Sign confirmation modal, and clean printable Resume Medis.
5. **`Simrs/RawatInap.vue`:** Interactive Ward/Room Occupancy cards with color-coded bed tiles, quick-filter by care class, bed transfer history timeline, and accessible Transfer/Discharge modals.
6. **`Simrs/Igd.vue`:** Emergency triage priority strip (`MERAH` / `KUNING` / `HIJAU` / `HITAM` left accent border on each row), fast Mr/Ms X toggle, and triage/disposition update drawer.
7. **`Simrs/Farmasi.vue`:** Alert KPI strip, FEFO batch expiry countdown pills (Red < 30d, Amber ≤ 60d), Dispense & Return modals, and new **Stok Opname** adjustment modal.
8. **`Simrs/Kasir.vue`:** Fix reactive `activeInvoice` (`computed`/`watch` on `props.invoices`), add **Tambah Item Tagihan** & **Diskon / Deposit** forms, confirmation modals for Void/Refund, and print-ready hospital receipt layout.
9. **`Simrs/Akuntansi.vue`:** Dynamic multi-line Journal Entry builder (`+ Tambah Baris` / hapus baris) with real-time **Total Debit vs Kredit Balance Meter**, plus confirmation modals for Journal Reversal and Period Closing.
10. **`Simrs/MasterData.vue` & `Simrs/AuditTrail.vue`:** Labeled forms, responsive `overflow-x-auto` tables, readable JSON diff viewer in Audit Trail, and status filter chips.
