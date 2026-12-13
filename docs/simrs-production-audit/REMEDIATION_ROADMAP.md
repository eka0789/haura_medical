# REMEDIATION ROADMAP — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Penyusunan:** 2026-12-13  
**Aturan Pelaksanaan (Phase 16):** Setiap perbaikan wajib dikerjakan pada branch terpisah, disertai analisis root cause, identifikasi risiko regresi, pembuatan/pembaruan automated tests, dan eksekusi test suite sebelum merge. **Tidak ada perubahan kode yang dilakukan selama fase audit ini.**

---

## Ringkasan Prioritas & Estimasi

| Prioritas | Fokus | Jumlah Temuan | Estimasi Total (1–2 Engineer) |
|---|---|---:|---|
| **P0 — CRITICAL** | Keamanan akses, privasi UU PDP, SSL, bug fatal sync, dependensi kritis, race condition, & kejelasan scope SIMRS | 11 (`CRIT-01`–`CRIT-11`) | ~2–3 minggu (untuk scope Gateway/APM); **+6–12 bulan** jika membangun modul Full SIMRS |
| **P1 — HIGH** | Integrasi BPJS & SATUSEHAT, retry/rekonsiliasi, DB/Redis produksi, worker/scheduler, backup/restore, audit trail, CSP/CORS | 14 (`HIGH-01`–`HIGH-14`) | ~3–4 minggu |
| **P2 — MEDIUM** | Optimasi query/timeout, UX/error state, validasi lanjutan, master data terpadu, test coverage & WCAG AA | 10 (`MED-01`–`MED-10`) | ~2–3 minggu |
| **P3 — LOW** | Code formatting Pint, pembersihan dead code, `rel="noopener"`, bundle splitting, sinkronisasi docs | 5 (`LOW-01`–`LOW-05`) | ~3–4 hari |

---

## Fase P0 — CRITICAL (Wajib Sebelum Uji Staging / Operasional Apa Pun)

| Urutan | ID Terkait | Rencana Perubahan | Dependency | Acceptance Criteria |
|---|---|---|---|---|
| **P0.1** | `CRIT-01` | **Penetapan Scope Sistem:** Putuskan apakah repositori diposisikan resmi sebagai *Bridging Gateway + APM* (integrasikan ke SIMRS EMR/Farmasi/Kasir/Akuntansi eksisting) atau dikembangkan menjadi Full SIMRS. | Keputusan Manajemen RS | Dokumen arsitektur & batas modul ditandatangani. |
| **P0.2** | `CRIT-02`, `CRIT-03`, `CRIT-07` | **Penutupan Celah Autentikasi & RBAC:** (a) Pasang middleware `auth` + `role` pada `/poli/panggil*`; (b) Ganti `/api/apm-api/*` dengan device token / IP allowlist & hapus `nama_pasien` dari `/display-state`; (c) Pindahkan `/admin/antrol-monitor*` & `/admin/sep*` ke dalam grup `role:superadmin\|bpjs\|pendaftaran` & tambah ownership/role check di controller; (d) Matikan `/demo-login` di produksi; (e) Hapus unrouted `Api\AuthController`, `UserManagementController`, & stub. | — | Test negatif 401/403 lulus untuk guest, demo, & trial client di semua rute tersebut. |
| **P0.3** | `CRIT-04`, `CRIT-05` | **Keamanan Transport & Privasi UU PDP:** (a) Set `'verify' => true` di `BaseBridgingV3`; (b) Hapus logging payload mentah/terdekripsi di `BaseBridgingV3::writeLog()`, redaksi PII (`nik`, `noKartu`, `nama`, `nohp`) sebelum masuk `gateway_logs`; (c) Terapkan cast `encrypted` pada `satusehat_tokens.token` & kolom PHI sensitif, plus `$hidden` pada `Antrean`/`SatuSehatToken`. | — | SSL verified aktif; inspeksi `laravel.log` & `gateway_logs` bebas PII mentah. |
| **P0.4** | `CRIT-09`, `CRIT-11` | **Patch Dependensi Kritis & Perbaikan Test Gate:** (a) Upgrade `laravel/framework` (>=12.74.0), `symfony/*`, `guzzlehttp/guzzle`, `league/commonmark`, dan `npm update` (`vue`, `axios`, `vite`); (b) Tambah `storage/app/public/.htaccess` (atau sesuaikan kebijakan Nginx/Apache + test) dan hapus bypass `runningUnitTests()` di `EnsureClientApiKey.php:31-33`. | — | `composer audit` & `npm audit` bersih dari Critical/High runtime; `php artisan test` 100% PASS. |
| **P0.5** | `CRIT-06` | **Perbaikan Fatal `simrs:sync-antrol`:** Perbaiki argumen `updateWaktuAntrean` + panggil `->exec()`, tambah tabel/kolom `task{1..7}_synced_at`, refresh `$targetDate` di loop daemon, & tambah feature test dengan data `Antrean` JKN nyata. | P0.3 | `simrs:sync-antrol` berhasil menyinkronkan antrean JKN tanpa crash & idempoten. |
| **P0.6** | `CRIT-10` | **Transaksi & Locking Antrean / Billing SaaS:** Bungkus `ApmController::daftarMandiri`, `checkIn`, `AdminPaymentProofController::approve`, `AdminClientController::extendSubscription`, dan `BpjsMedicalRecordController` dengan `DB::transaction` + row lock + unique constraint urutan antrean. | — | Uji konkurensi 20 request paralel 0 duplikasi nomor antrean & 0 double-extend. |
| **P0.7** | `CRIT-08` | **Konsolidasi Stack SATUSEHAT:** Hapus duplikasi `App\Services\SatuSehat\OAuth2Client` & `FHIR\Encounter`; migrasikan `TokenController` & `EncounterController` ke `SatuSehatManager` + `EncounterBuilder`; perbaiki bug `status`/`participant`/`period.end`; pisahkan env `DEV`/`STG`/`PROD` secara konsisten. | P0.3 | `/api/v1/satu-sehat/token` & `/encounter/send` berjalan dengan `.env.example` standar. |

---

## Fase P1 — HIGH (Wajib Sebelum Go-Live Operasional)

| Urutan | ID Terkait | Rencana Perubahan | Dependency | Acceptance Criteria |
|---|---|---|---|---|
| **P1.1** | `HIGH-01`, `HIGH-02`, `HIGH-03`, `HIGH-05` | **Integritas Integrasi BPJS & APM:** Hapus generator SEP palsu `rand()` & dummy `Ny. Rahmawati` dari `AdminSepController` (integrasikan ke `queryInsertSEP`); perbaiki `ApmController::searchPeserta` ke `queryMultiRujukan`; hapus fallback pasien fiktif & tombol uji coba di `Kiosk.vue`; perbaiki HTTP status error BPJS `201` -> `422`/`404`; refresh security context per `exec()`; perbaiki key `services.bpjs_v3` di `BpjsTesterPageController`. | P0.2, P0.5 | UAT internal semua alur VClaim/APM/SEP lulus tanpa mock fallback tersembunyi. |
| **P1.2** | `HIGH-04`, `HIGH-06` | **Reliabilitas Job, Rekonsiliasi & Profil FHIR SATUSEHAT:** Hapus `$this->fail()` prematur di `ProcessBpjsMedicalRecordJob` & tambah `ShouldBeUnique`; buat tabel outbox/log rekonsiliasi SATUSEHAT + retry 429/5xx + catch `RuntimeException`; perbaiki seluruh bug builder FHIR (`AllergyIntolerance`, `Condition`, `MedicationRequest`, `DiagnosticReport`, `Invoice`, `Immunization`, `Procedure`, `ServiceRequest`, `Coverage`/`Claim`) dan tambah resource `Organization`, `Location`, `Practitioner`, `Patient`, `Composition`. | P0.7 | Kegagalan jaringan/429/5xx terekam, di-retry otomatis, dan payload FHIR valid di Staging SATUSEHAT. |
| **P1.3** | `HIGH-07`, `HIGH-08`, `HIGH-09`, `HIGH-10` | **Produksi Infra, Database, Queue, Backup & CI/CD:** Migrasikan produksi ke MySQL/PostgreSQL + Redis; tambah container `queue:work` & `scheduler` + `HEALTHCHECK` di `docker-compose.yml`; pasang Prometheus/Alerting/Sentry; siapkan backup harian terenkripsi offsite + uji restore terdokumentasi; buat GitHub Actions CI (`test`, `audit`, `build`, `pint`); selaraskan `scripts/export-hospital-zip.sh` & `.env.example` (`APP_DEBUG=false`, `SESSION_ENCRYPT=true`). | P0.4 | CI hijau, backup restore teruji sukses, queue worker aktif memproses job e-MR. |
| **P1.4** | `HIGH-11`, `HIGH-12`, `HIGH-13` | **Hardening Auth, Audit Trail & Headers:** Set `sanctum.expiration`, enforce `Password::min(10)->...`, hapus `$remember=true` paksa; buat tabel `audit_logs` immutable untuk semua aksi admin/klinis/keamanan & kunci `log-simulation`; tambah CSP di `SecurityHeadersMiddleware` & `config/cors.php`. | P0.2 | Audit trail lengkap terverifikasi; header CSP & CORS lulus pengecekan. |
| **P1.5** | `HIGH-14` | **Uji Sandbox Live & Load Testing Staging:** Jalankan E2E terhadap Sandbox resmi BPJS & SATUSEHAT, serta eksekusi suite k6 `LT-01`..`LT-05` (50/100/250/500 VU). | P1.1–P1.3 | Laporan p50/p95/p99 & error rate memenuhi SLO RS. |

---

## Fase P2 & P3 — MEDIUM & LOW (Penguatan Operasional & Kualitas)

- **P2 (`MED-01` – `MED-10`):** Sentralisasi master poli/dokter (`polikliniks` & `dokters`), perbaiki cast `GatewayLog` & filter dashboard admin, perbaiki N+1 `AdminDashboardController` + pagination + timeout HTTP `5s/15s`, tambah error/offline UI di Display TV/Poli/SEP + Bearer auth di Tester Studio, perketat validasi `days`/URL/path BPJS, tambah FK/index DB + bersihkan file bukti saat hapus user + keluarkan `subscription_ends_at` dari `$fillable`, perbaiki brute-force window atomik, lengkapi negative/E2E Playwright tests, terapkan modal/label WCAG AA + konsistensi cetak karcis, serta strip EXIF upload & batasi protokol cURL.
- **P3 (`LOW-01` – `LOW-05`):** Jalankan `vendor/bin/pint`, hapus dead code (`SatuSehatFacade`, `EncounterBuilder` duplikat, `BaseAntrianBridging`, `riwayatSep`), tambah `rel="noopener noreferrer"`, optimasi Vite chunking + font Satoshi, dan perbaiki `README.md` (`simrs:sync-antrol`) & `docs/satusehat.md`.
