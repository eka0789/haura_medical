# SECURITY & PRIVACY AUDIT — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Standar Acuan:** OWASP Top 10 (2021), UU No. 27 Tahun 2022 (UU PDP), PMK No. 24 Tahun 2022 tentang Rekam Medis, PP No. 71 Tahun 2019 (PSTE).

---

## 1. Ringkasan Risiko Keamanan Tertinggi

Terdapat **7 temuan CRITICAL keamanan & privasi** yang langsung melanggar kontrol akses dasar, kerahasiaan data kesehatan pasien, keamanan transport, dan keamanan rantai pasok dependensi:
1. **`CRIT-02` — Endpoint Operasional Poli & APM Kiosk Tanpa Autentikasi** (`routes/web.php:24-26`, `routes/api.php:169-177`).
2. **`CRIT-03` — Broken RBAC pada `/admin/antrol-monitor` & `/admin/sep` + `/demo-login` Tanpa Pembatasan Lingkungan** (`routes/web.php:136-141`, `AdminAuthController.php:79-98`).
3. **`CRIT-04` — SSL/TLS Verification Dinonaktifkan (`'verify' => false`) pada Traffic BPJS** (`BaseBridgingV3.php:46`).
4. **`CRIT-05` — Pencatatan PHI/PII Pasien & Token dalam Plaintext** (`BaseBridgingV3.php:119-124,247-255`, `EnsureClientApiKey.php:178-179`, `bpjs_medical_record_payloads`, `antreans`, `satusehat_tokens`).
5. **`CRIT-07` — Dormant Privilege Escalation ke `superadmin` & Broken Auth di `Api\AuthController` / `UserManagementController`** (`AuthController.php:27`, `UserManagementController.php:10-67`).
6. **`CRIT-09` — 102 Advisories Composer (`CVE-2026-114509` Critical Laravel Token Guard Bypass) & 15 Advisories NPM**.
7. **`CRIT-11` — Test Keamanan Aktif Gagal (`CyberSecurityAuditTest` exit code 1) & Auth Bypass Unit-Test di Middleware**.

---

## 2. Audit Autentikasi & Manajemen Sesi

| Kontrol | Kondisi Aktual | Lokasi Bukti | Status |
|---|---|---|---|
| **Password Hashing** | `User::$casts['password' => 'hashed']` + `bcrypt()` (`BCRYPT_ROUNDS=12` di `.env.example`). | `User.php:33`, `.env.example:17` | **PASS** |
| **Kebijakan Password** | `ClientAuthController.php:11` mengimpor `Rules\Password` namun `line 32` hanya memakai `min:6` tanpa kompleksitas/konfirmasi. `Api\AuthController.php:18` & `UserManagementController.php:27` juga `min:6`. | `ClientAuthController.php:32` | **FAIL (`HIGH-11`)** |
| **Akun Default & Demo Login** | `RolePermissionSeeder.php:80-98` seed `admin@simrs.local` dan `demo@simrs.local` dengan `'password'`. `POST /demo-login` (`AdminAuthController.php:79-98`) otomatis membuat/login akun `demo` tanpa memeriksa `!app()->isProduction()`. | `AdminAuthController.php:79-98` | **FAIL (`CRIT-03`)** |
| **Session Flags** | `http_only => true`, `same_site => 'lax'`. Namun `SESSION_ENCRYPT=false` di `.env.example:33` (`SESSION_SECURE_COOKIE` tidak diset di `.env.example`), dan `AdminAuthController.php:29` hardcode `$remember = true`. | `config/session.php:50,172`, `AdminAuthController.php:29` | **FAIL (`HIGH-10`, `HIGH-11`)** |
| **Sanctum Token Lifecycle** | `config/sanctum.php:50` menyetel `expiration => null` (API key tidak pernah kedaluwarsa). Logout web (`AdminAuthController::destroy`) tidak mencabut token API. | `config/sanctum.php:50` | **FAIL (`HIGH-11`)** |
| **Brute-Force Protection** | Rate limiter `login` (5/min per email+IP), `register` (5/10min per IP), `demo` (5/min per IP). Pada API (`EnsureClientApiKey.php:39-56`), blokir IP >25 gagal menggunakan `Cache::get` + `Cache::put` non-atomik yang mereset window TTL. | `AppServiceProvider.php:27-45`, `EnsureClientApiKey.php:39-56` | **PARSIAL (`MED-07`)** |

---

## 3. Matriks Otorisasi & RBAC (Privilege Escalation & IDOR)

| Endpoint / Route | Kontrol Aktual | Siapa yang Seharusnya Boleh | Siapa yang Bisa Mengakses Saat Ini | Risiko |
|---|---|---|---|---|
| `GET/POST /poli/panggil*` | Hanya middleware `web` | Dokter / Perawat Poli | **Siapa saja di internet (Guest)** | **CRITICAL (`CRIT-02`)** |
| `GET/POST /api/apm-api/*` | Hanya `throttle:120,1` | Perangkat Kiosk Terotorisasi | **Siapa saja di internet (Guest)** | **CRITICAL (`CRIT-02`)** |
| `GET/POST /admin/antrol-monitor*` | `auth, subscribed` (tanpa `role:superadmin`) | Petugas Antrean / Admin RS | **Guest via `/demo-login` & Client Trial** | **CRITICAL (`CRIT-03`)** |
| `GET/POST /admin/sep*` | `auth, subscribed` (tanpa `role:superadmin`) | Petugas Admisi / BPJS RS | **Guest via `/demo-login` & Client Trial** (bisa menimpa `nomor_sep` `Antrean` lain -> IDOR) | **CRITICAL (`CRIT-03`)** |
| `POST /admin/bpjs-tester/*-preview` & `log-simulation` | `auth, subscribed` | Admin / Developer terotorisasi | **Guest via `/demo-login` & Client Trial** (pakai key server default & injeksi log `gateway_logs`) | **MEDIUM (`HIGH-12`, `MED-04`)** |
| `GET/POST /client/*` | `auth` (tanpa `subscribed`) | Client aktif | Semua user terautentikasi termasuk `demo` & expired client | **MEDIUM (`MED-07`)** |
| `GET /payment-proofs/{id}/image` | `superadmin` atau pemilik (`404` jika bukan) | Pemilik atau Superadmin | Pemilik atau Superadmin | **PASS** |
| `/admin/clients*`, `/admin/dashboard`, `/admin/pricing`, `/admin/payment-proofs*` | `auth, subscribed, role:superadmin` + cek di controller | Superadmin | Superadmin | **PASS** |

---

## 4. Audit Kerentanan Aplikasi (OWASP Top 10)

- **Injection (SQLi / Command Injection):** Tidak ditemukan `DB::raw` berbahaya atau `whereRaw` dengan interpolasi variabel; hanya `selectRaw` statis di `AdminClientController:61` & `AdminDashboardController:85`. Tidak ditemukan `exec`/`shell_exec` dengan input pengguna. **PASS.**
- **Path Manipulation Upstream:** `AdminSepController:53`, `ApmController:44,66,74,168`, `PoliPanggilController:72,89`, dan `BaseBridgingV3::setUpUrl` menyisipkan input string (`no_sep`, `nomor`, `kodebooking`) langsung ke segmen URL BPJS tanpa validasi karakter `../` atau `?`. **FAIL (`MED-05`).**
- **XSS & Target Blank:** Tidak ada `v-html`/`innerHTML`/`eval` di Vue; JSON-LD di `app.blade.php` memakai `JSON_HEX_TAG`. Namun `promo_banner_link` & `payment_qris_image` tidak memvalidasi skema URL (`javascript:` risk di `:href`), dan banyak link `target="_blank"` tanpa `rel="noopener noreferrer"`. **PARSIAL (`MED-05`, `LOW-03`).**
- **CSRF & CORS:** Route web memakai CSRF standar Laravel; tetapi `api` tidak memiliki `config/cors.php` (default `*`) sehingga `/api/apm-api/*` dapat dipanggil lintas origin oleh situs eksternal. **FAIL (`HIGH-13`).**
- **File Upload (`PaymentProof`):** Validasi `image|mimes:jpeg,png,jpg,webp|max:5120`, disimpan ke disk privat `local`, dilayani lewat controller dengan `nosniff` & CSP. Namun `storage/app/public/.htaccess` tidak ada sehingga **test keamanan `CyberSecurityAuditTest:106` GAGAL**; selain itu gambar tidak di-re-encode untuk menghapus metadata EXIF. **FAIL (`CRIT-11`, `MED-10`).**
- **Security Headers (`SecurityHeadersMiddleware.php`):** Memasang `X-Content-Type-Options`, `X-Frame-Options`, `X-XSS-Protection`, `Referrer-Policy`, `Permissions-Policy`, `X-Permitted-Cross-Domain-Policies`, `HSTS` (saat HTTPS). **Tidak ada `Content-Security-Policy` (CSP).** **PARSIAL (`HIGH-13`).**
- **SSRF:** `AdminVersionController::checkUpdate` menggunakan URL GitHub hardcoded (aman). `SatuSehat\Http\HttpClient.php:19` mengaktifkan `CURLOPT_FOLLOWLOCATION => true` tanpa pembatasan protokol HTTP/HTTPS. **PARSIAL (`MED-10`).**
- **Mass Assignment:** `User::$fillable` menyertakan `'subscription_ends_at'` (`User.php:19`). **RISIKO LATEN (`MED-06`).**

---

## 5. Audit Trail & Perlindungan Data (UU PDP 27/2022 & PMK 24/2022)

1. **PII/PHI Logging Terbuka (`CRIT-05`):**
   - `BaseBridgingV3.php:247-255` mencatat seluruh request parameter & decrypted BPJS response (NIK, No Kartu, Nama, Tgl Lahir, Diagnosis) ke file `storage/logs/laravel.log` pada level `info`.
   - `EnsureClientApiKey.php:178-179` mencatat `request_payload` & `response_summary` ke tabel `gateway_logs` tanpa menyensor field medis/PII.
   - `DisplayAntreanController::state()` & `PoliPanggilController::panggil()` mengekspos `nama_pasien` melalui cache ke endpoint publik `/api/apm-api/display-state`.
2. **Ketiadaan Audit Trail Terstruktur (`HIGH-12`):**
   - Tidak ada tabel/log audit (immutable, mencatat `actor_id`, `ip`, `action`, `resource`, `old_value`, `new_value`, `reason`) untuk: login/gagal login, perubahan role/langganan, regenerasi/pencabutan token, approval/penghapusan bukti bayar, perubahan harga/rekening bank, mutasi SEP, dan perpindahan Task ID antrean.
   - Sebaliknya, `/admin/bpjs-tester/log-simulation` justru mengizinkan user biasa/demo menyuntikkan baris buatan ke `gateway_logs`.
