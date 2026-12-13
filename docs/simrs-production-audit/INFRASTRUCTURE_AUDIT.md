# INFRASTRUCTURE & DEVOPS AUDIT — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Sumber Bukti:** `deploy/Dockerfile`, `deploy/docker-compose.yml`, `deploy/deploy.env.example`, `deploy.sh`, `scripts/export-hospital-zip.sh`, `.env.example`, inspeksi direktori `.github/` (`False`).

---

## 1. Audit Arsitektur Deployment & Infrastruktur

| Komponen | Kondisi Aktual | Bukti | Status / Risiko |
|---|---|---|---|
| **Container Image** | `serversideup/php:8.4-fpm-nginx`, install ekstensi `intl`, `composer install --no-dev --optimize-autoloader`, hapus `storage/*` di image. | `deploy/Dockerfile:1-7` | **PARSIAL** — Drift versi PHP (8.2 lokal vs 8.4 container); `deploy/Dockerfile` tidak menjalankan `npm run build` di multi-stage build (bergantung pada `deploy.sh` lokal sebelum `rsync`) dan tidak memiliki `HEALTHCHECK`. |
| **Orchestration** | `docker-compose.yml` hanya mendefinisikan **1 service** (`simrs-api`) di `127.0.0.1:8090:8080`, volume `./data/storage` & `./data/database`, log rotation `10m x 3`. | `deploy/docker-compose.yml:1-20` | **FAIL (`HIGH-07`)** — Tidak ada service PostgreSQL/MySQL, tidak ada Redis, tidak ada container `queue:work`, dan tidak ada container `scheduler`/`cron`. |
| **Queue Worker** | `.env.example:39` menyetel `QUEUE_CONNECTION=database`, dan `BpjsMedicalRecordController::dispatch` mengirim `ProcessBpjsMedicalRecordJob` ke queue. | `.env.example:39`, `BpjsMedicalRecordController.php:234` | **FAIL (`HIGH-07`)** — Tanpa proses `php artisan queue:work`, seluruh job `dataMR` yang di-dispatch akan menumpuk selamanya di tabel `jobs` tanpa pernah diproses! |
| **Scheduler / Cron** | `SyncLocalSimrsToBpjsCommand` (`simrs:sync-antrol`) dirancang dijalankan via cron/daemon. | `README.md:102-103` | **FAIL (`HIGH-07`)** — Tidak ada definisi Laravel Schedule (`routes/console.php`) maupun container/systemd unit untuk menjalankannya. |
| **Web Server & TLS** | Nginx host + Cloudflare SSL/TLS (`deploy.sh:195-238`) mengarahkan HTTPS `:443` ke `127.0.0.1:8090`, set `TRUSTED_PROXIES=*`, `client_max_body_size 6m`. | `deploy.sh:147,195-238` | **PARSIAL** — Keamanan origin bergantung pada firewall host membatasi port; jika dipakai on-premise intranet RS tanpa Cloudflare (`export-hospital-zip.sh`), belum ada konfigurasi TLS/Nginx intranet yang disediakan. |
| **Object Storage** | Lokal filesystem (`./data/storage`). | `config/filesystems.php` | **PARSIAL** — Single-node only; tidak mendukung horizontal scaling multi-container. |
| **CI/CD Pipeline** | **Tidak ada** `.github/workflows`, GitLab CI, atau script automasi testing sebelum merge. | Root `.github` = `False` | **FAIL (`HIGH-09`)** — Tidak ada gerbang otomatis test/audit/build di repositori. |
| **Monitoring & Alerting** | Hanya `GET /up` (health check Laravel) dan log JSON container `10m x 3`. | `bootstrap/app.php:17`, `docker-compose.yml:18-20` | **FAIL (`HIGH-07`)** — Tidak ada Prometheus/Grafana, Uptime alerting, log aggregation (Loki/ELK), Sentry/error tracking, maupun alert kegagalan antrean/integrasi BPJS & SATUSEHAT. |
| **Readiness vs Liveness** | `deploy.sh:168` mengecek `/up` (hanya boot framework). | `deploy.sh:168` | **PARSIAL** — `/up` tidak memverifikasi konektivitas DB write, queue worker hidup, atau izin direktori `storage/app/private`. |

---

## 2. Audit Strategi Deploy, Rollback & Konfigurasi

1. **Deployment Script (`deploy.sh`):**
   - **Positif:** Menjalankan `php artisan test` & `npm run build` sebelum upload, men-tag `simrs-api:previous`, mengecek `/up` selama 90 detik, dan melakukan rollback otomatis ke `simrs-api:previous` jika gagal.
   - **Celah Kritis:**
     - `deploy.sh:132-152` menginisialisasi `.env` produksi pertama kali tanpa `STANDALONE_MODE`, sehingga instalasi rumah sakit bisa mengaktifkan mode SaaS jika tidak diubah manual.
     - Tidak ada strategi **database migration rollback** atau pre-migration compatibility check; jika container baru sudah menjalankan migrasi destruktif lalu rollback ke `simrs-api:previous`, skema DB bisa tidak cocok.
     - `deploy.sh:182-189` men-seed `admin@simrs.local` pada deploy awal lalu menimpa password ke `admin-password.txt` (`chmod 600`), **tetapi** `RolePermissionSeeder` juga membuat akun `demo@simrs.local` dengan password `'password'` yang tidak dirotasi atau dinonaktifkan oleh `deploy.sh`!
2. **Hospital Standalone Export (`scripts/export-hospital-zip.sh`):**
   - **BUG KONFIGURASI (`HIGH-10`):** Script ini menghasilkan `.env.example` dengan variabel `BPJS_VCLAIM_CONS_ID`, `SATUSEHAT_CLIENT_ID`, `SATUSEHAT_ORG_ID` yang **tidak dibaca** oleh kode Laravel (`config/services.php` memakai `BPJS_V3_*`, `config/satusehat.php` memakai `SATUSEHAT_DEV_*`), serta menyetel `LOG_LEVEL=debug` di produksi (`L64`).

---

## 3. Audit Backup, Restore, RPO/RTO & Disaster Recovery (`HIGH-09`)

- **Backup yang Ada Saat Ini (`deploy.sh:89-108`):**
  - Backup hanya berjalan **saat `deploy.sh` dieksekusi** (bukan terjadwal harian/per jam otomatis!).
  - Mengambil snapshot konsisten SQLite (`VACUUM INTO`) dan menyimpan `.tar.gz` ke `~/simrs-api/backups/` pada **disk VPS yang sama** (`KEEP_BACKUPS=10`).
  - **Tidak ada enkripsi backup** (padahal berisi PII/PHI pasien plaintext dan token!), **tidak ada offsite backup** (S3/NAS terpisah), dan **tidak ada bukti pengujian restore (`NOT VERIFIED`)**.
- **RPO / RTO / DRP / BCP / IRP Saat Ini:** **TIDAK TERDEFINISI / TIDAK TERDOKUMENTASI.**

### Target Rekomendasi Minimum untuk Operasional Rumah Sakit

| Dokumen / Target | Kondisi Saat Ini | Target Minimum yang Direkomendasikan untuk RS |
|---|---|---|
| **RPO (Recovery Point Objective)** | Tidak terdefinisi (bisa kehilangan data berhari-hari/mingguan antar deploy) | **≤ 15 menit** (WAL archiving / automated DB replication + incremental backup) |
| **RTO (Recovery Time Objective)** | Tidak terdefinisi | **≤ 30 menit** untuk layanan kritis (IGD/Admisi/Poli/Farmasi) |
| **Backup Schedule & Security** | Manual saat deploy, lokal, tidak terenkripsi | Backup otomatis harian + per-jam, terenkripsi (`age`/`gpg`/KMS), tersimpan **offsite (3-2-1 rule)**, dengan **uji restore bulanan** terdokumentasi |
| **DRP & BCP (Business Continuity)** | Tidak ada | Prosedur fallback manual (formulir kertas admisi/resep/SEP darurat) + server standby lokal intranet RS saat internet/BPJS/SATUSEHAT putus |
| **Incident Response Plan (IRP)** | Tidak ada | Playbook eskalasi kebocoran data (UU PDP 3x24 jam notifikasi), kompromi API Key, dan failover DB |
