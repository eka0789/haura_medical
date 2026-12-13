# RISK REGISTER — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Total Temuan:** **40** (`11 CRITICAL`, `14 HIGH`, `10 MEDIUM`, `5 LOW`)  
**Retest Status Awal:** Seluruh temuan berstatus `OPEN` (audit bersifat read-only; belum ada remediasi kode yang dilakukan).

---

## 1. Temuan CRITICAL (`CRIT-01` – `CRIT-11`)

### CRIT-01 — Seluruh Modul Inti Klinis, Farmasi, Penunjang, Kasir, dan Akuntansi Tidak Tersedia
- **Modul:** Core SIMRS (Master Data, RME, Rajal Klinis, Ranap, IGD, Farmasi, Kasir/Billing, Akuntansi)
- **Severity:** `CRITICAL`
- **Deskripsi:** Repositori hanya berisi Bridging Gateway BPJS/SATUSEHAT, Simulator, APM Kiosk, Display TV, Layar Panggil Poli, dan Portal SaaS. Seluruh modul operasional klinis dan keuangan rumah sakit tidak ada.
- **Bukti:** `database/migrations/` (hanya 17 migrasi gateway/SaaS, 0 tabel pasien/RME/obat/billing/jurnal); `app/Http/Controllers/Api/ApotekController.php:7-17` & `VClaimController.php:7-17` (stub unrouted); `AntreanRsController.php:9-43` (mengembalikan `data: []`).
- **Root Cause:** Proyek dibangun sebagai *SIMRS Bridging Gateway & Simulator*, bukan aplikasi SIMRS lengkap.
- **Dampak Bisnis:** Rumah sakit tidak dapat mengoperasikan pendaftaran klinis penuh, rekam medis, apotek, kasir, maupun pembukuan keuangan dengan sistem ini saja.
- **Dampak Terhadap Pelayanan Pasien:** Tidak ada pencatatan SOAP, alergi, resep aman, triase IGD, atau kontrol bed rawat inap -> risiko fatal jika disangka sebagai SIMRS siap pakai.
- **Rekomendasi:** Tetapkan scope eksplisit (hanya gateway bridging di depan SIMRS eksisting, ATAU bangun modul klinis-keuangan lengkap beserta migrasi & UAT klinis terpisah sebelum go-live).
- **Estimasi Effort:** 6–12 bulan (bila membangun Full SIMRS) / 1 hari (bila diposisikan ulang secara resmi sebagai Gateway Pendamping SIMRS Eksisting).
- **Acceptance Criteria:** Keputusan arsitektur disahkan manajemen RS; jika Full SIMRS, seluruh modul klinis & keuangan terimplementasi dan lolos UAT klinis.
- **Retest Status:** `OPEN`

### CRIT-02 — Endpoint Operasional Poli & APM Kiosk Terbuka Tanpa Autentikasi
- **Modul:** Security / Poli Panggil / APM Kiosk
- **Severity:** `CRITICAL`
- **Deskripsi:** Route `/poli/panggil`, `POST /poli/panggil/{antrean}/panggil`, `POST /poli/panggil/{antrean}/selesai`, dan seluruh 7 endpoint `/api/apm-api/*` dapat diakses dan dimutasi tanpa autentikasi.
- **Bukti:** `routes/web.php:24-26` (hanya middleware `web`); `routes/api.php:169-177` (hanya `throttle:120,1`); `PoliPanggilController.php:23-93`; `ApmController.php:25-88,152-429`; `DisplayAntreanController.php:60` (membocorkan `nama_pasien` via `last_call`).
- **Root Cause:** Ketiadaan middleware `auth` / `client.api` atau token perangkat khusus pada endpoint operasional lantai poli & kiosk.
- **Dampak Bisnis:** Kebocoran massal PII pasien, penyalahgunaan kuota API BPJS oleh pihak luar, dan manipulasi antrean RS.
- **Dampak Terhadap Pelayanan Pasien:** Pihak tidak berwenang dapat memanggil/menyelesaikan antrean pasien di poli atau mengacaukan urutan layanan & layar TV ruang tunggu.
- **Rekomendasi:** Wajibkan autentikasi RBAC (`auth`, `role:dokter|perawat|poli|superadmin`) pada `/poli/panggil*`; amankan `/api/apm-api/*` dengan device/kiosk scoped API token + IP allowlist + CORS ketat; hapus `nama_pasien` penuh dari feed publik `/display-state`.
- **Estimasi Effort:** 2–3 hari.
- **Acceptance Criteria:** Request anonim ke `/poli/panggil*` & `/api/apm-api/*` (selain display teranonymisasi) ditolak dengan HTTP `401`/`302`.
- **Retest Status:** `OPEN`

### CRIT-03 — Broken RBAC pada `/admin/antrol-monitor` & `/admin/sep` + `/demo-login` Terbuka
- **Modul:** Security / Admin Antrol / SEP
- **Severity:** `CRITICAL`
- **Deskripsi:** `/admin/antrol-monitor*` dan `/admin/sep*` berada di luar grup `role:superadmin` dan tidak mengecek role di controller. Karena `POST /demo-login` terbuka dan `EnsureActiveSubscription` mengizinkan `demo` & `client`, siapa saja dapat masuk melihat PII pasien, memajukan Task ID ke BPJS, dan menimpa `nomor_sep` pada `Antrean` ID mana pun (IDOR).
- **Bukti:** `routes/web.php:136-141` (di luar blok `role:superadmin` yang tutup di L134); `EnsureActiveSubscription.php:37-40`; `AdminAuthController.php:79-98`; `AdminSepController.php:110-115`; `AdminAntrolMonitorController.php:21-115`.
- **Root Cause:** Penempatan route di luar grup middleware otorisasi dan ketiadaan policy/guard lingkungan pada `/demo-login`.
- **Dampak Bisnis:** Pelanggaran UU PDP, pencemaran data SEP rumah sakit, dan klaim BPJS bermasalah akibat mutasi Task ID/SEP oleh akun trial/demo.
- **Dampak Terhadap Pelayanan Pasien:** Perubahan status antrean/SEP pasien yang tidak sah menghambat pelayanan poli dan penjaminan BPJS.
- **Rekomendasi:** Pindahkan `/admin/antrol-monitor*` dan `/admin/sep*` ke middleware `role:superadmin|bpjs|pendaftaran`; nonaktifkan `/demo-login` dan seeder akun demo saat `APP_ENV=production` / `STANDALONE_MODE=true`.
- **Estimasi Effort:** 1 hari.
- **Acceptance Criteria:** User `client` dan `demo` menerima `403` pada `/admin/antrol-monitor*` dan `/admin/sep*`; `/demo-login` mengembalikan `404`/`403` di produksi.
- **Retest Status:** `OPEN`

### CRIT-04 — Verifikasi Sertifikat SSL/TLS Dinonaktifkan Global pada Koneksi BPJS
- **Modul:** BPJS Integration / Security
- **Severity:** `CRITICAL`
- **Deskripsi:** `BaseBridgingV3::__construct()` menyetel `'verify' => false` untuk semua request HTTP keluar ke BPJS VClaim, Antrol, dan e-Rekam Medis.
- **Bukti:** `app/Services/Bpjs/BaseBridgingV3.php:45-48` (`'verify' => false`).
- **Root Cause:** Konfigurasi debug/dev terbawa permanen tanpa flag lingkungan atau CA bundle resmi.
- **Dampak Bisnis:** Rentan terhadap serangan Man-in-the-Middle (MITM), pencurian `X-cons-id`/`user_key`/`X-signature`, serta manipulasi data SEP/klaim.
- **Dampak Terhadap Pelayanan Pasien:** Pencurian/pemalsuan data kepesertaan, rujukan, dan rekam medis pasien dalam transit.
- **Rekomendasi:** Hapus `'verify' => false` (wajib `'verify' => true` secara default; izinkan override hanya untuk lokal non-produksi dengan warning eksplisit).
- **Estimasi Effort:** 0.5 hari.
- **Acceptance Criteria:** Seluruh request outbound BPJS di produksi memverifikasi rantai sertifikat TLS server tujuan.
- **Retest Status:** `OPEN`

### CRIT-05 — Pencatatan PHI/PII Pasien & Token dalam Plaintext di Log & Database
- **Modul:** Privacy / Security / Database
- **Severity:** `CRITICAL`
- **Deskripsi:** Data sensitif (NIK, nomor kartu BPJS, nama, diagnosis, bundle FHIR lengkap, dan token OAuth SATUSEHAT) dicatat plaintext di `laravel.log`, `gateway_logs`, `bpjs_medical_record_payloads`, `antreans`, dan `satusehat_tokens`.
- **Bukti:** `BaseBridgingV3.php:119-124,247-255`; `EnsureClientApiKey.php:178-179`; `BpjsTesterPageController.php:125`; `BpjsMedicalRecordController.php:298-301`; `OAuth2Client.php:71-76,87-90`; `SatuSehatToken.php`; `Antrean.php`.
- **Root Cause:** Tidak ada redaction/masking PII pada logger, log level default `debug`, serta tidak ada enkripsi kolom sensitif at-rest.
- **Dampak Bisnis:** Pelanggaran berat UU PDP 27/2022 (potensi sanksi administratif/denda) dan PMK 24/2022.
- **Dampak Terhadap Pelayanan Pasien:** Kebocoran rahasia medis pasien bila file log, database backup, atau dashboard admin terkompromi.
- **Rekomendasi:** Hapus logging payload mentah di `BaseBridgingV3` & `EnsureClientApiKey` (ganti dengan correlation ID + metadata aman + redaksi field PII); terapkan `encrypted` cast pada token & payload medis sensitif; sembunyikan PII di `$hidden` model.
- **Estimasi Effort:** 3–4 hari.
- **Acceptance Criteria:** Uji inspeksi `laravel.log`, `gateway_logs`, dan `satusehat_tokens` menunjukkan 0 NIK/noKartu/diagnosis/token plaintext.
- **Retest Status:** `OPEN`

### CRIT-06 — Bug Fatal Runtime pada Command Sinkronisasi BPJS Antrol (`simrs:sync-antrol`)
- **Modul:** BPJS Antrean Online (CLI Sync)
- **Severity:** `CRITICAL`
- **Deskripsi:** `SyncLocalSimrsToBpjsCommand` memanggil `updateWaktuAntrean` dengan argumen named `waktu:` dan `jenispasien:` yang tidak cocok dengan signature `AntrianBridgingService::updateWaktuAntrean`, tidak memanggil `->exec()`, mengakses objek sebagai array, tidak menandai task tersinkronisasi (infinite resend di `--daemon`), dan membekukan `$targetDate` saat melewati tengah malam.
- **Bukti:** `app/Console/Commands/SyncLocalSimrsToBpjsCommand.php:40,49-56,102-119` vs `app/Services/Antrian/AntrianBridgingService.php:84-98`; `README.md:102` (menyebut `simrs:sync-bpjs`).
- **Root Cause:** Refactor `AntrianBridgingService` tidak diikuti pembaruan pada command artisan, dan unit/feature test hanya menguji `--dry-run` pada DB kosong (`AntrolDisplayAndPoliTest.php:121-125`).
- **Dampak Bisnis:** Sinkronisasi otomatis Task ID 1–7 ke BPJS Antrol 100% gagal saat ada pasien JKN, menurunkan skor kepatuhan Antrol RS & berisiko penundaan pembayaran klaim BPJS.
- **Dampak Terhadap Pelayanan Pasien:** Antrean pasien JKN RS tidak tercatat di Mobile JKN / server BPJS.
- **Rekomendasi:** Perbaiki pemanggilan method + `->exec()`, tambah kolom/tabel pelacakan status sinkronisasi per task + retry backoff, refresh `$targetDate` di loop daemon, dan tambah feature test dengan data `Antrean` JKN nyata + `Http::fake`.
- **Estimasi Effort:** 2 hari.
- **Acceptance Criteria:** `php artisan simrs:sync-antrol` berhasil mengirim Task 1–7 untuk data dummy JKN dan tidak mengirim ulang task yang sudah sukses.
- **Retest Status:** `OPEN`

### CRIT-07 — Dormant Privilege Escalation (`superadmin`) & Broken Auth di Controller API Unrouted
- **Modul:** Security / API
- **Severity:** `CRITICAL`
- **Deskripsi:** `Api\AuthController::register()` langsung menetapkan role `'superadmin'` ke pendaftar baru, dan `Api\UserManagementController` mengizinkan CRUD user & ubah role tanpa otorisasi apa pun.
- **Bukti:** `app/Http/Controllers/Api/AuthController.php:27` (`$user->assignRole('superadmin')`); `app/Http/Controllers/Api/UserManagementController.php:10-67`.
- **Root Cause:** Sisa kode prototype/scaffolding yang tidak dibersihkan setelah arsitektur portal web diubah.
- **Dampak Bisnis:** Jika developer tidak sengaja menambahkan route ke `routes/api.php`, penyerang bisa langsung mengambil alih akun `superadmin`.
- **Dampak Terhadap Pelayanan Pasien:** Pengambilalihan sistem penuh dan manipulasi seluruh data integrasi RS.
- **Rekomendasi:** Hapus `Api\AuthController`, `Api\UserManagementController`, `Api\ApotekController`, `Api\DashboardController`, dan `Api\VClaimController` yang tidak terpakai (atau kunci ketat dengan middleware & tests jika memang dibutuhkan).
- **Estimasi Effort:** 0.5 hari.
- **Acceptance Criteria:** Controller yatim berbahaya tidak lagi ada di `app/Http/Controllers/Api/`.
- **Retest Status:** `OPEN`

### CRIT-08 — Dual Konfigurasi & Dual OAuth2 Client SATUSEHAT yang Saling Mematahkan + Resource Inti Absen
- **Modul:** SATUSEHAT Integration
- **Severity:** `CRITICAL`
- **Deskripsi:** 14 endpoint SATUSEHAT memakai `App\SatuSehat\*` (`config/satusehat.php` -> `SATUSEHAT_DEV_*`), sedangkan `/satu-sehat/token` & `/satu-sehat/encounter/send` memakai `App\Services\SatuSehat\*` (`config/services.php` -> `SATUSEHAT_AUTH_DEV`/`SATUSEHAT_CLIENTID_DEV` yang tidak ada di `.env.example`). Akibatnya `/token` dan `/encounter/send` crash pada konfigurasi standar, sementara `Encounter.php` memiliki bug FHIR (`status` hardcoded `'arrived'`, `display` dokter diisi nama unit, `period.end` hilang), `config/satusehat.php` mencampur URL `dev` & `stg`, dan resource dasar (`Organization`, `Location`, `Practitioner`, `PractitionerRole`, `Patient`, `Composition`, `Medication`) belum tersedia.
- **Bukti:** `TokenController.php:11`, `EncounterSubmissionService.php:12-15`, `App\Services\SatuSehat\OAuth2Client.php:27-45`, `App\Services\SatuSehat\FHIR\Encounter.php:81,184,205,209-211`, `config/satusehat.php:7-8`, `config/services.php:66-80`, `.env.example:89-102`.
- **Root Cause:** Migrasi parsial dari service lama ke package `App\SatuSehat\*` yang belum dituntaskan (`EncounterBuilder` baru dibiarkan menjadi dead code).
- **Dampak Bisnis:** Integrasi wajib Kemenkes SATUSEHAT gagal mengirim data dasar kunjungan (`Encounter`) dan tidak memenuhi syarat pelaporan RME nasional.
- **Dampak Terhadap Pelayanan Pasien:** Riwayat kunjungan klinis lintas faskes (IHS) pasien tidak tersinkronisasi.
- **Rekomendasi:** Hapus Stack B (`App\Services\SatuSehat\OAuth2Client`, `FHIR\Encounter`), migrasikan `TokenController` & `EncounterSubmissionService` ke `SatuSehatManager` + `EncounterBuilder`, satukan `config/satusehat.php` (pisahkan `dev`/`stg`/`prod`), dan tambahkan resource master (`Patient`, `Practitioner`, `Location`, `Organization`, `Composition`).
- **Estimasi Effort:** 5–7 hari.
- **Acceptance Criteria:** Seluruh 16+ endpoint SATUSEHAT menggunakan satu `OAuth2Client`/`FhirClient` dan lolos validasi skema FHIR R4 SATUSEHAT pada environment Staging Kemenkes.
- **Retest Status:** `OPEN`

### CRIT-09 — 102 Kerentanan Composer (`CVE-2026-114509` Critical Auth Bypass) & 15 Kerentanan NPM
- **Modul:** Dependencies / Supply Chain Security
- **Severity:** `CRITICAL`
- **Deskripsi:** `composer audit` mendeteksi 102 advisory pada 14 paket (`1 critical`, `19 high`, `67 medium`, `15 low`), termasuk `laravel/framework v12.54.1` (`CVE-2026-114509` Token-based API guard Auth Bypass, `CVE-2026-142612` DoS) dan `symfony/http-kernel v7.4.7` (`CVE-2026-133743` Forwarded Header spoofing). `npm audit` mendeteksi 15 kerentanan (`2 critical`, `10 high`, `2 moderate`, `1 low`), termasuk `vue`, `axios`, dan `vite`.
- **Bukti:** Output `composer audit --format=json` & `npm audit --json`.
- **Root Cause:** Lockfile (`composer.lock`, `package-lock.json`) belum diperbarui terhadap patch keamanan terbaru.
- **Dampak Bisnis:** Eksploitasi auth bypass, DoS layanan rumah sakit, atau XSS/header spoofing pada runtime produksi.
- **Dampak Terhadap Pelayanan Pasien:** Gangguan ketersediaan sistem gateway & potensi akses tidak sah ke API integrasi kesehatan.
- **Rekomendasi:** Upgrade `laravel/framework` (>=12.74.0), `symfony/*` (>=7.4.24), `guzzlehttp/guzzle` (>=7.17.4), `league/commonmark` (>=2.10.2), serta jalankan `npm update` untuk `vue`, `axios`, `vite`, dan transitive packages, diikuti regression test penuh.
- **Estimasi Effort:** 1–2 hari.
- **Acceptance Criteria:** `composer audit` & `npm audit` melaporkan 0 kerentanan Critical/High di runtime produksi dan seluruh test + `npm run build` lulus.
- **Retest Status:** `OPEN`

### CRIT-10 — Race Condition & Ketiadaan Transaksi/Lock pada Antrean APM & Approval Pembayaran
- **Modul:** Database / APM Kiosk / Billing SaaS
- **Severity:** `CRITICAL`
- **Deskripsi:** `ApmController::daftarMandiri` menghitung `count() + 1` di luar transaksi tanpa lock maupun unique constraint `(tanggalperiksa, kodepoli, kodedokter, angkaantrean)`. `ApmController::checkIn` dan `AdminPaymentProofController::approve` (`+AdminClientController::extendSubscription`) melakukan read-modify-write tanpa transaksi/lock.
- **Bukti:** `ApmController.php:162-235,272-307`; `AdminPaymentProofController.php:83-107`; `AdminClientController.php:145-160`; `2026_10_25_000000_create_antreans_table.php`.
- **Root Cause:** Tidak ada `DB::transaction`, pessimistic lock / atomic counter, maupun DB unique constraint pada urutan antrean.
- **Dampak Bisnis:** Double-extension langganan pada klik ganda/konkuren, dan inkonsistensi kuota antrean BPJS.
- **Dampak Terhadap Pelayanan Pasien:** Dua pasien mendapat nomor antrean yang sama di poli, memicu kekacauan pemanggilan & penumpukan ruang tunggu.
- **Rekomendasi:** Bungkus mutasi kritis dengan `DB::transaction` + lock (`lockForUpdate()` di MySQL/PgSQL atau serializing lock table di SQLite) serta tambahkan unique index antrean + idempotency key.
- **Estimasi Effort:** 2–3 hari.
- **Acceptance Criteria:** Uji konkurensi 20 request paralel menghasilkan nomor antrean unik tanpa duplikasi dan `approve` paralel hanya memperpanjang langganan 1x.
- **Retest Status:** `OPEN`

### CRIT-11 — Test Keamanan Aktif Gagal (`CyberSecurityAuditTest`) & Auth Bypass Unit-Test di Middleware
- **Modul:** Testing / Security
- **Severity:** `CRITICAL`
- **Deskripsi:** Menjalankan `php artisan test` gagal pada `CyberSecurityAuditTest::test_public_upload_directory_has_script_execution_prevention_htaccess` karena `storage/app/public/.htaccess` tidak ada. Selain itu, `EnsureClientApiKey.php:31-33` melewatkan autentikasi ketika `app()->runningUnitTests() && !$rawToken`, sehingga test API tidak memverifikasi penolakan token.
- **Bukti:** `php artisan test` output (`1 failed, 155 passed`); `tests/Feature/Web/CyberSecurityAuditTest.php:103-112`; `app/Http/Middleware/EnsureClientApiKey.php:31-33`.
- **Root Cause:** File `.htaccess` proteksi upload publik belum dibuat/di-commit, dan shortcut test bypass dibiarkan di middleware produksi.
- **Dampak Bisnis:** Kegagalan gerbang keamanan CI/deploy (`deploy.sh` membatalkan deploy jika `php artisan test` gagal); risiko eksekusi skrip di direktori publik jika Apache/shared hosting dipakai; ilusi cakupan test API.
- **Dampak Terhadap Pelayanan Pasien:** Kontrol keamanan file & API tidak terjamin.
- **Rekomendasi:** Hapus bypass `runningUnitTests()` di `EnsureClientApiKey` (update test agar selalu memakai `actingAs` / Sanctum token), dan pastikan proteksi direktori upload publik terpasang dan teruji.
- **Estimasi Effort:** 1 hari.
- **Acceptance Criteria:** `php artisan test` lulus 100% (`0 failed`) tanpa auth bypass di middleware produksi.
- **Retest Status:** `OPEN`

---

## 2. Temuan HIGH (`HIGH-01` – `HIGH-14`)

| ID | Nama Temuan | Modul | Bukti Utama | Root Cause | Dampak Bisnis & Pasien | Rekomendasi | Effort | Acceptance Criteria | Retest |
|---|---|---|---|---|---|---|---|---|---|
| **HIGH-01** | `AdminSepController::generate()` Memalsukan SEP Lokal & `search()` Dummy Fallback | BPJS VClaim / Web | `AdminSepController.php:62-142` | Implementasi UI admin dibuat sebagai mock tanpa memanggil `BridgingV3::queryInsertSEP` | Petugas mengira SEP resmi BPJS sudah terbit padahal fiktif -> **klaim BPJS ditolak / pasien tidak terjamin** | Integrasikan ke `BridgingV3::queryInsertSEP()` + tampilkan error BPJS eksplisit bila gagal; hapus dummy fallback di produksi | 2 hari | Pembuatan SEP di `/admin/sep` memanggil BPJS VClaim & menolak dummy jika mode live | `OPEN` |
| **HIGH-02** | `ApmController::searchPeserta()` Panggil Method Tidak Ada & Kiosk Buat Pasien Dummy | APM Kiosk / BPJS | `ApmController.php:66-70`, `Apm/Kiosk.vue:196-220,366-385` | Nama method salah (`queryListRujukanFaskes1` vs `queryMultiRujukan`) + fallback UI diam-diam | Rujukan pasien tidak terbaca di APM; pasien gagal verifikasi tetap lolos memilih poli sebagai "PASIEN RAWAT JALAN"; tombol uji coba muncul di layar pasien | Perbaiki ke `queryMultiRujukan`, hapus fallback pasien fiktif, tampilkan arahan ke loket admisi, dan hapus tombol uji coba dari `Kiosk.vue` | 2 hari | Lookup peserta & rujukan mengembalikan data asli atau error jelas; kiosk bebas tombol uji coba | `OPEN` |
| **HIGH-03** | Mapping HTTP Status Code Error BPJS Mengembalikan HTTP 201 Created | BPJS API Gateway | `ExternalIntegrationResponder.php:48`, `BpjsMedicalRecordController.php:147`, `ApiResponse.php:29` | Mengoper `(int) $bpjs->getError()['code']` langsung menjadi HTTP status code | Klien SIMRS menganggap error BPJS `201` (data tidak ditemukan) sebagai HTTP `201 Created` sukses | Petakan `metaData.code` BPJS (`201`/`202`/dll.) ke HTTP status `400`/`404`/`422`/`502` secara eksplisit | 1 hari | Error BPJS `201` menghasilkan HTTP `422`/`404` dengan `metaData.code` asli | `OPEN` |
| **HIGH-04** | Retry & Rekonsiliasi Gagal/Absen di BPJS MR Job & SATUSEHAT | BPJS MR / SATUSEHAT | `ProcessBpjsMedicalRecordJob.php:51`, `FhirClient.php`, `ConditionSubmissionService.php:42-49` | Job memanggil `$this->fail()` di attempt 1; SATUSEHAT tanpa try/catch `RuntimeException` & tanpa tabel log/retry | Pengiriman e-MR dan data SATUSEHAT hilang saat gangguan jaringan/429/5xx tanpa rekam jejak rekonsiliasi | Lempar exception/release pada job agar `$tries=3` bekerja, tambah `ShouldBeUnique`, buat tabel outbox/rekonsiliasi SATUSEHAT & tangkap `RuntimeException` | 3–4 hari | Simulasi 500/timeout memicu retry terjadwal & status tercatat di DB untuk rekonsiliasi | `OPEN` |
| **HIGH-05** | Stale Security Context (`timestamp`/`signature`) & Mismatch Config Tester Crypto | BPJS Core / Tester | `BaseBridgingV3.php:43`, `BridgingV3.php:9-15`, `BpjsTesterPageController.php:27-30` | `refreshSecurityContext()` hanya di `__construct()`; tester membaca `services.bpjs_vclaim` yang tidak ada | Signature BPJS kedaluwarsa pada multi-call; tester preview memakai kunci dummy hardcoded | Panggil `refreshSecurityContext()` di awal `exec()`/`setUpUrl()`; betulkan `services.bpjs_v3` di `BpjsTesterPageController` | 1 hari | Multi-call service selalu menghasilkan timestamp/signature segar; preview membaca config valid | `OPEN` |
| **HIGH-06** | Bug Terminologi & Profil FHIR pada Builder SATUSEHAT | SATUSEHAT FHIR | `AllergyIntoleranceSubmissionService.php:25`, `ConditionSubmissionService.php:30`, `MedicationRequestBuilder.php:82`, `DiagnosticReportBuilder.php:8-24`, `InvoiceBuilder.php:39`, `ImmunizationBuilder.php`, `CoverageBuilder.php` | Validasi & mapping profil SATUSEHAT FHIR R4 tidak lengkap | Payload FHIR ditolak server SATUSEHAT (400/422) atau memicu `TypeError` 500 | Perbaiki semua builder sesuai profil FHIR R4 Kemkes (`json()`, nullable guard, `v2-0074`, `route` SNOMED/Kemkes, `ICD-9-CM`, `LOINC`, `primarySource`, validasi `bpjs_org_id`) | 3–5 hari | Unit test memvalidasi struktur JSON setiap resource terhadap profil SATUSEHAT | `OPEN` |
| **HIGH-07** | Ketiadaan Queue Worker, Scheduler, Healthcheck Docker & Monitoring/Alerting | DevOps / Infra | `deploy/docker-compose.yml`, `deploy/Dockerfile`, `.env.example:39` | Setup container hanya fokus ke web PHP-FPM | Job e-MR menumpuk tanpa diproses; `simrs:sync-antrol` tidak jalan otomatis; downtime/kegagalan integrasi tidak terdeteksi | Tambah service `queue` & `scheduler` (Supervisor/container terpisah), Docker `HEALTHCHECK`, serta monitoring & alerting (Prometheus/Sentry/Uptime) | 2–3 hari | Container worker & cron aktif, healthcheck terverifikasi, alert uji terkirim | `OPEN` |
| **HIGH-08** | SQLite Single-Writer Lock Dipakai Bersama untuk Data + Session + Cache + Queue | Performance / DB | `.env.example:24,31,39,41`, `config/database.php:35-48`, `EnsureClientApiKey.php:167` | Default setup dev/VPS memakai SQLite tunggal | `SQLITE_BUSY` & degradasi parah saat 50–500 pengguna rumah sakit bersamaan | Gunakan MySQL/PostgreSQL untuk DB operasional & Redis untuk Cache/Session/RateLimit/Queue di produksi | 2–3 hari | Beban paralel tidak mengalami lock contention; `GatewayLog` ditulis async | `OPEN` |
| **HIGH-09** | Backup Offsite, Enkripsi Backup, Uji Restore & CI/CD Tidak Ada / `NOT VERIFIED` | DevOps / DRP | `deploy.sh:89-108`, root `.github` = `False` | Backup hanya tarball lokal saat deploy; belum ada pipeline CI | Kehilangan permanen data RS jika disk VPS rusak; kebocoran PHI jika tarball dicuri; kode bermasalah lolos tanpa CI | Otomatiskan backup terenkripsi offsite harian + jadwal uji restore bulanan + buat GitHub Actions CI (`test`, `audit`, `build`) | 2–3 hari | Restore test ke server uji berhasil dan terdokumentasi; CI berjalan di tiap PR | `OPEN` |
| **HIGH-10** | Inkonsistensi Konfigurasi `.env` / `export-hospital-zip.sh` & Unsafe Defaults | Config / Deployment | `scripts/export-hospital-zip.sh:64,81-112`, `.env.example:4,22,33` | Script export menulis nama var env lama (`BPJS_VCLAIM_*`) yang tidak dibaca kode | Paket zip RS gagal terhubung ke BPJS/SATUSEHAT secara default; risiko `APP_DEBUG=true` & `SESSION_ENCRYPT=false` | Sinkronkan seluruh `.env.example` & `export-hospital-zip.sh` dengan `config/*.php`; enforce `APP_DEBUG=false`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true` | 1 hari | Fresh install dari zip/example berhasil membaca seluruh env dan lulus config check | `OPEN` |
| **HIGH-11** | Sanctum API Token Tanpa Kedaluwarsa (`expiration => null`) & Password Lemah (`min:6`) | Security / Auth | `config/sanctum.php:50`, `ClientAuthController.php:32`, `AdminAuthController.php:29` | Konfigurasi default tidak diperketat | Token bocor berlaku selamanya; akun klien rentan brute-force/credential stuffing | Set `sanctum.expiration` (mis. rotasi berkala), gunakan `Password::min(10)->mixedCase()->numbers()->symbols()->uncompromised()`, hapus hardcode `$remember=true` | 1 hari | Token expired ditolak 401; registrasi dengan password lemah ditolak 422 | `OPEN` |
| **HIGH-12** | Ketiadaan Audit Trail Keamanan yang Komprehensif & Immutable | Security / Compliance | Seluruh `Web/*` controllers, `BpjsTesterPageController.php:105-141` | Hanya ada `gateway_logs` untuk API (yang bisa disuntik log simulasi) | Tidak dapat melacak siapa mengubah SEP, task antrean, langganan, API key, atau mengakses data pasien saat insiden/audit | Buat tabel `audit_logs` append-only untuk seluruh aksi kritikal + kunci endpoint `log-simulation` | 3 hari | Setiap login, mutasi RBAC/SEP/antrean/payment menghasilkan baris `audit_logs` dengan actor, IP, before/after | `OPEN` |
| **HIGH-13** | Hilangnya Header `Content-Security-Policy` (CSP) & CORS Permisif (`*`) | Security / Web & API | `SecurityHeadersMiddleware.php`, ketiadaan `config/cors.php` | Konfigurasi header/CORS default belum disesuaikan | Permukaan serangan XSS lebih luas dan API publik/APM dapat dipanggil lintas origin dari domain asing | Tambah `Content-Security-Policy` di `SecurityHeadersMiddleware` & terbitkan `config/cors.php` dengan allowlist origin ketat | 1 hari | Header CSP & CORS allowlist terverifikasi di respons HTTP web & API | `OPEN` |
| **HIGH-14** | Uji Beban (50–500 VU) & Uji Integrasi Live SATUSEHAT/BPJS Belum Dieksekusi | QA / Performance / Integration | Tidak ada environment staging & hasil load test (`NOT EXECUTED`) | Tidak tersedia cluster staging & kredensial sandbox aktif | Kapasitas aktual sistem & kompatibilitas payload live tidak terbukti | Sediakan staging dengan MySQL/Redis + kredensial sandbox, jalankan k6 LT-01..LT-05 & E2E sandbox | 3–5 hari | Laporan benchmark p50/p95/p99 & log UAT sandbox lulus SLO | `OPEN` |

---

## 3. Temuan MEDIUM (`MED-01` – `MED-10`)

| ID | Nama Temuan | Modul | Bukti Utama | Dampak | Rekomendasi | Effort | Acceptance Criteria | Retest |
|---|---|---|---|---|---|---|---|---|
| **MED-01** | Master Poli & Dokter Hardcoded Berbeda Antar Controller/Vue | Master Data / APM / Display | `ApmController.php:99-119`, `DisplayAntreanController.php:30-37`, `Poli/Panggil.vue:24-31`, `Admin/Sep/Index.vue` | Nama dokter tidak sinkron antara Kiosk dan Display TV (`ANA` beda dokter), berisiko pasien salah ruang | Tarik master poli & dokter dari satu tabel/service terpusat (`polikliniks` & `dokters` / sinkron `jadwalDokter` BPJS) | 2 hari | Kiosk, Display TV, Poli Panggil, & SEP memakai satu sumber data poli/dokter | `OPEN` |
| **MED-02** | Bug Cast `GatewayLog` & Filter Service Dashboard Rusak | Telemetry / Admin | `GatewayLog.php:30-31`, `EnsureClientApiKey.php:178-179`, `Admin/Dashboard/Index.vue:484-487` | Payload double-encoded, `response_summary` decode jadi `null`, dan filter service di UI selalu kosong | Hapus `json_encode` manual pada `request_payload`, simpan array terstruktur di `response_summary`, samakan nilai filter UI | 1 hari | Filter log di Admin Dashboard menampilkan hasil akurat sesuai service | `OPEN` |
| **MED-03** | Blocking 60s HTTP Timeout, N+1 Query Dashboard & Unpaginated Tables | Performance | `BaseBridgingV3.php:47`, `AdminDashboardController.php:93,118`, `AdminClientController.php:51,104` | Worker FPM cepat habis saat upstream lambat; dashboard lambat seiring bertambahnya log & klien | Set `connect_timeout=5s`, `timeout=15s`; ganti loop `N+1` dengan `GROUP BY`; aktifkan pagination & cache `display-state` | 2 hari | Dashboard tetap <500ms pada 100k log; tidak ada query dalam loop | `OPEN` |
| **MED-04** | UX Frontend: Silent Error Swallowing, Quota `localStorage`, & Broken Live Tester Auth | UX / Frontend | `Display/Antrean.vue:90-112`, `Admin/Sep/Index.vue:99-113`, `Bpjs/Tester.vue:600-609,718-739`, `AdminLayout.vue:85-98` | TV/SEP diam saat error; Tester Studio gagal `401` di produksi saat hit `/api/v1/*` tanpa Bearer; menu MR/SATUSEHAT hilang di sidebar | Tambah banner error/offline + tombol retry; tambah Bearer token / stateful guard sesuai desain; sinkronkan kuota dari server; lengkapi sidebar | 2 hari | Seluruh halaman menampilkan error state jelas dan seluruh menu admin dapat diakses | `OPEN` |
| **MED-05** | Validasi Kurang Ketat: `days` Admin, Path Segment BPJS, & URL `SiteSetting` | Input Validation | `AdminClientController.php:149`, `AdminPaymentProofController.php:89`, `BaseBridgingV3.php:73`, `AdminPricingSettingController.php:68,83` | `days` negatif bisa memundurkan langganan; null-pointer jika user proof dihapus; `../` pada URL BPJS; skema `javascript:` pada banner/QRIS | Validasi `days` `integer|min:1|max:3650`, guard `$user` null, sanitasi path segmen BPJS, validasi URL `http/https` atau path relatif aman | 1 hari | Input negatif/malformed/skema ilegal ditolak dengan `422` | `OPEN` |
| **MED-06** | Celah DB: Missing Indexes, Orphan Files/Sessions, Non-Idempotent Migration, `User::$fillable` | Database | `sessions`, `satusehat_tokens`, `2026_10_30_200000_adjust_existing_gateway_logs_to_wib.php`, `AdminClientController.php:183`, `User.php:19` | File bukti bayar tertinggal saat user dihapus; migrasi WIB geser +7h bila diulang; risiko mass assignment `subscription_ends_at` | Tambah FK/index yang hilang, hapus file bukti saat hapus user, keluarkan `subscription_ends_at` dari `$fillable`, perbaiki idempotensi migrasi | 1.5 hari | Tidak ada orphan file/row dan `subscription_ends_at` tidak bisa di-fill massal | `OPEN` |
| **MED-07** | Brute-Force Cache Reset Non-Atomik & `/client/*` Tanpa Cek Status | Security | `EnsureClientApiKey.php:40-42`, `routes/web.php:45-55`, `BpjsTesterPageController.php:133` | Penyerang dapat menjaga counter tetap aktif atau memakai `Cache::put` non-atomik | Gunakan `RateLimiter::hit` / `Cache::add` + `Cache::increment`; tambah cek status aktif user pada `/client/*` | 1 hari | Window brute-force fixed/sliding akurat tanpa reset TTL per request | `OPEN` |
| **MED-08** | Cakupan Automated Test Masih Punya Blind Spot (0 Test Antrol Monitor, 0 Negative RBAC Poli/APM/SEP, 0 E2E) | QA / Testing | `tests/` (37 files) | Regresi pada RBAC, alur frontend Vue, dan sync Antrol tidak terdeteksi | Tambah suite test RBAC negatif, test `AdminAntrolMonitorController`, test `simrs:sync-antrol` berdata, dan Playwright E2E | 3 hari | Coverage test mencakup seluruh endpoint kritis & skenario gagal | `OPEN` |
| **MED-09** | Aksesibilitas (WCAG AA) & Print Layout Belum Memadai | UX / Accessibility | Semua halaman `resources/js/Pages/*.vue` | Hilangnya `aria-*`, `role="dialog"`, focus trap, `<label for>`, penggunaan `alert()`/`confirm()`, info lantai print karcis kontradiktif | Terapkan modal aksesibel, label form, notifikasi toast, serta seragamkan template cetak karcis/SEP | 2–3 hari | Audit aksesibilitas & keyboard navigation lulus tanpa blocker WCAG AA | `OPEN` |
| **MED-10** | Metadata EXIF Upload Bukti Bayar, MIME DB Trust & `CURLOPT_FOLLOWLOCATION` Tanpa Protokol | Security | `ClientPaymentProofController.php`, `PaymentProofImageController.php:27`, `SatuSehat\Http\HttpClient.php:19` | Kebocoran metadata lokasi/perangkat pada gambar; redirect cURL tidak dibatasi ke HTTPS | Re-encode gambar upload (hapus EXIF), baca MIME dari file disk, batasi `CURLOPT_PROTOCOLS => CURLPROTO_HTTPS` | 1 hari | Gambar tersimpan bersih dari EXIF & cURL hanya izinkan HTTP/HTTPS | `OPEN` |

---

## 4. Temuan LOW (`LOW-01` – `LOW-05`)

| ID | Nama Temuan | Modul | Bukti Utama | Dampak | Rekomendasi | Effort | Acceptance Criteria | Retest |
|---|---|---|---|---|---|---|---|---|
| **LOW-01** | 146 Pelanggaran Gaya Kode (`vendor/bin/pint --test` Exit Code 1) | Code Quality | `php vendor/bin/pint --test` (255 files, 146 issues) | Inkonsistensi formatting & unused imports | Jalankan `vendor/bin/pint` dan masukkan ke CI | 0.5 hari | `vendor/bin/pint --test` exit code `0` | `OPEN` |
| **LOW-02** | Dead / Unused Code & Legacy Stubs | Code Hygiene | `SatuSehatFacade`, `EncounterBuilder`, `findPatientByNik()`, `FhirClient::get()/put()`, `BaseAntrianBridging`, `riwayatSep()`, `BpjsTesterCatalog` `$curatedMedRecItems` | Membingungkan developer & rawan dipakai keliru | Bersihkan dead code atau aktifkan komponen baru menggantikan legacy | 1 hari | Tidak ada class/method duplikat tak terpakai | `OPEN` |
| **LOW-03** | Link `target="_blank"` Tanpa `rel="noopener noreferrer"` | Frontend Security | `AdminLayout.vue:125`, `Client/Dashboard.vue`, `Admin/Clients/Index.vue`, `Bpjs/Tester.vue`, `Poli/Panggil.vue`, `Admin/Antrol/Monitor.vue` | Minor reverse-tabnabbing pada browser lama | Tambahkan `rel="noopener noreferrer"` di semua `target="_blank"` | 0.5 hari | Grep `target="_blank"` tanpa `noopener` = 0 | `OPEN` |
| **LOW-04** | Bundle JS > 500 kB (`681.60 kB`) & Warning Font Satoshi saat Build | Performance / Assets | `npm run build` (`app-Dg3rScsB.js = 681.60 kB`, 4 warning `/fonts/satoshi/Satoshi-*.woff2`) | Waktu muat awal lebih lambat di koneksi RS terbatas | Aktifkan dynamic import / `manualChunks` Vite & perbaiki path aset font | 0.5 hari | Build tanpa warning chunk >500kB atau unresolved font | `OPEN` |
| **LOW-05** | Inkonsistensi Dokumentasi (`simrs:sync-bpjs` vs `simrs:sync-antrol`, Env Vars) | Documentation | `README.md:102,171-186`, `docs/satusehat.md:50-62` | Kesalahan onboarding tim IT rumah sakit | Sinkronkan README & `docs/` dengan command dan variabel `.env` aktual | 0.5 hari | Seluruh contoh command & env di dokumentasi valid saat diuji | `OPEN` |
