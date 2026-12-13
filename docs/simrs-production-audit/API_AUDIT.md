# API AUDIT — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Scope:** Seluruh 84 route API + controller terkait di `app/Http/Controllers/Api/`, `app/Http/Requests/`, `app/Http/Middleware/`, dan `app/Support/Api/`.

---

## 1. Autentikasi & Otorisasi API

1. **`/api/v1/*` (`EnsureClientApiKey`):**
   - Mendukung `Authorization: Bearer <token>` dan `X-API-KEY: <token>` via Sanctum `PersonalAccessToken::findToken()`.
   - **TEMUAN KRITIS (`CRIT-11`):** `EnsureClientApiKey.php:31-33` membypass autentikasi saat `app()->runningUnitTests() && !$rawToken`. Akibatnya, sebagian besar Feature test API berjalan tanpa token autentikasi dan tidak membuktikan penolakan `401` di produksi.
   - **TEMUAN HIGH (`HIGH-11`):** `config/sanctum.php:50` menyetel `expiration => null`; API key tidak pernah kedaluwarsa secara otomatis.
   - **TEMUAN MEDIUM (`MED-07`):** Brute-force throttle invalid token (`EnsureClientApiKey.php:39-56`) memakai `Cache::get` + `Cache::put` non-atomik dan tidak aktif saat unit test.
2. **`/api/apm-api/*` (`routes/api.php:169-177`):**
   - **TEMUAN KRITIS (`CRIT-02`):** Seluruh 7 endpoint (`search-peserta`, `jadwal-hari-ini`, `check-in`, `daftar-mandiri`, `update-task`, `status-antrean`, `display-state`) **sama sekali tidak memakai middleware autentikasi** — hanya `throttle:120,1`. Siapa pun dari internet (atau jaringan lokal) dapat membaca daftar pasien hari ini, melakukan query NIK/kartu peserta BPJS, mendaftarkan pasien fiktif, atau mengubah Task ID 1–7 pasien riil.
3. **Otorisasi Granular (RBAC di API):**
   - Spatie `permissions` di-seed (`vclaim.create`, `antrean-rs.edit`, `apotek.view`, dll.), tetapi **tidak ada satu pun route API yang memeriksa role/permission**. Setiap client dengan API Key trial gratis dapat memanggil semua endpoint VClaim, BPJS Medical Record `insert`/`dispatch`, maupun SATUSEHAT `send`.
4. **Dormant Dangerous Controllers (`CRIT-07`):**
   - `app/Http/Controllers/Api/AuthController.php:27` dan `UserManagementController.php` tidak di-route, tetapi berisi eskalasi hak akses ke `superadmin` dan manajemen user tanpa cek role.

---

## 2. Validasi Request & Sanitasi Input

- **Cakupan FormRequest:**
  - Endpoint BPJS VClaim, Referensi, Rujukan, Sukon, Medical Record, dan 15 endpoint SATUSEHAT memakai class `FormRequest` khusus (`app/Http/Requests/Bpjs/**` & `SatuSehat/**`).
  - `ApmController` memakai `$request->validate(...)` inline (L154, L249, L362) atau pengecekan manual (`searchPeserta` L27-35).
  - **Celah Validasi:**
    1. `ApmController::searchPeserta`, `AdminSepController::search`, dan `BaseBridgingV3::setUpUrl` tidak memvalidasi/menyaring karakter path traversal/query (`../`, `?`, `#`) pada parameter path BPJS (`no_sep`, `nomor`, `kodebooking`).
    2. `ApmController::daftarMandiri` tidak mewajibkan `nik`/`nomorkartu`/`nohp` ketika `jenispasien === 'JKN'` (`nullable` semua di L256-259!), lalu mengirim string kosong `''` atau nomor dummy `'08123456789'` / `'000001'` ke BPJS Antrol (L316-322).
    3. `SendMedicationRequestRequest.php:22` membuat `requester` nullable padahal wajib di profil SATUSEHAT.

---

## 3. Struktur Response, HTTP Status Code & Error Handling

1. **Inkonsistensi Format Response:**
   - `/api/v1/bpjs/*` & `/api/v1/satu-sehat/*`: Memakai `ApiResponse` (`metaData.code`, `metaData.message`, `response`).
   - `/api/v1/apm/*` & `/api/apm-api/*`: Memakai format berbeda (`success`, `message`, `data` / `raw_error`).
   - `/api/v1/antrol/*`: Stub `AntreanRsController` mengembalikan `success`, `message`, `data: []`.
2. **Bug HTTP Status Code pada Error BPJS (`HIGH-03`):**
   - `ExternalIntegrationResponder.php:48` & `BpjsMedicalRecordController.php:147` mengoper `(int) $bpjs->getError()['code']` sebagai HTTP status code `ApiResponse::error()`.
   - Jika BPJS mengembalikan `metaData.code = "201"` (kode standar BPJS untuk data tidak ditemukan / parameter tidak valid), **API Gateway mengembalikan HTTP `201 Created`** pada respons error! Jika `code` bernilai non-numerik (cast `0`) atau di luar `100..599`, Symfony `Response` akan melempar `InvalidArgumentException`.
3. **Silent Exception Swallowing & Unhandled `RuntimeException`:**
   - `ApmController`, `PoliPanggilController`, dan `AdminAntrolMonitorController` membungkus panggilan BPJS dengan `catch (Throwable) {}` tanpa logging maupun antrean retry.
   - `App\SatuSehat\Http\HttpClient` melempar `RuntimeException` saat cURL gagal/timeout, namun 14 `SubmissionService` SATUSEHAT hanya menangkap `HttpException` sehingga timeout SATUSEHAT menghasilkan **HTTP 500 unhandled exception** (dan bisa membocorkan stack trace jika `APP_DEBUG=true`).
4. **Live Tester Auth Mismatch (`MED-04`):**
   - `Bpjs/Tester.vue:718-739` dan `Bpjs/MedicalRecord.vue:340,358` memanggil `/api/v1/*` via `axios` tanpa `Authorization: Bearer` header, padahal grup `api` di `bootstrap/app.php:31-33` tidak memakai `EnsureFrontendRequestsAreStateful` (session auth tidak aktif di `/api/v1/*`).

---

## 4. Rate Limiting, Versioning & Idempotency

| Aspek | Kondisi Aktual | Evaluasi |
|---|---|---|
| **Rate Limiting** | `throttle:api` (120 req/menit per client ID atau IP di `AppServiceProvider.php:50-64`); `/api/apm-api/*` memakai `throttle:120,1` per IP (`routes/api.php:169`). | **Baik** untuk `/api/v1/*`; **Rentan** di `/api/apm-api/*` karena tidak ada auth per klien dan berbagi IP rumah sakit bisa memblokir semua kiosk/display. |
| **API Versioning** | Prefix `/api/v1/*` digunakan untuk gateway & simulasi, tetapi `/api/apm-api/*` tidak memiliki versi dan duplikat dengan `/api/v1/apm/*`. | Perlu konsolidasi dan autentikasi mesin/perangkat untuk kiosk. |
| **Idempotency** | **Hanya** `SimulationController` yang menerapkan `request_id` + SHA-256 `request_hash` + `DB::transaction` lock. | **CRITICAL/HIGH:** Endpoint produksi (`insertSep`, `daftarMandiri`, `checkIn`, `rekam-medis/insert`, `rekam-medis/dispatch`, dan seluruh 15 endpoint SATUSEHAT) **tidak memiliki idempotency key** maupun proteksi double-submit! |
| **CORS** | `config/cors.php` tidak ada -> default Laravel `allowed_origins => ['*']` untuk `api/*`. | Terlalu permisif, terutama bagi `/api/apm-api/*` yang terbuka tanpa autentikasi. |
