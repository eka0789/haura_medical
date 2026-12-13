# PRODUCTION READINESS SCORE — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Evaluasi:** 2026-12-13  
**Status Akhir:** **NOT PRODUCTION READY**

---

## 1. Perhitungan Skor Terbobot (Phase 14)

| Domain | Bobot | Skor Mentah (0–100) | Skor Terbobot | Justifikasi Objektif Berbasis Bukti |
|---|---:|---:|---:|---|
| **Functional Completeness** | 15% | 12 | **1.80** | Dari seluruh cakupan SIMRS RS (Master Data, Registrasi, RME, Rajal, Ranap, IGD, Farmasi, Kasir, Akuntansi), hanya bridging gateway, simulator, APM Kiosk, Display TV, dan Poli Panggil yang ada; `AntreanRsController`, `ApotekController`, `VClaimController`, dan `AdminSepController::generate` adalah stub/mock. |
| **Clinical Workflow & RME** | 15% | 10 | **1.50** | Tidak ada RME internal (SOAP, vital sign, resep, TTE, lock/addendum), tidak ada Ranap/IGD/Farmasi/Kasir. Hanya ada pengiriman JSON `e-Rekam Medis BPJS` pasif & antrean Task 1–7 yang terputus dan mengalami bug fatal di `simrs:sync-antrol`. |
| **Database & Data Integrity** | 10% | 30 | **3.00** | 17 tabel gateway/SaaS ada dan `SimulationController` memiliki locking/idempotency kuat; namun 0 tabel klinis/keuangan, tanpa `DB::transaction`/lock pada `daftarMandiri`, `checkIn`, `approve`, dan `BpjsMedicalRecordController`, serta SQLite dipakai bersama untuk semua beban kerja. |
| **SATUSEHAT Integration** | 10% | 25 | **2.50** | 15 builder/controller ada, tetapi terbelah ke 2 stack tidak kompatibel (`/token` & `/encounter/send` gagal di `.env.example`), URL `dev`/`stg` tercampur, resource inti (`Organization`, `Location`, `Practitioner`, `Patient`, `Composition`) absen, ada bug terminologi/TypeError/`null`, dan 0 retry/reconciliation/live test. |
| **BPJS Integration** | 10% | 38 | **3.80** | Cipher engine AES-256-CBC + HMAC-SHA256 + LZString dan simulator stateful berjalan baik; namun `'verify' => false` (MITM), bug fatal `simrs:sync-antrol`, SEP palsu di `/admin/sep/generate`, `searchPeserta` memanggil method tidak ada, error `201` menjadi HTTP 201, dan retry job MR patah. |
| **Security & Privacy** | 15% | 15 | **2.25** | Rate limit & private storage `PaymentProof` ada, tetapi `/poli/panggil*` & `/api/apm-api/*` tanpa autentikasi, `/admin/antrol-monitor` & `/admin/sep` terbuka ke `demo`/`client`, PII/PHI plaintext di log & DB, SSL verify mati, dormant privilege escalation `superadmin`, 102 Composer + 15 NPM advisories, dan `CyberSecurityAuditTest` gagal. |
| **Performance & Scalability** | 8% | 20 | **1.60** | Vite production build berhasil (`681.60 kB` bundle) dan test selesai `70.71s`; namun load test 50–500 VU `NOT EXECUTED`, dan SQLite single-writer + `GatewayLog` sinkron + N+1 dashboard + 60s sync HTTP calls tidak layak untuk beban tinggi RS. |
| **Infrastructure & DevOps** | 7% | 30 | **2.10** | `Dockerfile`, `docker-compose.yml`, dan `deploy.sh` (dengan `VACUUM INTO` & rollback image) tersedia; tetapi tidak ada queue worker, cron scheduler, CI/CD, monitoring/alerting, offsite/encrypted backup, dan uji restore `NOT VERIFIED`. |
| **Testing & QA** | 5% | 48 | **2.40** | 155 test PHPUnit lulus (khususnya `SimulationApiTest` & rate limiter); namun 1 test security aktif gagal (`CyberSecurityAuditTest`), 0 test `AdminAntrolMonitorController`, 0 negative RBAC test poli/APM/SEP, 0 E2E/frontend test, dan test API melewati bypass auth unit-test. |
| **UX & Operational Readiness** | 5% | 35 | **1.75** | UI modern Vue 3 + Tailwind, namun ada tombol data uji coba di kiosk pasien, silent fallback ke pasien dummy, error polling TV tersembunyi, filter dashboard rusak, master dokter tidak konsisten, dan kurangnya aksesibilitas. |
| **TOTAL SKOR** | **100%** | — | **22.70 / 100** | **Kategori: Di Bawah 60 — Memerlukan Perbaikan Besar (`NOT PRODUCTION READY`)** |

> **Catatan Perspektif Ganda:**  
> Bahkan apabila sistem ini hanya dinilai secara sempit sebagai **Bridging Gateway BPJS/SATUSEHAT & APM Kiosk** (tanpa menuntut modul RME/Farmasi/Kasir/Akuntansi), sistem tetap berstatus **NOT PRODUCTION READY** karena **10 dari 11 temuan CRITICAL (`CRIT-02` s/d `CRIT-11`)** berada langsung pada lapisan gateway, APM, keamanan, privasi UU PDP, dan dependensi.

---

## 2. Evaluasi 8 Final Go-Live Acceptance Gates (Section 19)

| Gate | Kriteria | Status | Bukti / Alasan Penolakan |
|---|---|---|---|
| **GATE 1 — FUNCTIONAL** | Modul kritis teruji, workflow utama berhasil, 0 defect kritis | **FAIL** | Modul inti SIMRS tidak ada (`CRIT-01`); `simrs:sync-antrol` crash (`CRIT-06`); `AdminSepController::generate` palsu (`HIGH-01`); `daftarMandiri` race condition (`CRIT-10`). |
| **GATE 2 — CLINICAL** | Workflow klinis divalidasi dokter/perawat, RME sesuai PMK 24/2022, 0 risiko keselamatan pasien | **FAIL** | Tidak ada RME/SOP klinis/TTE/lock (`CRIT-01`); layar kiosk menampilkan tombol uji coba & fallback pasien fiktif (`HIGH-02`). |
| **GATE 3 — INTEGRATION** | SATUSEHAT & BPJS teruji live, retry & rekonsiliasi tersedia | **FAIL** | Belum diuji live (`NOT VERIFIED`); SATUSEHAT terbelah & gagal di `.env.example` (`CRIT-08`); BPJS `'verify' => false` (`CRIT-04`); retry job MR & Antrol patah (`CRIT-06`, `HIGH-04`). |
| **GATE 4 — SECURITY** | Auth & authz teruji, 0 vulnerability kritis, data terlindungi, audit trail ada | **FAIL** | `/poli/panggil*` & `/api/apm-api/*` tanpa auth (`CRIT-02`); RBAC Antrol/SEP jebol (`CRIT-03`); PHI plaintext di log/DB (`CRIT-05`); `CVE-2026-114509` (`CRIT-09`); `CyberSecurityAuditTest` gagal (`CRIT-11`); 0 audit trail (`HIGH-12`). |
| **GATE 5 — DATA** | Integritas DB tervalidasi, 0 inkonsistensi transaksi, backup & restore teruji | **FAIL** | Race condition antrean & approval (`CRIT-10`); SQLite contention (`HIGH-08`); backup offsite & uji restore `NOT VERIFIED` (`HIGH-09`). |
| **GATE 6 — PERFORMANCE** | Load test 50–500 VU selesai, kapasitas sesuai target RS, bottleneck ditangani | **FAIL (`NOT EXECUTED`)** | Load testing belum dijalankan (`HIGH-14`); bottleneck SQLite, N+1, dan blocking 60s belum diselesaikan. |
| **GATE 7 — INFRASTRUCTURE** | Monitoring, alerting, deploy, rollback, & DRP tersedia & teruji | **FAIL** | Tidak ada worker queue & scheduler di Docker (`HIGH-07`); tidak ada monitoring/alerting/CI/DRP (`HIGH-07`, `HIGH-09`). |
| **GATE 8 — OPERATIONAL** | SOP, user training, UAT, helpdesk & persetujuan manajemen RS tersedia | **FAIL (`NOT VERIFIED`)** | Tidak ada bukti SOP rumah sakit, training nakes/petugas, UAT resmi, maupun sign-off manajemen. |

**Keputusan Akhir:** **NOT PRODUCTION READY** (0 dari 8 Gate terpenuhi).
