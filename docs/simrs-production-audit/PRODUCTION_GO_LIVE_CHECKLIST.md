# PRODUCTION GO-LIVE CHECKLIST — SIMRS GATEWAY ("HAURA MEDICAL")

**Prasyarat:** Checklist ini hanya boleh digunakan setelah seluruh item **P0 (CRITICAL)** dan **P1 (HIGH)** pada [REMEDIATION_ROADMAP.md](./REMEDIATION_ROADMAP.md) selesai diperbaiki, diuji ulang, dan seluruh 8 Acceptance Gates berstatus **PASS**.

---

## 1. Pre-Go-Live Checklist (H-14 sampai H-1)

### A. Lingkup Sistem & Kebijakan Rumah Sakit
- [ ] Manajemen RS menetapkan secara formal batas sistem: apakah dioperasikan sebagai **Bridging Gateway + APM Kiosk** di depan SIMRS klinis eksisting, atau bagian dari proyek SIMRS penuh (dengan modul RME/Farmasi/Kasir/Akuntansi terpisah yang telah lulus UAT).
- [ ] DPO / Penanggung Jawab Data RS menyetujui kebijakan retensi (PMK 24/2022 ≥ 25 tahun untuk RME), persetujuan pasien (informed consent), dan Incident Response Plan (UU PDP 3×24 jam).
- [ ] Seluruh SOP downtime (admisi manual, penerbitan SEP darurat, rekonsiliasi data BPJS/SATUSEHAT pasca-gangguan internet) disahkan.

### B. Keamanan, Privasi & Dependensi
- [ ] Seluruh endpoint `/poli/panggil*`, `/api/apm-api/*`, `/admin/antrol-monitor*`, dan `/admin/sep*` terkunci dengan autentikasi & RBAC ketat; `/demo-login` dan akun `demo@simrs.local` dinonaktifkan.
- [ ] Controller API dead code (`Api\AuthController`, `UserManagementController`, stub) telah dihapus.
- [ ] Password `admin@simrs.local` dan seluruh user menggunakan password kuat unik; MFA diaktifkan untuk superadmin/admin RS.
- [ ] `BaseBridgingV3` menggunakan `'verify' => true` dengan CA bundle valid.
- [ ] Seluruh logging PII/PHI di `BaseBridgingV3` & `gateway_logs` telah dimasking/disensor; enkripsi kolom sensitif (`satusehat_tokens`, payload medis) aktif; `APP_DEBUG=false`, `LOG_LEVEL=warning`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`.
- [ ] Header `Content-Security-Policy` dan `config/cors.php` allowlist aktif.
- [ ] `composer audit` & `npm audit` bebas dari kerentanan Critical/High di runtime produksi (`laravel/framework`, `symfony/*`, `guzzlehttp/guzzle`, `vue`, `axios`).

### C. Integrasi BPJS & SATUSEHAT
- [ ] Kredensial BPJS VClaim, Antrol, e-Rekam Medis, dan SATUSEHAT (`STG` -> `PROD`) dikonfigurasi pada satu skema `.env` yang konsisten dan teruji.
- [ ] `php artisan simrs:sync-antrol` teruji mengirim Task ID 1–7 tanpa duplikasi dan tanpa crash pada data JKN riil/sintetik.
- [ ] `AdminSepController::generate` memanggil BPJS VClaim asli (tidak ada generator `rand()` atau fallback dummy `Ny. Rahmawati` di produksi).
- [ ] Stack SATUSEHAT terkonsolidasi (`SatuSehatManager`), resource master (`Patient`, `Practitioner`, `Location`, `Organization`) terpetakan, dan mekanisme retry + rekonsiliasi gagal kirim berjalan.
- [ ] Berita Acara UAT dari Kantor Cabang BPJS Kesehatan & verifikasi Kemenkes SATUSEHAT (IHS) ditandatangani.

### D. Database, Infrastruktur, Kinerja & QA
- [ ] Database produksi dimigrasi ke MySQL 8/PostgreSQL + Redis untuk Cache/Session/Queue; tidak memakai SQLite tunggal untuk beban RS.
- [ ] Container `queue:work` (Supervisor) & `scheduler` aktif dan terpantau; Docker `HEALTHCHECK` & readiness check berfungsi.
- [ ] Uji beban `k6` (50 / 100 / 250 / 500 VU sesuai kapasitas RS) selesai dengan p95 sesuai SLO dan 0 race condition nomor antrean.
- [ ] `php artisan test` (tanpa auth bypass unit test) & `npm run build` lulus 100%; `CyberSecurityAuditTest` lulus.
- [ ] Backup otomatis terenkripsi offsite aktif dan **uji restore penuh** ke server staging terbukti berhasil dengan RPO ≤ 15 menit & RTO ≤ 30 menit.

---

## 2. Go-Live Day Checklist (Hari-H)

- [ ] Ambil backup snapshot final sebelum cutover dan verifikasi checksum backup.
- [ ] Pastikan `.env` produksi menggunakan endpoint **Production** BPJS & SATUSEHAT (bukan `-dev`/`-stg`), dan tombol uji coba di `/apm` tidak ada.
- [ ] Verifikasi seluruh service sehat: Nginx/TLS, PHP-FPM, Database, Redis, Queue Worker, dan Scheduler `simrs:sync-antrol`.
- [ ] Jalankan **smoke test terkontrol** bersama petugas admisi, poli, farmasi, dan IT RS:
  1. 1 pendaftaran/check-in APM -> verifikasi nomor antrean unik & tampil di Display TV.
  2. 1 pemanggilan di `/poli/panggil` -> verifikasi suara TTS & Task 4 tercatat.
  3. 1 verifikasi sync Task ID ke BPJS Antrol & 1 pengiriman resource SATUSEHAT -> cek status sukses di log rekonsiliasi tanpa PII bocor di `laravel.log`.
- [ ] Aktifkan pemantauan real-time (dashboard metrik error rate 4xx/5xx, latensi DB, queue depth, dan log alert).
- [ ] Tempatkan tim *floor support* di loket admisi/APM, poliklinik, dan ruang server selama jam sibuk layanan pagi.

---

## 3. Post-Go-Live Checklist (H+1 sampai H+30)

- [ ] **H+1:** Audit `failed_jobs`, antrean retry SATUSEHAT/BPJS Antrol, serta rekonsiliasi jumlah kunjungan lokal vs SEP BPJS vs dashboard Antrol BPJS.
- [ ] **H+1:** Periksa `storage/logs/laravel.log` untuk memastikan tidak ada exception berulang maupun kebocoran PII/NIK/token.
- [ ] **H+3:** Tinjau utilisasi CPU/RAM/DB connection/latency p95 pada jam puncak poliklinik pagi (08:00–11:00 WIB).
- [ ] **H+7:** Lakukan evaluasi feedback petugas loket, dokter/perawat poli, farmasi, dan pasien pengguna APM Kiosk.
- [ ] **H+30:** Laksanakan **uji restore backup bulanan** pertama di lingkungan terisolasi dan catat waktu pemulihan aktual (RTO/RPO aktual).
