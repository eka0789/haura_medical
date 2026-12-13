<p align="center">
  <img src="public/favicon.svg" width="72" alt="HAURA MEDICAL Logo" />
</p>

<h1 align="center">HAURA MEDICAL — Sistem Informasi Manajemen Rumah Sakit (SIMRS)</h1>

<p align="center">
  <strong>Platform SIMRS Terpadu End-to-End, Portal Layanan Rumah Sakit, Anjungan Pasien Mandiri (APM), AI Clinical Copilot (UU PDP), serta Bridging BPJS Kesehatan &amp; Kemenkes SATUSEHAT FHIR R4.</strong>
</p>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-0f766e.svg?style=flat-square" alt="MIT License" /></a>
  <a href="https://laravel.com"><img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 12" /></a>
  <a href="https://vuejs.org"><img src="https://img.shields.io/badge/Vue.js-3%20%2B%20Inertia-4FC08D?style=flat-square&logo=vue.js&logoColor=white" alt="Vue 3 & Inertia" /></a>
  <a href="https://tailwindcss.com"><img src="https://img.shields.io/badge/Tailwind%20CSS-v4-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white" alt="Tailwind CSS v4" /></a>
  <img src="https://img.shields.io/badge/Bridging-BPJS%20%26%20SATUSEHAT%20%2B%20HL7%2FDICOM-0284c7?style=flat-square" alt="BPJS, SATUSEHAT, HL7 & DICOM" />
  <img src="https://img.shields.io/badge/Kepatuhan-ISO%2027001%2F27799%20%E2%80%A2%20STARKES%20%E2%80%A2%20UU%20PDP-15803d?style=flat-square" alt="ISO 27001/27799, STARKES & UU PDP" />
</p>

<p align="center">
  <a href="#-preview-tampilan-aplikasi">Preview UI</a> &bull;
  <a href="#-modul--kapabilitas-utama">Modul Utama</a> &bull;
  <a href="#-keamanan--kepatuhan-regulasi">Keamanan &amp; Regulasi</a> &bull;
  <a href="#-arsitektur-sistem">Arsitektur</a> &bull;
  <a href="#-instalasi--menjalankan-lokal">Instalasi</a> &bull;
  <a href="#-konfigurasi-environment">Konfigurasi</a> &bull;
  <a href="#-pengujian-otomatis">Pengujian</a>
</p>

---

## Preview Tampilan Aplikasi

Seluruh tampilan di bawah diambil langsung dari aplikasi yang berjalan secara lokal menggunakan data master SIMRS (`SimrsMasterSeeder`).

<table>
  <tr>
    <td width="50%" valign="top">
      <a href="docs/screenshots/01-portal-publik-hero.png">
        <img src="docs/screenshots/01-portal-publik-hero.png" alt="Portal Publik Rumah Sakit — Hero & Ringkasan Layanan" />
      </a>
      <p align="center"><sub><strong>1. Portal Publik Rumah Sakit (Hero &amp; Akses Cepat)</strong><br/>Foto lobi RS, metrik real-time poliklinik/dokter/bed, serta akses cepat ke APM, Display Antrean, dan Portal Staf.</sub></p>
    </td>
    <td width="50%" valign="top">
      <a href="docs/screenshots/02-portal-layanan-rs.png">
        <img src="docs/screenshots/02-portal-layanan-rs.png" alt="Layanan Kesehatan & Unit Pelayanan Rumah Sakit" />
      </a>
      <p align="center"><sub><strong>2. Layanan Kesehatan &amp; Unit Pelayanan RS</strong><br/>Filter kategori layanan interaktif (Rawat Jalan, Rawat Inap &amp; Bedah, Penunjang LIS/RIS, Farmasi, IGD 24 Jam) dan modal detail fasilitas.</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <a href="docs/screenshots/03-portal-jadwal-dokter.png">
        <img src="docs/screenshots/03-portal-jadwal-dokter.png" alt="Direktori Poliklinik & Jadwal Praktik Dokter" />
      </a>
      <p align="center"><sub><strong>3. Poliklinik &amp; Jadwal Praktik Dokter Real-Time</strong><br/>Pencarian dokter/spesialisasi dan filter tab per poliklinik dengan jam praktik serta kuota harian langsung dari database.</sub></p>
    </td>
    <td width="50%" valign="top">
      <a href="docs/screenshots/04-portal-ketersediaan-bed.png">
        <img src="docs/screenshots/04-portal-ketersediaan-bed.png" alt="Ketersediaan Kamar & Tempat Tidur Rawat Inap" />
      </a>
      <p align="center"><sub><strong>4. Ketersediaan Kamar Rawat Inap &amp; Penjaminan</strong><br/>Pantauan kapasitas kamar VIP, Kelas I/II, dan ICU secara real-time beserta daftar penjaminan (BPJS JKN, Umum, Asuransi).</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <a href="docs/screenshots/05-portal-apm-showcase.png">
        <img src="docs/screenshots/05-portal-apm-showcase.png" alt="Showcase Anjungan Pendaftaran Mandiri (APM) & Antrean" />
      </a>
      <p align="center"><sub><strong>5. Anjungan Pendaftaran Mandiri (APM) &amp; Ringkasan Antrean</strong><br/>Simulasi alur Check-In Mobile JKN vs Daftar Mandiri (go-show) dengan ringkasan antrean harian dan animasi karcis thermal.</sub></p>
    </td>
    <td width="50%" valign="top">
      <a href="docs/screenshots/06-portal-ekosistem-simrs.png">
        <img src="docs/screenshots/06-portal-ekosistem-simrs.png" alt="Ekosistem SIMRS Terintegrasi, AI Copilot & Bridging" />
      </a>
      <p align="center"><sub><strong>6. Ekosistem SIMRS, AI Copilot &amp; Bridging Nasional</strong><br/>Showcase 4 pilar sistem: Pelayanan Klinis &amp; RME, Keuangan/Casemix/SIRS, AI Copilot UU PDP, serta Bridging BPJS &amp; SATUSEHAT.</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <a href="docs/screenshots/07-apm-kiosk.png">
        <img src="docs/screenshots/07-apm-kiosk.png" alt="Layar Sentuh Anjungan Pasien Mandiri (/apm)" />
      </a>
      <p align="center"><sub><strong>7. Layar Sentuh Kiosk APM Mandiri (<code>/apm</code>)</strong><br/>Antarmuka lobi layar sentuh untuk check-in kode booking Mobile JKN, pendaftaran pasien baru/BPJS, dan jadwal dokter hari ini.</sub></p>
    </td>
    <td width="50%" valign="top">
      <a href="docs/screenshots/08-simrs-dashboard.png">
        <img src="docs/screenshots/08-simrs-dashboard.png" alt="Dashboard Operasional Klinis SIMRS (/simrs/dashboard)" />
      </a>
      <p align="center"><sub><strong>8. Dashboard Operasional Klinis SIMRS (<code>/simrs/dashboard</code>)</strong><br/>Workspace staf dengan isolasi RBAC, KPI kunjungan, okupansi bed, peringatan stok farmasi FEFO, dan status sinkronisasi eksternal.</sub></p>
    </td>
  </tr>
</table>

---

## Modul &amp; Kapabilitas Utama

### 1. Portal Publik &amp; Layanan Front-Office Pasien
- **Portal Rumah Sakit (`/`)**: Menampilkan informasi layanan IGD 24 jam, unit klinis, jadwal praktik dokter, ketersediaan bed rawat inap real-time, penjaminan yang diterima, serta akses langsung ke layanan mandiri pasien tanpa mengekspos PII pasien atau kredensial staf.
- **Booking Online &amp; Cek Antrean Pasien (`/booking`, `/booking/check`)**: Reservasi jadwal kunjungan poliklinik secara mandiri oleh pasien dengan penerbitan kode booking, pemilihan dokter/poli, serta pelacakan status antrean berbasis nomor referensi.
- **Anjungan Pendaftaran Mandiri (`/apm`)**: Check-in kode booking Mobile JKN dan pendaftaran mandiri pasien langsung (BPJS/Umum/Asuransi) terintegrasi ke VClaim &amp; Antrean Online.
- **Display TV Antrean Poli (`/display/antrean`) &amp; Panggil Poli (`/poli/panggil`)**: Pemanggilan antrean poliklinik dengan Text-to-Speech Bahasa Indonesia dan pembaruan status real-time.

### 2. Pelayanan Klinis, Keselamatan Pasien (SKP) &amp; Rekam Medis Elektronik
- **Dashboard Operasional &amp; Telemetri Kesehatan Sistem (`/simrs/dashboard`, `/simrs/system-health`)**: Ringkasan kunjungan harian, okupansi kamar rawat inap, antrean resep/tagihan, status sinkronisasi eksternal, serta widget telemetri ISO 22301/27001 (verifikasi hash-chain audit, failed jobs, kalibrasi alkes jatuh tempo, dan antrean SKP 2) untuk `admin_rs` &amp; `manajemen`.
- **Registrasi &amp; IGD (`/simrs/registrasi`, `/simrs/igd`)**: Pendaftaran pasien rawat jalan, transfer poliklinik, triase gawat darurat zona merah/kuning/hijau, cetak langsung **Gelang Pasien (SKP 1)** &amp; **SEP**, serta tombol cepat **Break-the-Glass**.
- **Rekam Medis Elektronik (`/simrs/rme`)**: Pencatatan SOAP terstruktur, lookup diagnosa ICD-10 &amp; tindakan ICD-9-CM, tanda tangan elektronik (TTE hash SHA-256 / BSrE) dengan penguncian dokumen, addendum resmi, peresepan elektronik, akses **Break-the-Glass**, serta cetak **Resume Medis (QR TTE)**.
- **Rawat Inap &amp; Keperawatan (`/simrs/rawat-inap`)**: Admisi bangsal, mutasi tempat tidur, pembersihan bed, tagihan kamar harian otomatis, CPPT multi-profesi dengan verifikasi DPJP, serta **e-MAR dengan verifikasi BCMA** (pindai barcode gelang pasien, barcode obat, &amp; checklist 5 Benar).
- **Keselamatan Pasien SKP 1–3 &amp; Cetak Klinis Terverifikasi (`/simrs/keselamatan-pasien`, `/simrs/print/*`, `/verify-document/{hash}`)**: Komunikasi efektif **SBAR / TBaK**, pemantauan SLA nilai kritis (&le; 30 menit), generator dokumen cetak klinis berbarcode/QR (Resume Medis, Gelang Pasien, E-Etiket Obat, Hasil Penunjang, SEP) lengkap dengan halaman verifikasi keaslian dokumen publik.
- **Penunjang LIS/RIS &amp; Farmasi FEFO (`/simrs/penunjang`, `/simrs/farmasi`)**: Order &amp; verifikasi hasil laboratorium/radiologi, preview payload **HL7 v2 `ORM^O01`**, tautan **DICOM PACS Viewer**, cetak hasil QR, manajemen stok multi-gudang berbasis FEFO, cetak E-Etiket resep, serta ekspor CSV pelaporan narkotika **SIPNAP Kemenkes** (`/simrs/farmasi/sipnap-export`).
- **Bedah Sentral, Kebidanan &amp; Unit Khusus (`/simrs/bedah-kebidanan`, `/simrs/unit-khusus`)**: Penjadwalan operasi IBS + WHO Surgical Safety Checklist, catatan persalinan VK/PONEK, asesmen EWS/ICU, dokumen medis resmi, layanan HD/Rehab Medik/BDRS/PA/Gizi/CSSD, serta pelaporan mutu STARKES.

### 3. Keuangan, Casemix, IPSRS/MFK, Tata Kelola &amp; Pelaporan SIRS
- **Kasir &amp; Billing (`/simrs/kasir`)**: Pengelolaan item tagihan, diskon terkontrol, pembayaran multi-metode, serta void/refund dengan audit trail.
- **Akuntansi Double-Entry (`/simrs/akuntansi`)**: Bagan akun (COA), penjurnalan otomatis &amp; pembalikan jurnal (*reverse*), serta penutupan periode fiskal.
- **Casemix INA-CBGs / iDRG (`/simrs/casemix`)**: Grouping klaim kunjungan dan manajemen transisi status klaim.
- **IPSRS &amp; Kalibrasi Alat Kesehatan (`/simrs/ipsrs-alkes`)**: Inventori aset alat medis berstandar MFK (SNOMED/EMDN, lokasi ruangan, siklus kalibrasi, log preventive maintenance/perbaikan, dan peringatan jatuh tempo kalibrasi).
- **Laporan SIRS Online (`/simrs/laporan-sirs`)**: Rekapitulasi laporan RL 1–5 dan indikator pelayanan rumah sakit (BOR, ALOS, TOI, BTO).
- **Master Data, Manajemen Staf &amp; Audit Trail (`/simrs/master-data`, `/simrs/staff`, `/simrs/audit-trail`)**: Pengelolaan poliklinik, dokter (SIP/STR), tarif, ruang/bed, impor master data, kontrol akses staf berbasis peran (RBAC), dan jejak audit sistem berantai (*hash-chained*).

### 4. AI Clinical &amp; Executive Copilot (UU PDP De-identified Gateway)
- Gateway AI internal (`/simrs/ai/*` dan `/api/v1/simrs/ai/*`) dengan mekanisme de-identifikasi data pribadi pasien sebelum pemrosesan model (*deterministic*, Ollama lokal, Gemini, atau OpenAI):
  - **Clinical**: `soap-draft`, `discharge-resume`, `casemix-audit`, `cdss-safety`, `triage-ews`, beserta pencatatan keputusan klinisi (`decision`).
  - **Operations &amp; Management**: `forecast-operations` dan `executive-copilot`.

### 5. Bridging Nasional &amp; Interoperabilitas Alat Kesehatan (BPJS, SATUSEHAT, HL7 v2 &amp; DICOM)
- **BPJS Kesehatan**:
  - **VClaim v2/v3**: Peserta, penerbitan/update/checkout/pengajuan/approval SEP, rujukan FKTP &amp; antar-RS, Surat Kontrol (Sukon), SPRI, monitoring kunjungan/klaim, referensi poli/diagnosa/faskes/DPJP/wilayah/prosedur.
  - **Antrean Online (Antrol) &amp; Aplicares**: Sinkronisasi jadwal dokter, Task ID 1–7 otomatis via scheduler, dan pembaruan kapasitas tempat tidur.
  - **E-Rekam Medis BPJS &amp; Simulator**: Generator &amp; preview bundle rekam medis BPJS, Web Studio Tester (209 item katalog), auto-mock mode (`X-Mock-Mode: true`), serta **Koleksi Postman** siap unduh (`/downloads/postman-collection`).
- **Kemenkes SATUSEHAT FHIR R4**:
  - Manajemen token OAuth2 otomatis &amp; sinkronisasi resource `Patient`, `Practitioner`, `Organization`, `Location`, `Encounter`, `Condition`, `Observation`, `Procedure`, `ServiceRequest`, `DiagnosticReport`, `AllergyIntolerance`, `MedicationRequest`, `MedicationDispense`, `Immunization`, `Coverage`, `Account`, `ChargeItem`, `Invoice`, `Claim`, dan `Composition` beserta log rekonsiliasi.
- **HL7 v2 &amp; DICOM PACS Gateway (`/api/v1/interop/*`)**:
  - Ingest hasil lab terstruktur **HL7 v2 `ORU^R01`** (dengan redaksi segmen `PID` otomatis &amp; deteksi flag kritis), generator order **`ORM^O01`**, serta penautan metadata studi **DICOM PACS** berproteksi allowlist anti-SSRF (`PACS_ALLOWED_HOSTS`).

---

## Keamanan, Kepatuhan ISO &amp; Reliabilitas (ISO 27001/27799, ISO 9001/22301 &amp; UU PDP)

- **Perlindungan Data Pribadi &amp; Tata Kelola Privasi (`/simrs/privasi-keamanan`)**: Enkripsi kolom PHI sensitif pasien (NIK, nomor BPJS, telepon, alamat, kontak darurat), manajemen **Patient Consent** (General Consent, SATUSEHAT, AI, Riset), akses darurat **Break-the-Glass** dengan kewajiban review Komite Privasi/Etik, ekspor portabilitas data pasien **UU PDP**, serta de-identifikasi otomatis pada gerbang AI.
- **Tamper-Evident Audit Trail (ISO 27799)**: Log audit permanen (*append-only*, dilindungi `LogicException` terhadap update/delete) yang dirangkai dengan **HMAC-SHA256 hash chain** (`prev_hash` &amp; `row_hash`) lengkap dengan verifikator integritas otomatis.
- **Keamanan Akun &amp; Sesi (`/account/security`)**: Otentikasi **2FA TOTP (RFC 6238)** murni PHP, recovery codes, pencabutan sesi perangkat lain, isolasi RBAC ketat via Spatie Laravel Permission, serta validasi `role` dan `permission` di level server.
- **Standar RME PMK 24/2022**: Penguncian catatan klinis dengan tanda tangan hash SHA-256 (serta dukungan BSrE), addendum terkendali, dan QR verifikasi dokumen publik (`/verify-document/{hash}`).
- **Hardening Web, Reliabilitas &amp; Disaster Recovery (ISO 22301)**: Header keamanan HTTP (`CSP`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `HSTS`), rate limiting endpoint sensitif, idle session timeout 30 menit, probe kesiapan container (`/health/live`, `/health/ready`), profil produksi Docker PostgreSQL 16 ([`deploy/docker-compose.yml`](deploy/docker-compose.yml)), skrip backup terenkripsi &amp; drill pemulihan ([`scripts/backup-encrypted.sh`](scripts/backup-encrypted.sh), [`scripts/restore-drill.sh`](scripts/restore-drill.sh)), skrip uji beban [`scripts/load-test-k6.js`](scripts/load-test-k6.js), serta paket kebijakan kepatuhan di [`docs/iso-compliance/ISO_27001_27799_STARKES_COMPLIANCE_PACKAGE.md`](docs/iso-compliance/ISO_27001_27799_STARKES_COMPLIANCE_PACKAGE.md).

---

## Arsitektur Sistem

```text
+-----------------------------------------------------------------------+
|                       FRONT-OFFICE & PASIEN                           |
|   Portal Publik (/) • Booking Online (/booking) • Kiosk APM (/apm)    |
+-----------------------------------+-----------------------------------+
                                    |
                                    v
+-----------------------------------------------------------------------+
|              CORE SIMRS (Laravel 12 + Inertia.js + Vue 3)             |
|  Admisi & IGD  •  RME (TTE)  •  Ranap/CPPT/BCMA  •  Lab/Rad LIS/RIS  |
|  Farmasi FEFO/SIPNAP • SKP 1–3 • IPSRS/Alkes • Kasir & Akuntansi     |
|     [ Enkripsi PHI • Hash-Chained Audit • 2FA TOTP • Break-Glass ]    |
+-------------------+-------------------------------+-------------------+
                    |                               |
                    v                               v
+-----------------------------------+   +-------------------------------+
|  BRIDGING & INTEROP GATEWAY       |   |  AI COPILOT GATEWAY (UU PDP)  |
|  BPJS VClaim/Antrol • SATUSEHAT   |   |  De-identified Clinical &     |
|  HL7 v2 (ORU/ORM) • DICOM PACS    |   |  Executive Assistant          |
+-----------------------------------+   +-------------------------------+
```

---

## Instalasi &amp; Menjalankan Lokal

### Prasyarat
- **PHP** 8.2+ (ekstensi `curl`, `openssl`, `mbstring`, `gd`, `pdo_sqlite` / `pdo_mysql`)
- **Composer** 2.x
- **Node.js** 20+ &amp; **NPM**

### Langkah Instalasi

```bash
# 1. Clone repositori
git clone https://github.com/eka0789/haura_medical.git
cd haura_medical

# 2. Install dependensi backend & frontend
composer install
npm install

# 3. Siapkan konfigurasi environment
cp .env.example .env
php artisan key:generate

# 4. Jalankan migrasi & seeder master data rumah sakit
php artisan migrate --seed

# 5. Kompilasi aset frontend
npm run build

# 6. Jalankan server aplikasi
php artisan serve
```

Untuk lingkungan produksi atau simulasi antrean/sinkronisasi latar belakang, jalankan juga worker dan scheduler:

```bash
php artisan queue:work --tries=3 --timeout=90
php artisan schedule:work
```

### Tautan Akses Lokal
| Halaman | URL |
|---|---|
| Portal Layanan Publik RS | `http://127.0.0.1:8000/` |
| Booking Online &amp; Cek Antrean | `http://127.0.0.1:8000/booking` |
| Anjungan Pendaftaran Mandiri (APM) | `http://127.0.0.1:8000/apm` |
| Display TV Antrean Poliklinik | `http://127.0.0.1:8000/display/antrean` |
| Portal Login Staf &amp; Klien | `http://127.0.0.1:8000/login` |
| Pengaturan Keamanan &amp; 2FA Akun | `http://127.0.0.1:8000/account/security` |
| Dashboard Operasional SIMRS | `http://127.0.0.1:8000/simrs/dashboard` |
| Keselamatan Pasien (SBAR/TBaK &amp; SKP) | `http://127.0.0.1:8000/simrs/keselamatan-pasien` |
| Privasi &amp; Keamanan (Break-Glass / Consent) | `http://127.0.0.1:8000/simrs/privasi-keamanan` |
| IPSRS &amp; Kalibrasi Alkes (MFK) | `http://127.0.0.1:8000/simrs/ipsrs-alkes` |
| Health Probe Kesiapan Container | `http://127.0.0.1:8000/health/ready` |

---

## Konfigurasi Environment

Lihat templat lengkap di [`.env.example`](.env.example). Variabel utama meliputi:

- **Aplikasi &amp; Keamanan**: `APP_NAME`, `APP_URL`, `SESSION_LIFETIME=30`, `CORS_ALLOWED_ORIGINS`, `KIOSK_TOKEN`, `SANCTUM_TOKEN_EXPIRATION`, `AUDIT_CHAIN_SECRET`.
- **BPJS Kesehatan**: `BPJS_V3_BASE_URL`, `BPJS_V3_CONS_ID`, `BPJS_V3_SECRET_KEY`, `BPJS_V3_USER_KEY`, `BPJS_VERIFY_SSL=true`.
- **Kemenkes SATUSEHAT**: `SATUSEHAT_ENV`, `SATUSEHAT_AUTH_DEV`, `SATUSEHAT_FHIR_DEV`, `SATUSEHAT_CLIENTID_DEV`, `SATUSEHAT_CLIENTSECRET_DEV`, `SATUSEHAT_ORGID_DEV`, `SATUSEHAT_VERIFY_SSL=true`.
- **HL7 v2, DICOM PACS &amp; Privasi**: `PACS_VIEWER_BASE_URL`, `PACS_ALLOWED_HOSTS`, `SAFETY_CRITICAL_SLA_MINUTES=30`, `PRIVACY_RETENTION_YEARS=25`.
- **TTE &amp; AI Copilot**: `TTE_PROVIDER` (`local_pki` / BSrE), `AI_ENABLED`, `AI_PROVIDER` (`deterministic` / `ollama` / `gemini` / `openai`), `AI_REQUIRE_DEIDENTIFICATION=true`.

---

## Pengujian Otomatis

```bash
# Jalankan seluruh test suite backend (Feature & Unit)
php artisan test

# Jalankan build produksi frontend
npm run build

# Verifikasi gaya penulisan kode PHP (Laravel Pint)
php vendor/bin/pint --test
```

---

## Lisensi

Proyek ini didistribusikan di bawah lisensi terbuka [MIT License](LICENSE).
