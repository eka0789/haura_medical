# SATUSEHAT INTEGRATION AUDIT — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Sumber Bukti:** `app/SatuSehat/**`, `app/Services/SatuSehat/**`, `app/Http/Controllers/Api/SatuSehat/**`, `app/Http/Requests/SatuSehat/**`, `config/satusehat.php`, `config/services.php`, `.env.example`.

---

## 1. Status Implementasi & Temuan Arsitektur Kritis (`CRIT-08`)

Integrasi SATUSEHAT di repositori ini **terbelah menjadi dua implementasi paralel yang tidak kompatibel**:

| Aspek | Stack A (`App\SatuSehat\*` via `SatuSehatServiceProvider`) | Stack B (`App\Services\SatuSehat\*`) |
|---|---|---|
| **Endpoint yang Memakai** | **14 endpoint FHIR POST** (`Condition`, `Observation`, `Procedure`, `ServiceRequest`, `Coverage`, `Account`, `ChargeItem`, `Invoice`, `Claim`, `AllergyIntolerance`, `MedicationRequest`, `MedicationDispense`, `DiagnosticReport`, `Immunization`) | **2 endpoint** (`GET /api/v1/satu-sehat/token` dan `POST /api/v1/satu-sehat/encounter/send`) |
| **Sumber Konfigurasi** | `config/satusehat.php` -> `SATUSEHAT_DEV_AUTH_URL`, `SATUSEHAT_DEV_FHIR_URL`, `SATUSEHAT_DEV_CLIENT_ID`, `SATUSEHAT_DEV_CLIENT_SECRET`, `SATUSEHAT_DEV_ORG_ID` | `config/services.php:66-80` -> `SATUSEHAT_AUTH_DEV`, `SATUSEHAT_FHIR_DEV`, `SATUSEHAT_CLIENTID_DEV`, `SATUSEHAT_CLIENTSECRET_DEV`, `SATUSEHAT_ORGID_DEV` |
| **Kesesuaian dengan `.env.example`** | Cocok dengan `.env.example:89-102` (kecuali `fhir_url` default ke `api-satusehat-stg` sementara `auth_url` ke `api-satusehat-dev`!) | **TIDAK COCOK** dengan `.env.example` -> Melempar exception `"Add your organization_id in the environment first"` saat dijalankan dengan `.env` standar! |
| **Penyimpanan Token** | File JSON `storage/framework/cache/satusehat_token.json` (`TokenStore`) — **plaintext** | Tabel database `satusehat_tokens` (`SatuSehatToken`) — **plaintext**, tanpa lock/unique index |
| **HTTP Client & Auto-Refresh 401** | Raw PHP cURL (`App\SatuSehat\Http\HttpClient`), retry 1x pada HTTP 401 (`FhirClient.php:47-52`) | Laravel `Http::`, **TIDAK** me-refresh token pada HTTP 401 (`EncounterSubmissionService.php:69-75`) |

**Dead Code Terkonfirmasi:**
- `App\SatuSehat\FHIR\EncounterBuilder` (`243` baris) dan `SatuSehatManager::encounter()` tidak pernah dipanggil oleh endpoint mana pun (tertutup oleh `App\Services\SatuSehat\FHIR\Encounter`).
- `SatuSehatFacade`, `SatuSehatManager::findPatientByNik()`, `FhirClient::get()`, dan `FhirClient::put()` tidak pernah dipanggil.

---

## 2. Audit OAuth2 & Manajemen Token

1. **Token Acquisition & Caching:**
   - Stack A (`App\SatuSehat\Auth\OAuth2Client`): Mengirim `POST {auth_url}/accesstoken?grant_type=client_credentials` dengan `client_id` & `client_secret`, menyimpan token dengan buffer `-60s` dan `LOCK_EX` ke file JSON. **Kelemahan:** Tidak ada cache lock lintas proses saat refresh (token stampede masih mungkin saat cache expired), dan file JSON di `storage/framework/cache/` tidak terenkripsi.
   - Stack B (`App\Services\SatuSehat\OAuth2Client`): Menyisipkan baris baru ke `satusehat_tokens` setiap kali token diambil tanpa `updateOrCreate` dan tanpa lock; tidak memeriksa `$response->successful()` (L58-79); tidak melakukan retry 401 di `EncounterSubmissionService`.
2. **Environment Dev vs Staging vs Prod Bug:**
   - `config/satusehat.php:7-8` dan `.env.example:90-91` menyetel `SATUSEHAT_DEV_AUTH_URL` ke `api-satusehat-dev.dto.kemkes.go.id` tetapi `SATUSEHAT_DEV_FHIR_URL` ke `api-satusehat-stg.dto.kemkes.go.id` (mencampur domain `dev` dan `stg`, yang menggunakan pasangan kredensial/token berbeda di SATUSEHAT).
   - `config/satusehat.php` & `config/services.php` hanya membaca `DEV` dan `PROD` — **tidak ada** profile terpisah `STG` sebagaimana standar Kemenkes.

---

## 3. Audit Mapping FHIR R4, Terminology & Resource References

### A. Resource Wajib SATUSEHAT yang Belum Ada (0 Endpoint / 0 Builder)
- `Organization` (hanya memakai string `org_id` dari `.env`)
- `Location` (hanya menerima string `location_id` mentah)
- `Practitioner` (tidak ada sinkronisasi/lookup NIK Nakes)
- `PractitionerRole`
- `Patient` (tidak ada endpoint registrasi/lookup IHS Patient; `findPatientByNik()` adalah dead code)
- `Composition` (tidak ada di modul SATUSEHAT)
- `Medication` (hanya tersedia sebagai `contained` resource di `MedicationRequest` & `MedicationDispense`)

### B. Temuan Bug & Ketidakpatuhan pada 15 Resource yang Ada
1. **`Encounter` (`App\Services\SatuSehat\FHIR\Encounter.php` — Aktif):**
   - **Bug L184:** Selalu mengirim `'status' => 'arrived'` meskipun `inprogress`/`finished` sudah diisi.
   - **Bug L205:** `participant[0].individual.display` diisi `$nama_unit` (nama poli), bukan nama dokter.
   - **Bug L81 & L209-211:** `period.end` diset ke `$this->encounter['period']['end']` tetapi tidak pernah dimasukkan ke array output `$array['period']`.
   - **Hardcode L220-231:** `ServiceClass` di-hardcode `'reguler'` (tidak mendukung VIP/Kelas 1/2/3/Eksekutif).
2. **`AllergyIntoleranceSubmissionService.php:25` (`HIGH-06`):**
   - Memanggil `$builder->setOnsetDateTime(DateHelper::safeDateTime(...))`, sementara `setOnsetDateTime(string $dateTime)` mewajibkan `string` non-null -> **Fatal `TypeError`** jika tanggal gagal di-parse (`1970-01-01`).
3. **`ConditionSubmissionService.php:30`:**
   - Memanggil `$builder->toArray()` bukan `json()`, mengirim `"onsetDateTime": null, "recordedDate": null` ke SATUSEHAT yang ditolak validator FHIR R4.
4. **`MedicationRequestBuilder.php:82` & `SendMedicationRequestRequest.php:22`:**
   - `dosageInstruction.route` memakai sistem `http://www.whocc.no/atc` (klasifikasi obat ATC, salah — seharusnya SNOMED-CT / Kemkes `route`), `requester` boleh `nullable` padahal wajib (`1..1`) di SATUSEHAT, dan `manufacturer` selalu `Organization/{$this->orgId}`.
5. **`DiagnosticReportBuilder.php:8-24`:**
   - `category` untuk `'LAB'`, `'RAD'`, `'PAT'` memakai system `'http://loinc.org'` (salah — seharusnya `http://terminology.hl7.org/CodeSystem/v2-0074`).
6. **`ProcedureBuilder.php` & `ServiceRequestBuilder.php`:**
   - `ProcedureBuilder` hanya mendukung `http://snomed.info/sct` (tidak mendukung `ICD-9-CM`).
   - `ServiceRequestBuilder` hanya mendukung SNOMED-CT (tidak mendukung `LOINC` untuk order lab) dan tidak memiliki field `category`.
7. **`InvoiceBuilder.php:39`:**
   - `priceComponent.type` di-hardcode `'surcharge'` padahal komponen tarif dasar harusnya `'base'`.
8. **`ImmunizationBuilder.php`:**
   - Tidak menyertakan field wajib `primarySource` (boolean).
9. **`CoverageBuilder.php` & `ClaimBuilder.php`:**
   - `Config::credentials()` tidak memvalidasi `bpjs_org_id`. Jika `SATUSEHAT_*_BPJS_ORG_ID` kosong (default `.env.example:95`), payload menghasilkan referensi cacat `"Organization/"`.
10. **Raw Datetime & Unchecked Format:**
    - `AccountSubmissionService`, `ChargeItemSubmissionService`, `InvoiceSubmissionService`, `ClaimSubmissionService`, `MedicationRequestSubmissionService`, `MedicationDispenseSubmissionService`, `DiagnosticReportSubmissionService`, `ImmunizationSubmissionService` meneruskan tanggal mentah tanpa `DateHelper::safeDateTime()` (berisiko gagal validasi ISO-8601 +07:00).

---

## 4. Error Handling, Retry, Reconciliation & Skenario Uji

| Skenario Uji (Phase 3) | Status Implementasi di Kode | Status Pengujian |
|---|---|---|
| Token expired | Stack A retry 1x pada 401 (`FhirClient.php:47-52`); Stack B **GAGAL** (tidak ada retry 401). | **TERUJI (Mock)** di `SatuSehatIntegrationTest` hanya untuk Stack B caching. |
| Invalid token / HTTP 401 | Stack A flush & retry 1x; jika gagal lagi melempar `HttpException`. | **NOT EXECUTED (Live)** |
| Invalid FHIR resource / HTTP 400 | Mengembalikan error body JSON dari SATUSEHAT (kecuali payload mengandung field `null` yang seharusnya difilter). | **NOT EXECUTED (Live)** |
| Missing mandatory fields | `FormRequest` menangkap sebagian field kosong (`SatuSehatValidationTest`), tetapi beberapa field wajib FHIR masih nullable/tidak tervalidasi (mis. `requester`, `bpjs_org_id`). | **TERUJI (Parsial)** di `SatuSehatValidationTest` (hanya `Encounter`). |
| Patient not found / Encounter reference invalid | Tidak ada pre-check lokal maupun lookup otomatis `Patient`/`Encounter` ke SATUSEHAT. | **NOT EXECUTED (Live)** |
| HTTP 403 / HTTP 429 / HTTP 500 | **TIDAK ADA** retry dengan exponential backoff maupun penghormatan header `Retry-After`. | **NOT EXECUTED** |
| Network timeout / DNS error | `HttpClient` melempar `RuntimeException` -> **Unhandled HTTP 500** di semua 14 service Stack A; `EncounterSubmissionService` melempar `ConnectionException` -> **Unhandled HTTP 500**. | **FAIL (Code Inspection)** |
| Duplicate submission | **TIDAK ADA** idempotency key, resource mapping ID lokal, atau cek duplikasi -> submit ulang akan membuat duplikat/error di SATUSEHAT. | **FAIL (Code Inspection)** |
| Partial failure & Reconciliation | **TIDAK ADA** tabel log transaksi SATUSEHAT, status sinkronisasi per resource, queue worker, maupun mekanisme rekonsiliasi/monitoring. | **FAIL (Code Inspection)** |
