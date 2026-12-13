# DEPENDENCY AUDIT — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Perintah Verifikasi yang Dijalankan:**
- `composer audit --format=json --no-interaction` (exit code `1` — ditemukan kerentanan)
- `npm audit --json` (exit code `1` — ditemukan kerentanan)
- `php -v` (`PHP 8.2.12`) vs `deploy/Dockerfile` (`php:8.4-fpm-nginx`)
- `composer.json`, `composer.lock`, `package.json`, `package-lock.json`

---

## 1. Ringkasan Eksekutif

- **Composer (`composer.lock`):** Ditemukan **102 security vulnerability advisories** yang memengaruhi **14 paket** (`1 critical`, `19 high`, `67 medium`, `15 low`).
- **NPM (`package-lock.json`):** Ditemukan **15 kerentanan** (`2 critical`, `10 high`, `2 moderate`, `1 low`).
- **Lockfiles:** `composer.lock` dan `package-lock.json` tersedia di repositori.
- **Runtime Drift (`LOW/MED`):** Lingkungan pengembangan lokal berjalan pada **PHP 8.2.12**, sedangkan `deploy/Dockerfile:1` menggunakan base image **`serversideup/php:8.4-fpm-nginx`**. Perbedaan versi minor PHP 8.2 -> 8.4 berisiko menimbulkan deprecation/compatibility issue yang tidak tertangkap oleh pengujian lokal.

---

## 2. Audit Dependensi PHP / Composer (`composer audit`)

| Paket | Versi Terpasang | Total Advisories | Critical | High | Medium | Low | Scope / Dampak |
|---|---|---:|---:|---:|---:|---:|---|
| `laravel/framework` | `v12.54.1` | 37 | **1** | **3** | 29 | 4 | **Production Runtime** — Core framework, validasi, auth guard |
| `league/commonmark` | `2.8.1` | 16 | 0 | **9** | 6 | 1 | **Production Runtime** (via Laravel Mail/Markdown) — ReDoS & XSS |
| `guzzlehttp/guzzle` | `7.10.0` | 14 | 0 | **1** | 10 | 3 | **Production Runtime** (`Illuminate\Support\Facades\Http` -> BPJS & GitHub) |
| `symfony/http-foundation` | `v7.4.7` | 7 | 0 | **1** | 5 | 1 | **Production Runtime** — Request/Response/Header parsing |
| `guzzlehttp/psr7` | `2.9.0` | 5 | 0 | 0 | 5 | 0 | **Production Runtime** |
| `symfony/routing` | `v7.4.6` | 5 | 0 | 0 | 5 | 0 | **Production Runtime** |
| `symfony/yaml` | `v7.4.6` | 5 | 0 | **2** | 0 | 3 | Transitive (`phpunit`/config) — Exponential parse time / crash |
| `symfony/http-kernel` | `v7.4.7` | 3 | 0 | **2** | 0 | 1 | **Production Runtime** — Forwarded headers URL spoofing & HEAD bypass |
| `symfony/mailer` | `v7.4.6` | 3 | 0 | 0 | 3 | 0 | **Production Runtime** |
| `nesbot/carbon` | `3.11.1` | 2 | 0 | 0 | 2 | 0 | **Production Runtime** — Timestamp/date parsing |
| `symfony/mime` | `v7.4.7` | 2 | 0 | **1** | 1 | 0 | **Production Runtime** — File upload MIME / Email CRLF |
| `laravel/pint` | `v1.28.0` | 1 | 0 | 0 | 1 | 0 | **Dev-only** (`require-dev`) |
| `league/flysystem` | `3.32.0` | 1 | 0 | 0 | 0 | 1 | **Production Runtime** — File storage |
| `symfony/polyfill-intl-idn` | `v1.33.0` | 1 | 0 | 0 | 0 | 1 | **Production Runtime** |
| **Total** | — | **102** | **1** | **19** | **67** | **15** | — |

### Sorotan Advisory Critical & High di Production Runtime
1. **`laravel/framework` (`v12.54.1`):**
   - **[CRITICAL] `CVE-2026-114509` (`PKSA-b41t-wbzk-9q51`)**: *Token-based API guard Auth Bypass* (affected `<12.68.0`).
   - **[HIGH] `CVE-2026-142610` (`PKSA-7567-ypy7-f3yn`)**: *Numeric validation resource exhaustion via extreme exponent input* (`<12.74.0`).
   - **[HIGH] `CVE-2026-142612` (`PKSA-273f-gxck-7gpy`)**: *Denial of service via crafted JSON request body* (`<12.74.0`).
   - **[HIGH] `CVE-2026-48019` (`PKSA-mdq4-51ck-6kdq`)**: *CRLF injection in default email rule* (`<12.60.0`).
2. **`symfony/http-kernel` (`v7.4.7`):**
   - **[HIGH] `CVE-2026-133743`**: *Untrusted Forwarded Headers let attackers alter `asset()` and `absolute_url()`* (sangat relevan karena `deploy.sh` mengaktifkan `TRUSTED_PROXIES=*`!).
   - **[HIGH] `CVE-2026-45075`**: *HEAD Request Bypasses `methods: ['GET']` filter*.
3. **`symfony/http-foundation` (`v7.4.7`):**
   - **[HIGH] `CVE-2026-108082`**: *ReDoS in `HeaderUtils::split()` via `Cache-Control` request header*.
4. **`guzzlehttp/guzzle` (`7.10.0`):**
   - **[HIGH] `CVE-2026-69246`**: *Noncanonical host can bypass host-based checks*.
5. **`symfony/mime` (`v7.4.7`):**
   - **[HIGH] `CVE-2026-45067`**: *Email Header / SMTP Command Injection via CRLF*.
6. **`league/commonmark` (`2.8.1`):**
   - **9 High advisories**: Berbagai DoS kuadratik dan XSS bypass (`PKSA-kr3s-894t-g5w2`, `CVE-2026-86428`, `CVE-2026-71488`).

---

## 3. Audit Dependensi JavaScript / NPM (`npm audit`)

| Paket | Direct? | Severity | Range Terdampak | Konteks Risiko |
|---|---|---|---|---|
| `concurrently` (via `shell-quote`) | Yes (`devDependencies`) | **CRITICAL** | `9.2.1` (`shell-quote <=1.8.4`) | Build/dev CLI only (bukan runtime browser). |
| `shell-quote` | No | **CRITICAL** | `<=1.8.4` | Quote newline escape & quadratic DoS (`devDependencies`). |
| `axios` | Yes (`devDependencies`) | **HIGH** | `1.0.0 - 1.19.0` | **Masuk ke client bundle** (`resources/js/bootstrap.js` & Tester UI). |
| `vue` | Yes (`dependencies`) | **HIGH** | `3.2.13 - 3.5.41` | **Runtime Frontend Produksi**. |
| `@vue/server-renderer` | No | **HIGH** | `<=3.5.41` | Transitive dari Vue. |
| `vite` | Yes (`devDependencies`) | **HIGH** | `7.0.0 - 7.3.6` | Dev server / build tooling (10 advisory: path traversal, arbitrary file read via WS). |
| `postcss` | No | **HIGH** | `<=8.5.22` | CSS build pipeline (`</style>` XSS / sourceMapURL). |
| `lodash-es` | No | **HIGH** | `4.0.0 - 4.17.23` | Prototype pollution / template injection. |
| `picomatch` | No | **HIGH** | `<=2.3.1 \|\| 4.0.0 - 4.0.3` | ReDoS / glob matching. |
| `nanoid` | No | **HIGH** | `<=3.3.17` | Infinite loop / integer overflow. |
| `form-data` | No | **HIGH** | `4.0.0 - 4.0.5` | Transitive dependency (`axios` stack). |
| `source-map-js` | No | **HIGH** | `1.0.0 - 1.2.1` | Event-loop DoS (CSS tooling). |
| `follow-redirects` | No | **MODERATE** | `<=1.15.11` | Transitive `axios`. |
| `qs` | No | **MODERATE** | `2.2.5 - 6.16.0` | Transitive DoS. |
| `esbuild` | No | **LOW** | `0.27.3 - 0.28.0` | Dev server only. |

---

## 4. Lisensi & Ketergantungan Tidak Perlu / Anomali

- **Lisensi Proyek:** MIT (`LICENSE`, `composer.json:10`). Seluruh dependensi utama (Laravel, Vue, Inertia, Tailwind, Spatie, Sanctum, LZ-String) kompatibel untuk penggunaan komersial/rumah sakit (MIT/BSD/Apache-2.0).
- **Anomali `composer.json`:**
  - `app/Helpers/ApiResponse.php` diletakkan di `autoload-dev.files` (`composer.json:40-42`) alih-alih `autoload.files` (berpotensi membingungkan saat `--no-dev`, walau terselamatkan oleh PSR-4 `App\`).
  - `laravel/sail` dan `laravel/pail` ada di `require-dev`, bukan produksi.
- **Rekomendasi Upgrade Segera:**
  1. Jalankan `composer update` di branch terpisah untuk menaikkan `laravel/framework` (`>=12.74.0`), `symfony/*` (`>=7.4.24`), `guzzlehttp/guzzle` (`>=7.17.4`), dan `league/commonmark` (`>=2.10.2`), lalu jalankan ulang seluruh test suite.
  2. Jalankan `npm update` / `npm audit fix` (uji `npm run build` & regresi Vue 3, terutama `vue`, `axios`, `vite`) untuk menutup seluruh 15 advisory frontend/build.
  3. Selaraskan versi PHP di dev/CI/Docker (keduanya pada PHP 8.4 atau 8.3 LTS yang seragam).
