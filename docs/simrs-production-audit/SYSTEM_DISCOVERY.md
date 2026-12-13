# SYSTEM DISCOVERY — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Repositori / Workspace:** `c:\Users\LENOVO\SIMRS`  
**Nama Sistem Aktual:** SIMRS Gateway & Simulator BPJS / SATUSEHAT ("HAURA MEDICAL" / `simrs-api`)  
**Versi Aplikasi:** Mengacu pada `app/Support/SystemVersion.php` (`SystemVersion::CURRENT_VERSION`)  

---

## 1. Ringkasan Eksekutif Discovery (Temuan Kritis Awal)

Berdasarkan pemeriksaan langsung terhadap seluruh struktur direktori, migrasi database (`17` file), model (`8` model), route (`132` route), controller, service, dan frontend Vue, aplikasi ini **BUKAN Sistem Informasi Manajemen Rumah Sakit (SIMRS) klinis-keuangan penuh**.

Aplikasi ini adalah **Bridging Gateway API, Simulator Pengujian BPJS/SATUSEHAT, Anjungan Pendaftaran Mandiri (APM) Kiosk, Display TV Antrean, Layar Panggil Poli, dan Portal SaaS Klien** (disertai opsi `STANDALONE_MODE` untuk on-premise).

**Seluruh modul inti operasional rumah sakit berikut TIDAK TERSEDIA di repositori:**
- Master Data Rumah Sakit (Pasien, Dokter, Perawat, Poli, Kamar/Bed, Tindakan, Tarif, Obat, Supplier, Penjamin/Asuransi, Perusahaan, ICD-10/ICD-9-CM lokal).
- Rekam Medis Elektronik (RME) internal (Anamnesis, Pemeriksaan Fisik, Tanda Vital, SOAP, Resep Elektronik, Resume Medis, Tanda Tangan Elektronik, Penguncian & Addendum RME).
- Pelayanan Rawat Jalan Klinis, Rawat Inap (Admission, Bed Management, Mutasi Kamar, Discharge), dan IGD/Emergency (Triage, Observasi).
- Farmasi & Inventory Obat (PO, Penerimaan, Batch/Expired, Stok Masuk/Keluar, FEFO/FIFO, Dispensing, Retur, Stok Opname).
- Kasir & Billing Pasien (Tagihan Terkonsolidasi, Diskon, Deposit, Pembayaran, Refund, Void, Invoice).
- Akuntansi & Keuangan (Chart of Accounts, Jurnal Umum/Otomatis, Buku Besar, Piutang/Hutang, Neraca, Laba Rugi, Arus Kas, Closing Period).

*(Catatan: `app/Http/Controllers/Api/ApotekController.php` dan `VClaimController.php` hanya berupa stub kosong 17 baris yang tidak terdaftar di `routes/api.php`.)*

---

## 2. Technology Stack

| Komponen | Teknologi Aktual | Sumber / Bukti |
|---|---|---|
| **Backend Framework** | Laravel Framework `^12.0` (terpasang `v12.54.1`) | `composer.json:14`, `composer.lock` |
| **Bahasa & Runtime** | PHP `^8.2` (lokal CLI: `PHP 8.2.12`, Dockerfile: `serversideup/php:8.4-fpm-nginx`) | `composer.json:12`, `php -v`, `deploy/Dockerfile:1` |
| **Frontend Framework** | Vue `^3.5.30` + Inertia.js (`inertiajs/inertia-laravel ^2.0`, `@inertiajs/vue3 ^2.3.18`) | `composer.json:13`, `package.json:18,21` |
| **CSS & Build Tool** | Tailwind CSS `^4.0.0` (`@tailwindcss/vite`), Vite `^7.0.7` (terpasang `7.3.1`), Axios `^1.11.0` | `package.json:10-15`, `npm run build` |
| **Database Engine** | SQLite (default di `.env`, `.env.example`, `deploy.sh`, `phpunit.xml`: `:memory:`); driver MySQL/MariaDB/PgSQL/SQLSRV tersedia di `config/database.php` | `.env.example:24`, `config/database.php:20,35-48` |
| **Cache** | Database (`CACHE_STORE=database` -> tabel `cache` & `cache_locks`); `array` saat testing | `.env.example:41`, `phpunit.xml:25` |
| **Queue System** | Database (`QUEUE_CONNECTION=database` -> tabel `jobs` & `failed_jobs`); `sync` saat testing; **tidak ada worker di `deploy/docker-compose.yml`** | `.env.example:39`, `deploy/docker-compose.yml` |
| **Session Management** | Database (`SESSION_DRIVER=database`, `lifetime=1440`, `encrypt=false` default di `.env.example`, `true` di `deploy.sh`) | `.env.example:31-33`, `config/session.php:21-50` |
| **Authentication** | Session Guard `web` (Web/Inertia) + Laravel Sanctum `^4.3` (Bearer / `X-API-KEY` via `PersonalAccessToken::findToken`) | `config/auth.php`, `app/Http/Middleware/EnsureClientApiKey.php:18-28,150-158` |
| **Authorization** | Spatie Laravel Permission `^7.2` (`RoleMiddleware`, `PermissionMiddleware`, `RoleOrPermissionMiddleware`) | `composer.json:18`, `bootstrap/app.php:36-38` |
| **API Architecture** | REST JSON API (`/api/v1/*`, `/api/v1/simulasi/*`, `/api/apm-api/*`) + Inertia Web Routes | `routes/api.php`, `routes/web.php` |
| **Kompresi & Kripto** | `nullpunkt/lz-string-php ^1.3`, PHP OpenSSL `AES-256-CBC`, `hash_hmac('sha256')`, `gzcompress()` | `composer.json:17`, `BaseBridgingV3.php`, `EncodeBpjsMedicalRecordPayloadService.php` |
| **Realtime Communication** | **Tidak tersedia** (tidak ada WebSocket/Reverb/Pusher; Display TV & APM memakai polling HTTP `/api/apm-api/display-state`) | `.env.example:37` (`BROADCAST_CONNECTION=log`), `Display/Antrean.vue` |
| **File Storage** | Local private disk (`storage/app/private/payment_proofs`) untuk bukti transfer; public disk (`storage/app/public`) | `config/filesystems.php:33-48`, `app/Models/PaymentProof.php:11-12` |
| **Deployment Architecture** | Docker single container (`serversideup/php:8.4-fpm-nginx`) di `127.0.0.1:8090:8080` di balik Nginx + Cloudflare (`deploy.sh`) | `deploy/Dockerfile`, `deploy/docker-compose.yml`, `deploy.sh` |
| **Third-Party Services** | BPJS Kesehatan (VClaim, Antrean RS, e-Rekam Medis), Kemenkes SATUSEHAT (OAuth2 + FHIR R4), GitHub API (cek versi di `AdminVersionController`) | `config/services.php`, `config/satusehat.php`, `AdminVersionController.php:36` |

---

## 3. Struktur Folder & Batas Modul (`app/`, `resources/`, `database/`, `routes/`)

Inventarisasi jumlah file aktual di workspace:
- `app/` (**175 files**):
  - `Console/` (2): `SeedSampleGatewayLogs.php`, `SyncLocalSimrsToBpjsCommand.php`
  - `Helpers/` (1): `ApiResponse.php` (dimuat via `composer.json` `autoload-dev.files` — catatan: ada di `autoload-dev` atau dicek di bawah)
  - `Http/` (100): `Controllers/Api/**` (30 files), `Controllers/Web/**` (19 files), `Middleware/**` (5 files), `Requests/**` (45 files), `Controller.php` (1)
  - `Jobs/` (1): `ProcessBpjsMedicalRecordJob.php`
  - `Models/` (8): `Antrean`, `BpjsMedicalRecordJob`, `BpjsMedicalRecordPayload`, `GatewayLog`, `PaymentProof`, `SatuSehatToken`, `SiteSetting`, `User`
  - `Providers/` (1): `AppServiceProvider.php`
  - `SatuSehat/` (28): `SatuSehatServiceProvider`, `SatuSehatManager`, `SatuSehatFacade`, `Auth/OAuth2Client`, `Contracts/*` (2), `Http/*` (3), `Support/*` (3), `FHIR/*` (16 builders)
  - `Services/` (26): `Antrian/*` (2), `Bpjs/*` (2 + `MedicalRecord/*` 5), `SatuSehat/*` (16 submission/oauth services + `FHIR/Encounter.php`)
  - `Support/` (8): `PostmanCollectionBuilder`, `SystemVersion`, `Api/ExternalIntegrationResponder`, `Bpjs/*` (4), `SatuSehat/SatuSehatTesterCatalog`
- `bootstrap/` (5 files): `app.php`, `providers.php`, `cache/*`
- `config/` (14 files)
- `database/` (22 files): `migrations/` (17), `seeders/` (2), `factories/` (1), `database.sqlite`, `.gitignore`
- `deploy/` (3 files): `Dockerfile`, `docker-compose.yml`, `deploy.env.example`
- `docs/` (7 files): termasuk `postman/`, `ALIRAN_DATA_TASK_ID_ANTROL.md`, `api-documentation.md`, `architecture-blueprint.md`, `bpjs-medical-record-database-design.md`, `release-notes-admin-tester.md`, `satusehat.md`
- `resources/` (33 files): `js/Pages/*` (18 halaman Vue), `js/Layouts/AdminLayout.vue`, `bpjs-catalog-source/` (8 file sumber katalog), `views/` (2), `css/` (1), `images/` (1), `og/` (1)
- `routes/` (3 files): `api.php`, `web.php`, `console.php`
- `scripts/` (1 file): `export-hospital-zip.sh`
- `tests/` (40 files): `Feature/Api/*` (17 + 2 Concerns), `Feature/Web/*` (14), `Feature/*` (3), `Unit/*` (3), `TestCase.php` (1)

### Temuan Khusus pada `composer.json` & `autoload-dev`
- `composer.json:40-42` meletakkan `"files": ["app/Helpers/ApiResponse.php"]` di bawah `"autoload-dev"` (bukan `"autoload"`), namun `ApiResponse` berada di namespace `App\Helpers\ApiResponse` sehingga ter-autoload PSR-4 oleh `"App\\": "app/"`.

---

## 4. Middleware, Background Jobs, & Scheduled Tasks

### Middleware (`bootstrap/app.php` & `app/Http/Middleware/`)
1. `HandleInertiaRequests` (web) — share `auth.user`, `flash` (`success`, `error`), dan `site_settings` (`SiteSetting::allFormatted()`).
2. `SecurityHeadersMiddleware` (web & api) — menyetel `X-Content-Type-Options`, `X-Frame-Options`, `X-XSS-Protection`, `Referrer-Policy`, `Permissions-Policy`, `X-Permitted-Cross-Domain-Policies`, dan `Strict-Transport-Security` (jika `isSecure()`). **Tidak menyetel `Content-Security-Policy`.**
3. `EnsureClientApiKey` (`client.api`) — validasi Sanctum Bearer / `X-API-KEY`, hitung kuota harian via Cache, tulis `GatewayLog`, bypass autentikasi jika `app()->runningUnitTests() && !$rawToken`.
4. `EnsureActiveSubscription` (`subscribed`) — memeriksa `STANDALONE_MODE` (`config('app.standalone')`), blokir langganan kedaluwarsa, dan mengizinkan role `superadmin`, `demo`, `client`, atau langganan aktif.
5. `SimulationResponse` — membungkus response `/api/v1/simulasi/*` dengan header `X-Gateway-Mode: mock-simulation` dan normalisasi error ke format `metaData`/`response`.
6. Spatie aliases: `role`, `permission`, `role_or_permission`.

### Background Jobs & Console Commands
- **Job (`app/Jobs/ProcessBpjsMedicalRecordJob.php`)**: Dispatch asinkron pengiriman `dataMR` ke BPJS e-Rekam Medis. Memiliki bug gagal retry pada percobaan pertama (`$this->fail(...)` di line 51).
- **Console Commands (`app/Console/Commands/` & `routes/console.php`)**:
  - `simrs:sync-antrol` (`SyncLocalSimrsToBpjsCommand.php`) — memiliki **bug fatal runtime** saat memanggil `AntrianBridgingService::updateWaktuAntrean(...)` tanpa `->exec()` dan argumen `jenispasien:` tidak valid.
  - `simrs:seed-logs` (`SeedSampleGatewayLogs.php`) — seeder dummy log dashboard.
  - `subscription:extend`, `subscription:create` (`routes/console.php:10-48`).
- **Scheduled Tasks:** Tidak ada jadwal cron/Laravel Scheduler (`Schedule::`) yang terdefinisi di `routes/console.php` maupun `bootstrap/app.php`.

---

## 5. Audit Konfigurasi Environment (`.env` vs `.env.example` vs `config/*.php`)

*Pemeriksaan `.env` dilakukan secara read-only hanya pada nama key dan status terisi/kosong (`<SET>` / `<EMPTY>`); tidak ada nilai rahasia yang dibaca atau ditampilkan.*

| Variabel | Status di `.env` Lokal | Catatan & Risiko |
|---|---|---|
| `APP_ENV` | `<SET>` (`local` di `.env.example`) | Produksi wajib `production`. |
| `APP_DEBUG` | `<SET>` (`true` di `.env.example`) | Berbahaya jika `true` di produksi (exposure stack trace/env). |
| `LOG_LEVEL` | `<SET>` (`debug` di `.env.example`) | `debug` bersama `BaseBridgingV3::writeLog()` mencatat PII pasien ke file log. |
| `SESSION_ENCRYPT` | `<SET>` (`false` di `.env.example`) | Session payload berisi `new_api_key` tersimpan plaintext jika `false`. |
| `SESSION_SECURE_COOKIE` | Tidak ada di `.env.example` | Hanya diset `true` oleh `deploy.sh` saat inisialisasi awal; tidak ada di `config` default. |
| `DB_CONNECTION` | `<SET>` (`sqlite`) | SQLite dipakai bersamaan untuk DB, Cache, Session, Queue, dan `gateway_logs`. |
| `STANDALONE_MODE` | Tidak ada di `.env` maupun `.env.example` | Hanya disebut di `config/app.php:130` & `scripts/export-hospital-zip.sh:61`. |
| `SATUSEHAT_DEV_CLIENT_ID/SECRET/ORG_ID` | `<EMPTY>` di `.env` & `.env.example` | Dibaca oleh `config/satusehat.php` (Stack A). |
| `SATUSEHAT_AUTH_DEV`, `SATUSEHAT_CLIENTID_DEV`, `SATUSEHAT_ORGID_DEV` | **Tidak ada** di `.env` & `.env.example` | Dibaca oleh `config/services.php:66-80` -> **`TokenController` & `EncounterSubmissionService` gagal!** |
| `BPJS_VCLAIM_*`, `SATUSEHAT_CLIENT_ID` | Hanya ada di `scripts/export-hospital-zip.sh` | Tidak dibaca oleh `config/services.php` maupun `config/satusehat.php` (paket export RS rusak out-of-the-box!). |
| `TRUSTED_PROXIES` | `<EMPTY>` di `.env` | Wajib dikonfigurasi jika di balik reverse proxy (Nginx/Cloudflare). |
