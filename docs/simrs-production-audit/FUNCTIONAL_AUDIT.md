# FUNCTIONAL & UX AUDIT — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Prinsip Audit:** Keberadaan UI atau endpoint tidak dianggap bukti fungsi bekerja. Seluruh status dibedakan secara tegas menjadi: **Tersedia & Terverifikasi**, **Tersedia Parsial / Bermasalah**, **Stub / Mock-Only**, **Tidak Tersedia**, dan **Belum Terverifikasi**.

---

## 1. Cakupan Modul SIMRS (Phase 2: A – I)

| Modul Target SIMRS | Status Aktual | Bukti Kode & Database | Celah Kritis |
|---|---|---|---|
| **A. Master Data** (Pasien, Dokter, Perawat, Poli, Kamar/Bed, Tindakan, Diagnosis, Prosedur, Obat, Supplier, Tarif, Penjamin, Perusahaan, User, Hak Akses) | **TIDAK TERSEDIA** (Kecuali `users`, `roles`/`permissions`, & poli/dokter hardcoded) | `database/migrations/` hanya punya `users`, `roles`, `permissions`, `antreans`. `ApmController::jadwalHariIni()` (L99-119) & `DisplayAntreanController::state()` (L30-37) menggunakan array poli/dokter hardcoded yang saling bertentangan. | Tidak ada CRUD master pasien/RM, nakes, bed, obat, tarif, ICD-10/9, supplier, atau penjamin. Tidak ada audit trail perubahan master data. |
| **B. Registrasi & Pendaftaran Pasien** (Pasien baru/lama, RM generator, Rajal/Ranap/IGD, BPJS/Umum, antrean, pembatalan, edge cases) | **PARSIAL / BERMASALAH** (Hanya pendaftaran mandiri Rajal via APM Kiosk & check-in antrean) | `ApmController.php` (`searchPeserta`, `checkIn`, `daftarMandiri`), `Apm/Kiosk.vue`, tabel `antreans`. Tidak ada alur Ranap, IGD, generator No. RM terpusat, maupun pembatalan antrean di APM. | Race condition nomor antrean ganda (`daftarMandiri` L272-307), tidak ada cek duplikasi pasien/NIK, `searchPeserta` rusak pada rujukan (`queryListRujukanFaskes1` tidak ada), APM terbuka tanpa auth. |
| **C. Rekam Medis Elektronik (RME)** (Anamnesis, Fisik, Vital, Diagnosis ICD-10, Prosedur ICD-9-CM, SOAP, Resep, Resume, TTE, Lock, Addendum) | **TIDAK TERSEDIA** (Hanya API transport JSON `e-Rekam Medis BPJS` & `SATUSEHAT FHIR`) | `BpjsMedicalRecordController.php` (preview/insert/dispatch bundle JSON), `Bpjs/MedicalRecord.vue`, `config/bpjs_medical_record.php`. | Tidak ada RME klinis sama sekali: tidak ada SOAP, tanda vital, TTE, penguncian catatan, addendum, pembatasan profesi dokter/perawat, maupun riwayat alergi/penyakit. |
| **D. Rawat Jalan** (Registrasi, Antrean, Pemanggilan, Pemeriksaan Dokter, Penunjang, Resep, Tindakan, Billing, Penyelesaian) | **PARSIAL / BERMASALAH** (Hanya antrean APM, Layar Panggil Poli, Display TV, & Antrol Monitor) | `Apm/Kiosk.vue`, `Poli/Panggil.vue`, `Display/Antrean.vue`, `Admin/Antrol/Monitor.vue`, `Admin/Sep/Index.vue`. | Tidak ada pemeriksaan dokter, order penunjang, resep, tindakan, maupun billing. `Poli/Panggil` tanpa auth; `AdminSepController::generate()` memalsukan SEP lokal (`rand()`). |
| **E. Rawat Inap** (Admission, Bed management, Mutasi kamar, Visit, Catatan perawat, Rekonsiliasi obat, Discharge, Final billing) | **TIDAK TERSEDIA** | 0 tabel, 0 model, 0 controller, 0 halaman UI. | Tidak ada manajemen tempat tidur, admission, maupun kepulangan pasien. |
| **F. IGD / Emergency** (Pendaftaran darurat, Triage, Prioritas, Vital, Tindakan darurat, Observasi, Rujukan) | **TIDAK TERSEDIA** | 0 tabel, 0 model, 0 controller, 0 halaman UI. | Tidak ada modul kegawatdaruratan/triage. |
| **G. Farmasi & Inventory Obat** (Master obat, PO, Penerimaan, Batch/ED, Stok masuk/keluar, FEFO/FIFO, Dispensing, Retur, Stok opname) | **TIDAK TERSEDIA** (`ApotekController` stub mati) | `app/Http/Controllers/Api/ApotekController.php` (17 baris, unrouted, returns `data: []`). Tidak ada tabel obat/stok. | Tidak ada manajemen stok, dispensing resep, validasi alergi, atau pencegahan stok negatif. |
| **H. Kasir & Billing** (Tagihan layanan/dokter/tindakan/obat/penunjang/kamar, Diskon, Deposit, Pembayaran, Refund, Void, Invoice) | **TIDAK TERSEDIA** (Hanya bukti bayar langganan SaaS gateway) | `payment_proofs` hanya untuk pembayaran langganan API gateway SaaS (`ClientPaymentProofController`, `AdminPaymentProofController`), bukan billing pasien rumah sakit. | Tidak ada billing pasien, perhitungan total, kasir, refund, void, atau invoice medis. |
| **I. Akuntansi & Keuangan** (COA, Jurnal umum/otomatis, Buku besar, Kas/bank, Piutang/hutang, Neraca, Laba rugi, Arus kas, Closing) | **TIDAK TERSEDIA** | 0 tabel, 0 model, 0 controller, 0 halaman UI. | Tidak ada double-entry bookkeeping maupun laporan keuangan RS. |

---

## 2. Audit Modul yang Benar-Benar Diimplementasikan (Gateway, Kiosk & SaaS Portal)

| Modul Aktual | Status | Temuan Fungsional |
|---|---|---|
| **Bridging VClaim, Rujukan, Referensi & Sukon/SPRI** (`/api/v1/bpjs/*`) | **Tersedia Parsial** | 31 endpoint wrapping `BridgingV3` via `ExternalIntegrationResponder`. Belum diuji terhadap server BPJS live (`NOT VERIFIED`); memiliki cacat SSL `verify=false`, bug HTTP 201 pada error, dan context `timestamp` stale. |
| **BPJS e-Rekam Medis (`dataMR`)** (`/api/v1/bpjs/rekam-medis/*`) | **Tersedia Parsial** | Preview, snapshot, gzip+AES-256-CBC, dan dispatch job tersedia; namun job gagal retry (`$this->fail()`), tidak ada worker di Docker, dan tidak ada deduplikasi SEP. |
| **SATUSEHAT FHIR R4** (`/api/v1/satu-sehat/*`) | **Tersedia Parsial / Rusak** | 16 route tersedia, tetapi `/token` & `/encounter/send` memakai config berbeda yang kosong di `.env.example`; builder memiliki bug terminologi/null/TypeError; resource master (`Organization`, `Location`, `Practitioner`, `Patient`) absen. |
| **Simulator API Stateful** (`/api/v1/simulasi/*`) | **Tersedia & Terverifikasi** | 11 endpoint stateful dengan lock transaksi, idempotency `request_id` + hash, validasi urutan Task ID 1–7, dan pembatalan SEP/antrean. Teruji oleh 12 test di `SimulationApiTest`. |
| **APM Kiosk, Display TV, Poli Panggil & Antrol Monitor** | **Tersedia Bermasalah** | Berfungsi secara visual & teruji lokal (`ApmKioskIntegrationTest`, `AntrolDisplayAndPoliTest`), tetapi tanpa autentikasi (`/poli/panggil*`, `/api/apm-api/*`), data dokter tidak konsisten, `searchPeserta` rujukan patah, dan `simrs:sync-antrol` rusak fatal. |
| **Antrol API `/api/v1/antrol/*`** | **Stub Kosong** | `AntreanRsController` selalu mengembalikan `data: []`. |
| **Portal SaaS & Admin Manajemen Klien** | **Tersedia Parsial** | Registrasi klien, generator API key, upload bukti bayar privat, pricing settings, dan log telemetry berjalan; namun ada race condition approval, filter service dashboard rusak, dan token tanpa expiry. |

---

## 3. Evaluasi UX & Operasional Rumah Sakit (Phase 10)

1. **Keselamatan Pasien & Risiko Kesalahan Manusia:**
   - **Banner & Tombol Uji Coba di Layar Kiosk Pasien (`Apm/Kiosk.vue:366-385`):** Memajang kotak `"UJI COBA DATA RIIL"` yang mengisi kode booking `JKN261001` / NIK `3201124508890002` dengan satu klik — sangat berisiko diklik pasien asli dan mencampur antrean nyata dengan data dummy.
   - **Silent Fallback ke Pasien Fiktif (`Apm/Kiosk.vue:196-220`):** Ketika lookup kepesertaan BPJS gagal/offline, Kiosk diam-diam membuat objek `PASIEN RAWAT JALAN` dummy dan membiarkan pasien lanjut memilih poli, bukannya menampilkan pesan error atau mengarahkan ke loket admisi.
   - **Data Lokasi Cetak Karcis Bertentangan:** Karcis APM (`Apm/Kiosk.vue:943`) menulis `"lantai 2"` sementara Display Antrean (`Display/Antrean.vue:235`) menulis `"Lantai 1"`.
2. **Inkonsistensi Master Data Antar Layar:**
   - `ApmController::jadwalHariIni()` vs `DisplayAntreanController::state()` menampilkan nama dokter berbeda untuk kode poli yang sama (misal `ANA`: `dr. Hendra Wijaya, Sp.A` vs `dr. Siti Aminah, Sp.A`).
3. **Loading, Empty, & Error States:**
   - `Display/Antrean.vue:90-112` menelan seluruh error polling `fetchDisplayState()` tanpa indikator "Koneksi Terputus" — TV ruang tunggu akan menampilkan antrean basi tanpa disadari petugas.
   - `Poli/Panggil.vue:200-232` tidak memiliki empty state jika antrean hari itu kosong, tidak menampilkan flash feedback, dan menyisipkan blok `<script>` duplikat (`L61-63`).
   - `Admin/Sep/Index.vue:99-113` menelan error pembuatan SEP, tidak me-refresh tabel setelah submit, dan menanam `kodepoli: 'INT'` / `kodedokter: '101'` secara tetap tanpa pilihan dropdown.
   - `Admin/Dashboard/Index.vue:484-487` memiliki filter layanan yang rusak karena value HTML (`'BPJS VClaim'`, `'SATUSEHAT FHIR'`) tidak cocok dengan isi DB (`'BPJS'`, `'SATUSEHAT'`).
   - `AdminLayout.vue:85-98` tidak menampilkan tautan navigasi ke `/admin/bpjs-medical-record` maupun `/admin/satusehat-tester`.
4. **Aksesibilitas (WCAG AA) & Responsivitas:**
   - Seluruh halaman utama (`Apm/Kiosk.vue`, `Display/Antrean.vue`, `Poli/Panggil.vue`, `Admin/*`, `Bpjs/*`, `Auth/*`) tidak memakai atribut `aria-*`, `role="dialog"`, `aria-modal`, focus trap, atau binding `<label for>` -> `id`.
   - `Admin/Clients/Index.vue` dan `Client/Dashboard.vue` masih memakai `alert()`, `confirm()`, dan `prompt()` bawaan browser.
   - `Bpjs/Tester.vue` melacak kuota trial di `localStorage` sisi klien (tidak sinkron dengan backend) dan memanggil `/api/v1/*` tanpa header `Authorization: Bearer` (akan gagal `401` di produksi).
