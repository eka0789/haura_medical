# PERFORMANCE & SCALABILITY AUDIT — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Status Load Testing (50 / 100 / 250 / 500 Concurrent Users):** **NOT EXECUTED** (Lingkungan yang tersedia hanya workstation pengembangan lokal Windows + SQLite tanpa server staging terpisah).

---

## 1. Benchmark & Metrik Aktual yang Terukur (Observed Measurements)

Berikut adalah angka aktual yang diukur langsung selama audit ini (bukan perkiraan):

| Pengukuran | Perintah | Hasil Aktual | Catatan |
|---|---|---|---|
| **PHPUnit Full Suite** | `php artisan test` | `70.71s`, `155 passed`, `1 failed`, `1262 assertions` (exit code `1`) | Berjalan pada SQLite `:memory:`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`, HTTP eksternal di-mock (`Http::fake`). |
| **Latensi Test Terlama (Observed)** | `php artisan test` | `AdminClientManagementTest` (user delete self: `6.38s`), `AntrolDisplayAndPoliTest` (poli panggil: `5.28s`), `CyberSecurityAuditTest` (race condition: `5.18s`), `ApmKioskIntegrationTest` (`update task`: `4.71s`, `daftar mandiri`: `3.46s`) | Menunjukkan beban boot/DB/hash pada request test tunggal meski tanpa beban konkuren. |
| **Frontend Production Build** | `npm run build` (`vite v7.3.1`) | `15.34s`, `777 modules`, exit code `0` | Output: `app-Dg3rScsB.js` = `681.60 kB` (gzip `194.06 kB`), `app-BEn9EUbv.css` = `120.98 kB` (gzip `20.34 kB`), `app-DEAJwI51.css` = `0.58 kB`. Ada peringatan Vite chunk `> 500 kB` & 4 warning font `/fonts/satoshi/Satoshi-*.woff2`. |
| **Load Test 50/100/250/500 VU (p50/p95/p99, throughput, error rate, CPU/RAM)** | — | **NOT EXECUTED** | Belum ada environment staging & tool k6/JMeter belum dijalankan. |

---

## 2. Analisis Bottleneck Arsitektur & Kode

Berdasarkan inspeksi kode dan konfigurasi (`config/database.php`, `.env.example`, `deploy/docker-compose.yml`, `app/`), berikut bottleneck kritis yang akan terjadi di operasional rumah sakit:

1. **SQLite Single-Writer Contention (`HIGH-08`):**
   - `DB_CONNECTION=sqlite`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, dan `QUEUE_CONNECTION=database` semuanya menulis ke **satu file `database.sqlite`** (`busy_timeout = 5000ms`, `transaction_mode = IMMEDIATE`).
   - Setiap request API `/api/v1/*` menulis ke `cache` (rate limiter + kuota harian via `Cache::increment`) **dan** menulis ke `gateway_logs` secara sinkron (`EnsureClientApiKey.php:132,167-181`).
   - Pada 100–500 pengguna konkuren (kiosk, poli, bridging EMR, display polling), antrean write lock SQLite berisiko melampaui `5000ms` dan menghasilkan `SQLITE_BUSY: database is locked`.
2. **Synchronous 60-Second Outbound HTTP Calls Memblokir Worker PHP-FPM (`MED-03`):**
   - `BaseBridgingV3.php:47` (`timeout = 60`), `App\SatuSehat\Http\HttpClient.php:17` (`CURLOPT_TIMEOUT = 60`, tanpa `CURLOPT_CONNECTTIMEOUT`), dan `EncounterSubmissionService.php:72` (`timeout(60)`) mengeksekusi panggilan sinkron tanpa circuit breaker.
   - `ApmController::searchPeserta()` melakukan **3 panggilan HTTP BPJS berurutan** (Peserta -> Rujukan -> Fingerprint), berpotensi memakan waktu hingga 180 detik per request jika BPJS lambat, menghabiskan seluruh worker PHP-FPM.
3. **N+1 Queries & Unpaginated Full-Table Loads (`MED-03`):**
   - `AdminDashboardController.php:113-135` menjalankan query `GatewayLog::where('user_id', $client->id)->where('created_at', '>=', ...)->count()` **di dalam loop** per client (`N+1`). Selain itu, baris 93 mengambil seluruh row `created_at` hari ini ke memori PHP untuk menghitung tren per jam.
   - `AdminClientController.php:51,99,104` memuat seluruh tabel `users` dan seluruh `payment_proofs` tanpa pagination.
   - `AdminAntrolMonitorController.php:25-27` memuat seluruh antrean harian tanpa pagination.
4. **Polling Display TV & Repeated Catalog Parsing:**
   - `Display/Antrean.vue` melakukan polling `/api/apm-api/display-state` secara berkala; setiap panggilan membaca seluruh `Antrean::where('tanggalperiksa', $today)->get()` (`DisplayAntreanController.php:40`) tanpa caching hasil agregat per poli.
   - `BpjsCatalogSourceLoader` mem-parsing file JSON katalog besar (`resources/bpjs-catalog-source/*`) tanpa cache persisten lintas request.
5. **Frontend Bundle Size (`LOW-04`):**
   - Chunk utama `app-Dg3rScsB.js` berukuran `681.60 kB` (tidak di-code-split per halaman Inertia/Vue).

---

## 3. Rencana Uji Beban (Load Test Plan — Siap Dijalankan di Staging)

Karena uji beban langsung tidak dapat dieksekusi di mesin lokal tanpa staging, berikut skenario wajib sebelum go-live menggunakan `k6` (dengan mock/sandbox server BPJS & SATUSEHAT, bukan production):

| Skenario | Target Endpoint | Level Beban (VU) | Durasi | Ambang Batas Lulus (SLO) | Status |
|---|---|---|---|---|---|
| **LT-01: Auth & Portal** | `POST /login`, `GET /client/dashboard` | 50, 100 VU | 5 menit | p95 < 500ms, error < 0.5% | **NOT EXECUTED** |
| **LT-02: APM Kiosk Burst** | `POST /api/v1/apm/daftar-mandiri`, `check-in` | 50, 100, 250 VU | 10 menit | p95 < 800ms, **0 nomor antrean ganda**, error < 0.5% | **NOT EXECUTED** |
| **LT-03: Display & Monitor Polling** | `GET /api/apm-api/display-state`, `/admin/antrol-monitor` | 100, 250, 500 VU | 10 menit | p95 < 300ms, CPU < 75% | **NOT EXECUTED** |
| **LT-04: Gateway BPJS & SATUSEHAT** | `/api/v1/bpjs/peserta`, `/sep`, `/satu-sehat/condition/send` (sandbox/mock) | 50, 100, 250, 500 VU | 15 menit | p95 < 1500ms, 0 DB lock error, worker FPM tidak jenuh | **NOT EXECUTED** |
| **LT-05: Telemetry Dashboard** | `GET /admin/dashboard` (dengan >100k `gateway_logs`) | 50 VU | 5 menit | p95 < 1000ms | **NOT EXECUTED** |

---

## 4. Rekomendasi Optimasi Prioritas

1. **Migrasi Database & Cache/Queue Produksi:** Ganti SQLite ke **PostgreSQL atau MySQL 8/MariaDB** untuk database transaksional rumah sakit, dan gunakan **Redis** untuk `CACHE_STORE`, `SESSION_DRIVER`, dan `QUEUE_CONNECTION`.
2. **Async Logging & Outbox Pattern:** Pindahkan penulisan `GatewayLog::create()` ke queue/buffer asinkron atau log terstruktur non-blocking; pecah panggilan BPJS/SATUSEHAT yang tidak perlu sinkron ke queue worker.
3. **HTTP Timeout & Circuit Breaker:** Set `connect_timeout = 5s` dan `timeout = 15s` (maksimal `30s` untuk batch/MR) + retry dengan jitter pada error transien.
4. **Optimasi Query & Pagination:** Agregasi `GROUP BY` di `AdminDashboardController`, pagination di `AdminClientController`/`AdminAntrolMonitorController`, cache agregat `display-state` (TTL 2–5 detik), dan code-splitting Vite (`manualChunks` / dynamic import Inertia pages).
