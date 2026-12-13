# Paket Kepatuhan Standar ISO & Akreditasi Rumah Sakit — HAURA MEDICAL SIMRS

Dokumen ini memetakan kontrol teknis yang terpasang di dalam codebase terhadap standar **ISO/IEC 27001**, **ISO 27799**, **ISO 9001**, **ISO 22301**, **ISO 15189**, **PMK 24/2022 (RME)**, **UU PDP (No. 27/2022)**, dan **Akreditasi STARKES Kemenkes**.

---

## 1. Pemetaan Kontrol Keamanan & Privasi (ISO 27001 / ISO 27799 / UU PDP)

| Domain Kontrol | Referensi Standar | Implementasi Teknis di SIMRS |
|---|---|---|
| **Autentikasi Kuat (2FA TOTP)** | ISO 27001 A.8.5 | `TotpService`, `SecurityAccountController`, `AdminAuthController` (`/account/security`, `/login/2fa`) — RFC 6238 6-digit + kode pemulihan terenkripsi. |
| **Kontrol Sesi & Perangkat** | ISO 27001 A.8.2 | `SESSION_LIFETIME=30` menit, revokasi sesi perangkat lain, auto-blokir staf nonaktif (`EnsureActiveStaffAndPassword`). |
| **RBAC & Separation of Duties** | ISO 27001 A.5.15 / A.5.3 | Spatie `role` & `permission` terisolasi per peran klinis; TBaK tidak boleh dikonfirmasi pengirim yang sama (`ClinicalSafetyService`). |
| **Enkripsi PHI At-Rest** | UU PDP & ISO 27799 | Kolom sensitif (`nik`, `bpjs_no`, `phone`, `address`, `subjective/objective/assessment/plan`, `sbar_handovers`, `patient_portal_bookings`) terenkripsi Laravel `encrypted` + HMAC blind index. |
| **Tamper-Evident Audit Trail** | ISO 27001 A.8.15 | `AuditTrailService` mencatat `prev_hash` + `row_hash` berantai (HMAC-SHA256) dan memblokir update/delete di model `AuditLog`. |
| **PHI Read, Print & Export Log** | ISO 27799 & PMK 24/2022 | `AuditTrailService::recordPhiAccess()` merekam setiap akses baca RME (`phi.read`), cetak klinis (`phi.print`), dan ekspor data (`phi.export`, `phi.export_portability`). |
| **Akses Darurat (Break-the-Glass)** | ISO 27799 §7.4 | `PrivacyGovernanceService` (`/simrs/privasi-keamanan/break-glass`) dengan masa berlaku terbatas, alasan wajib, dan review supervisor. |
| **Retensi RME & Hak Subjek Data** | PMK 24/2022 & UU PDP | `PatientConsent` dengan perhitungan retensi otomatis **25 tahun** + ekspor portabilitas data JSON pasien teraudit. |
| **De-identifikasi AI Gateway** | UU PDP Pasal 20 & 56 | `PhiDeidentifier` membersihkan NIK, No. RM, nama, telepon, email, dan alamat sebelum data dikirim ke model AI. |

---

## 2. Keselamatan Pasien & Mutu Layanan (STARKES / KARS / ISO 9001 / ISO 15189)

- **SKP 1 (Identifikasi Pasien):** Pencetakan Gelang Pasien dengan 2+ penanda (Nama Lengkap, Tanggal Lahir, No. RM, Barcode SVG) melalui `/simrs/print/wristband/{patient}` serta verifikasi BCMA pada e-MAR (`MedicationAdministration`).
- **SKP 2 (Komunikasi Efektif):** Handover SBAR terstruktur, kewajiban konfirmasi baca ulang **TBaK** (SLA ≤ 24 jam), serta pemantauan eskalasi nilai kritis Lab/Radiologi (**SLA ≤ 30 menit**).
- **SKP 3 (Keamanan Obat Kewaspadaan Tinggi):** Penanda `HIGH-ALERT` & `LASA` pada master obat dan cetakan e-etiket `/simrs/print/pharmacy-labels/{prescription}`, serta ekspor resmi **SIPNAP** (`/simrs/farmasi/sipnap-export`).
- **SKP 4 (Keselamatan Bedah):** Pemblokiran penyelesaian operasi IBS bila WHO Surgical Safety Checklist belum lengkap (`SurgeryMaternityService`).
- **TTE & Verifikasi Publik:** Cetakan Resume Medis dilengkapi matrix QR yang mengarah ke `/verify-document/{hash}` (menampilkan keabsahan dokumen tanpa membocorkan PII pasien).
- **MFK / IPSRS (Kalibrasi Alkes):** Modul `/simrs/ipsrs-alkes` memantau jatuh tempo kalibrasi, tingkat risiko alat medis, dan log pemeliharaan berkala.
- **ISO 15189 & PACS Interop:** Endpoint `/api/v1/interop/lis/hl7-oru`, `/api/v1/interop/lis/orders/{order}/hl7-orm`, dan `/api/v1/interop/pacs/orders/{order}/study` (terproteksi anti-SSRF host allowlist).

---

## 3. Business Continuity, RPO/RTO & SOP Downtime RS (ISO 22301)

- **Target Pemulihan Layanan:**
  - **RPO (Recovery Point Objective):** ≤ 24 jam (backup harian otomatis via `scripts/backup-encrypted.sh`; dapat diperkecil ke ≤ 15 menit dengan WAL/binlog replication PostgreSQL/MySQL).
  - **RTO (Recovery Time Objective):** ≤ 30 menit menggunakan container image terkompilasi + `scripts/restore-drill.sh`.
- **Health Probes:** `/health/live` (liveness) dan `/health/ready` (memeriksa konektivitas database, cache Redis/file, dan storage writable) serta telemetri internal `/simrs/system-health`.
- **Prosedur Downtime Operasional RS (Manual Fallback SOP):**
  1. Saat jaringan intranet atau listrik padam melampaui kapasitas UPS/genset, unit Admisi, IGD, dan Poli beralih ke **Formulir Kertas Downtime** dengan penomoran blok darurat (`DT-YYYYMMDD-XXX`).
  2. Farmasi dan Penunjang tetap mencatat tindakan kritis pada formulir manual dan menjaga komunikasi SBAR lisan + TBaK tertulis.
  3. Begitu server kembali online (`/health/ready` = HTTP 200), petugas melakukan input susulan (*back-entry*) ke SIMRS dengan stempel waktu kejadian sebenarnya sebelum sinkronisasi BPJS Antrol & SATUSEHAT dijalankan.
