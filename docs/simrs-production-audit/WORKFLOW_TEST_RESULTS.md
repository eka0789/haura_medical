# WORKFLOW & AUTOMATED TEST RESULTS — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Hasil Eksekusi Automated Test Suite (`php artisan test`):**
- **Status:** **FAILED** (Exit Code `1`)
- **Ringkasan:** `155 passed`, `1 failed`, `1262 assertions`, Durasi `70.71s`.
- **Test yang Gagal:** `Tests\Feature\Web\CyberSecurityAuditTest > public upload directory has script execution prevention htaccess` (`tests\Feature\Web\CyberSecurityAuditTest.php:106` — `Failed asserting that file "C:\Users\LENOVO\SIMRS\storage\app/public/.htaccess" exists.`).
- **Pemeriksaan Gaya Kode (`php vendor/bin/pint --test`):** **FAILED** (Exit Code `1` — `255 files, 146 style issues`).
- **Frontend Production Build (`npm run build`):** **PASS** (Exit Code `0` — `15.34s`, `777 modules`).

---

## 1. Hasil Pengujian Workflow End-to-End (Phase 9: Scenarios 1–6)

| Skenario | Hasil Audit & Simulasi | Status Akhir | Bukti / Gap |
|---|---|---|---|
| **Scenario 1: Pasien Rawat Jalan Umum** (Daftar -> Kunjungan -> Antrean -> Dokter RME/SOAP/Diag/Resep -> Farmasi Dispensing -> Tagihan Kasir -> Jurnal -> Selesai) | **Hanya langkah Antrean APM & Panggil Poli** (`NON JKN`) yang ada di kode (`ApmKioskIntegrationTest` & `AntrolDisplayAndPoliTest`). Langkah pemeriksaan dokter, SOAP, diagnosis, resep, dispensing farmasi, billing kasir, dan jurnal akuntansi **tidak ada di codebase**. | **FAIL / NOT IMPLEMENTED** | `database/migrations/` (0 tabel RME/Farmasi/Kasir/Akuntansi); `ApotekController.php` stub kosong. |
| **Scenario 2: Pasien Rawat Jalan BPJS** (Registrasi -> Validasi Peserta -> Rujukan -> SEP -> Antrean -> Dokter -> RME -> Diagnosis -> Resep -> Farmasi -> Selesai -> Klaim) | **Parsial:** Endpoint bridging VClaim/Rujukan/SEP/e-MR & simulator ada dan lulus uji mock (`BpjsIntegrationTest`, `SimulationApiTest`), tetapi **tidak terhubung satu sama lain** menjadi alur SIMRS. Di UI Admin: `AdminSepController::generate()` memalsukan SEP lokal (`rand()`), `ApmController::searchPeserta()` gagal mengambil rujukan (`queryListRujukanFaskes1` tidak ada), `simrs:sync-antrol` crash jika ada antrean JKN, serta belum pernah diuji ke server BPJS live. | **FAIL / PARTIAL (Mock Only)** | `AdminSepController.php:93-142`, `ApmController.php:66`, `SyncLocalSimrsToBpjsCommand.php:102-119`. |
| **Scenario 3: Pasien Rawat Inap** (Admission -> Bed -> Visit -> Perawat -> Lab/Rad -> Obat -> Billing -> Deposit -> Discharge -> Resume -> Final Billing -> Jurnal) | Seluruh modul Rawat Inap tidak ada di aplikasi. | **NOT IMPLEMENTED** | 0 tabel/controller/UI Rawat Inap. |
| **Scenario 4: IGD / Emergency** (Registrasi darurat -> Triage -> Pemeriksaan -> Tindakan -> Obat -> Observasi -> Ranap/Rujuk/Pulang) | Seluruh modul IGD/Triage tidak ada di aplikasi. | **NOT IMPLEMENTED** | 0 tabel/controller/UI IGD. |
| **Scenario 5: Gangguan Sistem Eksternal** (SATUSEHAT/BPJS down -> Catat gagal -> Pelayanan lokal jalan -> Retry otomatis -> Monitor status -> Rekonsiliasi) | **Gagal di produksi:** (a) SATUSEHAT timeout melempar `RuntimeException`/`ConnectionException` unhandled 500 tanpa retry/tabel log; (b) `ProcessBpjsMedicalRecordJob` langsung memanggil `$this->fail()` di percobaan ke-1 tanpa retry; (c) APM/Poli menelan `Throwable` tanpa antrean retry/rekonsiliasi; (d) `Apm/Kiosk.vue` diam-diam membuat pasien fiktif saat lookup gagal. | **FAIL** | `HttpClient.php:41-43`, `ProcessBpjsMedicalRecordJob.php:51`, `ApmController.php:48,228,346`, `Apm/Kiosk.vue:196-220`. |
| **Scenario 6: Gangguan Infrastruktur** (DB down, Queue worker mati, Redis gangguan, Server restart, Internet putus, Storage error) | (a) `deploy/docker-compose.yml` tidak punya worker sehingga job sudah mati sejak awal; (b) SQLite single file menjadi SPOF; (c) tidak ada backup offsite maupun uji restore; (d) Display TV menelan error koneksi tanpa indikator offline. | **FAIL / NOT VERIFIED** | `deploy/docker-compose.yml`, `deploy.sh`, `Display/Antrean.vue:90-112`. |

---

## 2. Evaluasi Cakupan Automated Tests yang Ada (`tests/` — 37 File)

- **Area yang Teruji Baik (dengan catatan mocking):**
  - `SimulationApiTest` (12 tests): Menguji lifecycle SEP & Antrol simulasi, idempotency `request_id`, konflik payload, dan urutan Task ID 1–7.
  - `ApiClientRateLimitTest` (7 tests) & `SecurityRateLimiterTest` (4 tests): Menguji rate limit per client & kuota trial 50/hari.
  - `PaymentProofTest` (13 tests) & `AdminClientManagementTest` (9 tests): Menguji upload bukti bayar privat, IDOR `404`, dan manajemen klien superadmin.
- **Blind Spot Berbahaya:**
  1. `EnsureClientApiKey.php:31-33` membypass autentikasi saat `app()->runningUnitTests() && !$rawToken`, sehingga `BpjsValidationTest`, `SatuSehatValidationTest`, dan `BpjsMedicalRecord*Test` lolos tanpa header API key!
  2. `AntrolDisplayAndPoliTest.php:59-91` justru memvalidasi bahwa `/poli/panggil*` dapat diakses dan dimutasi **tanpa login**.
  3. **0 test** untuk `AdminAntrolMonitorController`, **0 test** negatif `401/403` untuk `/admin/sep*`, `/admin/antrol-monitor*`, `/api/apm-api/*`, **0 test** untuk `simrs:sync-antrol` dengan data `Antrean` nyata, dan **0 test** JavaScript/E2E browser.

---

## 3. Test Plan Prioritas (Synthetic Data — Siap Eksekusi Setelah Perbaikan P0/P1)

| Test ID | Modul | Preconditions & Synthetic Data | Steps | Expected Result | Actual Result (Saat Ini) | Status |
|---|---|---|---|---|---|---|
| **TC-01** | Security / Poli | Guest (belum login), synthetic `Antrean` ID `1` (`Tn. Uji Coba`) | `GET /poli/panggil`, `POST /poli/panggil/1/panggil` | HTTP `401`/`302` redirect login; state tidak berubah | Mengembalikan `200` & mengubah `status` ke `Dipanggil Poli` | **FAIL** |
| **TC-02** | Security / APM | Guest tanpa device token | `GET /api/apm-api/status-antrean`, `POST /api/apm-api/update-task` | HTTP `401 Unauthorized` | Mengembalikan `200` & membocorkan PII pasien | **FAIL** |
| **TC-03** | Security / RBAC | User `demo@simrs.local` atau trial client | `GET /admin/antrol-monitor`, `POST /admin/sep/generate` | HTTP `403 Forbidden` | Mengembalikan `200` & dapat memodifikasi `nomor_sep` | **FAIL** |
| **TC-04** | Concurrency / APM | 20 request paralel `POST /api/v1/apm/daftar-mandiri` pada poli `INT` | Kirim 20 request konkuren di DB transaksi/MySQL | 20 nomor antrean unik berurutan (`001..020`), tanpa duplikasi/over-quota | Race condition `count() + 1` menghasilkan nomor antrean duplikat | **NOT EXECUTED (Code FAIL)** |
| **TC-05** | BPJS Antrol CLI | 1 record `Antrean` (`jenispasien=JKN`, `task1_waktu` terisi) | Jalankan `php artisan simrs:sync-antrol` (live/Http::fake) | Task 1 terkirim ke `/antrean/updatewaktu`, tercatat status synced | Crash fatal `Unknown named parameter $jenispasien` & tidak memanggil `->exec()` | **FAIL (Code Inspection)** |
| **TC-06** | BPJS Error Mapping | `Http::fake` BPJS mengembalikan `metaData.code = "201"` | `GET /api/v1/bpjs/peserta?nomor=0000000000000&tipe=1` | HTTP `404`/`422` (bukan `201 Created`) | Mengembalikan HTTP `201 Created` | **FAIL (Code Inspection)** |
| **TC-07** | SATUSEHAT Stack | `.env` standar dari `.env.example` + kredensial sandbox valid | `GET /api/v1/satu-sehat/token`, `POST /api/v1/satu-sehat/encounter/send` | Token didapat & Encounter terkirim dengan `status` dinamis & `period.end` | Gagal exception `organization_id` kosong (config key mismatch) | **FAIL** |
| **TC-08** | BPJS Medical Record | `Http::fake` return 500 di attempt 1, 200 di attempt 2 | Dispatch `ProcessBpjsMedicalRecordJob` via queue worker | Job retry setelah backoff dan sukses pada attempt 2 | Job langsung `$this->fail()` di attempt 1, tidak pernah retry | **FAIL (Code Inspection)** |
| **TC-09** | Payment Approval | `PaymentProof` `pending`, 2 request `approve` paralel | Kirim 2 `POST /admin/payment-proofs/{id}/approve` bersamaan | Hanya 1 yang sukses; perpanjangan masa aktif hanya 1x (`+30 hari`) | Tidak ada lock/transaksi -> berpotensi extend 2x (`+60 hari`) | **NOT EXECUTED (Race Risk)** |
| **TC-10** | Full Clinical E2E | Pasien Umum/BPJS di RS (Rajal/Ranap/IGD/Farmasi/Kasir/Akuntansi) | Jalankan alur lengkap dari pendaftaran s/d jurnal & laporan keuangan | Seluruh data klinis, stok, billing, dan jurnal konsisten | Modul RME, Farmasi, Kasir, Akuntansi, Ranap, IGD tidak tersedia | **NOT IMPLEMENTED** |
