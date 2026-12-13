# BPJS HEALTHCARE INTEGRATION AUDIT — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Sumber Bukti:** `app/Services/Bpjs/*`, `app/Services/Antrian/*`, `app/Jobs/ProcessBpjsMedicalRecordJob.php`, `app/Console/Commands/SyncLocalSimrsToBpjsCommand.php`, `app/Http/Controllers/Api/Bpjs/*`, `Api/Antrol/*`, `Api/Apm/*`, `Api/SimulationController.php`, `Web/AdminSepController.php`, `Web/AdminAntrolMonitorController.php`, `Web/PoliPanggilController.php`.

---

## 1. Audit VClaim & Enkripsi/Signature (`BaseBridgingV3` & `BridgingV3`)

### Mekanisme Signature, Timestamp & Cipher (AES-256-CBC + LZString)
- **Header & Signature (`BaseBridgingV3.php:52-71`):**
  - `X-timestamp`: `time()` UTC Unix epoch string.
  - `X-signature`: `base64_encode(hash_hmac('sha256', $cID . '&' . $timestamp, $cSecret, true))`.
  - Dekripsi Key: `$cID . $cSecret . $timestamp`, `key_hash = hex2bin(hash('sha256', $key))`, `iv = substr($key_hash, 0, 16)`, `AES-256-CBC`, kemudian `LZString::decompressFromEncodedURIComponent()`.
- **Temuan Kritis & High:**
  1. **`CRIT-04` — SSL Verification Dinonaktifkan (`BaseBridgingV3.php:46`):** `'verify' => false` berlaku untuk **semua** request VClaim, Antrol, dan e-Rekam Medis BPJS (rentan MITM).
  2. **`CRIT-05` — PII/PHI Pasien Dicatat ke Log (`BaseBridgingV3.php:119-124, 247-255`):** `writeLog()` dan `catch` menulis `$this->parameter` dan `$this->response` yang **sudah terdekripsi** ke `laravel.log`.
  3. **`HIGH-05` — Stale Security Context & Mutasi State (`BaseBridgingV3.php:43`, `BridgingV3.php:9-15`):** `refreshSecurityContext()` hanya dipanggil di `__construct()`. Bila instance service digunakan beberapa kali (seperti `ApmController::searchPeserta` dan `daftarMandiri`), timestamp/signature tidak diperbarui; `BridgingV3::insertMedicalRecord()` juga menimpa properti `$cID`, `$cSecret`, `$baseUrl` milik instance yang sama.
  4. **`HIGH-03` — Error HTTP Status Code Mapping Bug (`ExternalIntegrationResponder.php:48`):** `(int) $bpjs->getError()['code']` langsung dijadikan HTTP status code oleh `ApiResponse::error()`. Ketika BPJS mengembalikan `metaData.code = "201"` (peserta/rujukan tidak ditemukan), gateway merespons dengan **HTTP 201 Created**!
  5. **`HIGH-01` — `AdminSepController::generate()` Palsu & `search()` Dummy Fallback (`AdminSepController.php:62-142`):** Halaman Admin SEP tidak pernah memanggil `BridgingV3::queryInsertSEP()`; justru membuat string SEP acak `rand(100, 9999)` secara lokal dengan data klinis hardcoded (`1990-01-01`, `Laki-Laki`, `Kelas 2`), sementara `search()` diam-diam mengembalikan data palsu `Ny. Rahmawati` jika BPJS gagal.
  6. **Silent Decryption Failure (`BaseBridgingV3.php:272-278`):** `stringDecrypt()` mengembalikan `(object) []` jika gagal dekripsi tanpa memberi sinyal error.

### Cakupan Fitur VClaim
- **Diimplementasikan:** Peserta (No Kartu/NIK), SEP (Insert/Update/Delete/Search/Checkout/Pengajuan/Approval/History), Referensi (Poli, Diagnosa, Faskes, Dokter DPJP, Provinsi, Kabupaten, Kecamatan, Prosedur), Rujukan (List, Detail, Jumlah SEP), Surat Kontrol & SPRI (Cari SEP, Detail, List, List per Tanggal, Insert/Update/Delete), Monitoring (Kunjungan & Klaim).
- **Belum Diimplementasikan:** Fingerprint VClaim (`refPasienFp` hanya ada di `AntrianBridgingService`), PRB, LPK, Jasa Raharja, Apotek Online BPJS (`ApotekController` stub kosong), Aplicares (kamar/bed), dan i-Care JKN (hanya disebut di README/export script, **tidak ada** di kode).

---

## 2. Audit Antrean Online (Antrol) & APM Kiosk

1. **Bug Fatal CLI Sync Agent `simrs:sync-antrol` (`CRIT-06` — `SyncLocalSimrsToBpjsCommand.php:102-119`):**
   - Baris 102-107 memanggil:
     ```php
     $result = $antrianService->updateWaktuAntrean(
         kodebooking: $antrean->kode_booking,
         taskid: $taskId,
         waktu: $waktuMs,
         jenispasien: $antrean->jenispasien ?: 'JKN'
     );
     ```
   - **4 Kegagalan Sekaligus:** (a) Nama parameter salah (`waktu:` & `jenispasien:` tidak ada pada `updateWaktuAntrean(string $kodeBooking, int $taskId, int $waktuMs, ?string $keterangan = null)` -> **Fatal `Error` unknown named parameter** saat ada data `JKN`); (b) Tidak pernah memanggil `->exec()` sehingga tidak ada HTTP request yang terkirim; (c) `$result['metadata']['code']` memperlakukan objek `AntrianBridgingService` sebagai array -> **Fatal `Error`**; (d) Tidak ada kolom penanda task tersinkronisasi dan `$targetDate` tidak di-refresh di loop `--daemon`, sehingga akan mengulang task sama selamanya / macet di tanggal kemarin.
   - *Mengapa test lolos?* `AntrolDisplayAndPoliTest::test_simrs_sync_command_runs_successfully()` berjalan pada DB `:memory:` kosong dengan `--dry-run`, sehingga loop `foreach ($antreans)` tidak pernah dieksekusi.
2. **Endpoint `/api/v1/antrol/*` Stub Kosong (`CRIT-01` — `AntreanRsController.php:9-43`):**
   - `index`, `poli`, `dokter`, `jadwalDokter` hanya mengembalikan `data => []` tanpa memanggil `AntrianBridgingService` maupun model `Antrean`.
3. **Bug `ApmController::searchPeserta()` (`HIGH-02` — `ApmController.php:66-70`):**
   - Memanggil `$this->vclaimService->queryListRujukanFaskes1($noKartu)` yang **tidak ada** di `BridgingV3` (yang ada adalah `queryMultiRujukan`), dan exception-nya ditelan oleh `catch (Throwable) {}` sehingga rujukan selalu kosong `[]`.
4. **Race Condition & Inkonsistensi Data Antrol (`CRIT-10`, `MED-01`):**
   - `ApmController::daftarMandiri` tanpa transaksi/lock -> nomor antrean kembar & kuota terlampaui; `kuotajkn` di-hardcode `30`; `jadwalHariIni` & `DisplayAntreanController` memakai daftar dokter berbeda.
   - `ApmController::checkIn` & `updateTask`, `PoliPanggilController`, serta `AdminAntrolMonitorController` menelan error BPJS Antrol secara diam-diam (`catch (Throwable) {}`) tanpa antrean retry atau status sync gagal.

---

## 3. Audit e-Rekam Medis BPJS (`eclaim/rekammedis/insert`)

- **Positif:** `GenerateBpjsMedicalRecordBundleService`, `EncodeBpjsMedicalRecordPayloadService`, `BuildBpjsMedicalRecordRequestService`, dan `GenerateBpjsMedicalRecordResourceIdService` terstruktur rapi dengan unit test (`BpjsMedicalRecordServicesTest`).
- **Temuan Kritis / High:**
  1. **Job Retry Rusak (`HIGH-04` — `ProcessBpjsMedicalRecordJob.php:18-20, 51`):** Mendefinisikan `$tries = 3, $backoff = 60`, namun memanggil `$this->fail(...)` langsung saat `!$query->exec()`, membatalkan retry otomatis Laravel.
  2. **Tidak Ada Deduplikasi / Idempotency SEP:** `bpjs_medical_record_jobs.sep_no` hanya di-index (tidak unique), dan `ProcessBpjsMedicalRecordJob` tidak memakai `ShouldBeUnique`.
  3. **Mismatch Dekripsi Respons & Kompresi:** `EncodeBpjsMedicalRecordPayloadService::gzipJson()` memakai `gzcompress()` (zlib), sementara `BridgingV3::insertMedicalRecord()` melewati `BaseBridgingV3::exec()` yang mencoba `LZString` decode jika server membalas field `response`.
  4. **Mismatch Config Tester Crypto Preview:** `BpjsTesterPageController.php:27-30,84-85` membaca `services.bpjs_vclaim.*` yang tidak ada di `config/services.php` (seharusnya `bpjs_v3`).

---

## 4. Matriks Skenario Uji BPJS (Phase 4)

| Skenario Uji | Perilaku Aktual di Kode / Simulasi | Status Uji |
|---|---|---|
| Peserta tidak ditemukan | VClaim mock/unit test mengembalikan error `metaData.code`; namun gateway mengembalikan HTTP `201` jika `code = "201"` (`HIGH-03`). | **TERUJI (Mock) / BUG HTTP 201** |
| Nomor rujukan tidak valid | Di `/api/v1/simulasi/*`: ditolak `422`/`201` (`SimulationApiTest`). Di `ApmController::searchPeserta`: rusak karena method `queryListRujukanFaskes1` tidak ada. | **TERUJI (Simulasi) / FAIL (APM)** |
| SEP duplikat | Di `/api/v1/simulasi/bpjs/sep`: terlindungi oleh `request_id` + hash + lock. Di `/api/v1/bpjs/sep` & `/admin/sep/generate`: **tidak ada proteksi duplikasi**. | **TERUJI (Simulasi) / FAIL (Live/Admin)** |
| Dokter tidak terdaftar / Poli tidak sesuai | Di `SimulationController::validateReferral`: dicek poli (`422`). Di `ApmController` & `AdminSepController`: hanya memakai daftar poli/dokter hardcoded. | **TERUJI (Simulasi) / FAIL (APM/Admin)** |
| API timeout / BPJS tidak dapat diakses | `BaseBridgingV3` timeout 60s -> `catch Throwable` -> `errorCode = 500`. Di `ExternalIntegrationResponder`, jika kredensial belum diset atau `findMock` null, tetap mencoba `URL_BPJS_V3`. | **NOT EXECUTED (Live)** |
| Signature salah / Response format salah | `validateResponse()` mendeteksi ketiadaan `metaData` -> `errorCode = 500`; `stringDecrypt()` diam-diam mengembalikan `{}` saat gagal dekripsi. | **NOT EXECUTED (Live)** |
| Pengiriman ulang request (Retry) | `ProcessBpjsMedicalRecordJob` gagal retry karena `$this->fail()`; `simrs:sync-antrol` crash saat dijalankan pada data JKN nyata; APM `catch (Throwable)` tidak punya retry. | **FAIL (Code Inspection)** |
| Klaim / INA-CBG | Modul E-Klaim / INA-CBG lokal tidak tersedia (hanya SATUSEHAT `ClaimBuilder` & monitoring klaim VClaim pasif). | **N/A (Modul Tidak Ada)** |
