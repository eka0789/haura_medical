# API INVENTORY — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Sumber Bukti:** Output deterministik `php artisan route:list --json` (`Total: 132 routes`).

---

## 1. Ringkasan Route

| Grup Prefix | Jumlah Route | Middleware Utama | Status Autentikasi |
|---|---:|---|---|
| `/` & Halaman Publik (`landing`, `apm`, `display/antrean`, `poli/panggil*`, `login*`, `register*`, `downloads/postman-collection`, `robots.txt`, `sitemap.xml`, `error/{status}`, `sanctum/csrf-cookie`, `up`) | 18 | `web` (kecuali `/up` kosong) | Publik / Guest; **TEMUAN KRITIS: `/poli/panggil*` tanpa auth!** |
| `/client/*` & `/payment-proofs/*` | 4 | `web`, `auth` (+ throttle di POST) | Terautentikasi (`auth`, tanpa cek `subscribed`) |
| `/admin/*` (Superadmin-only) | 12 | `web`, `auth`, `subscribed`, `role:superadmin` | Superadmin |
| `/admin/*` (Non-Superadmin / Terbuka ke `client` & `demo`) | 14 | `web`, `auth`, `subscribed` | **TEMUAN KRITIS: `antrol-monitor*` & `sep*` terbuka ke `demo`/`client`!** |
| `/api/apm-api/*` | 7 | `api`, `throttle:120,1` | **TEMUAN KRITIS: Tanpa autentikasi (`client.api` tidak dipasang)!** |
| `/api/v1` & `/api/v1/antrol/*` | 5 | `api`, `throttle:api`, `client.api` | Sanctum Bearer / `X-API-KEY` (`antrol/*` stub kosong) |
| `/api/v1/apm/*` | 6 | `api`, `throttle:api`, `client.api` | Sanctum Bearer / `X-API-KEY` |
| `/api/v1/bpjs/*` | 37 | `api`, `throttle:api`, `client.api` | Sanctum Bearer / `X-API-KEY` |
| `/api/v1/satu-sehat/*` | 16 | `api`, `throttle:api`, `client.api` | Sanctum Bearer / `X-API-KEY` |
| `/api/v1/simulasi/*` | 12 | `api`, `SimulationResponse`, `throttle:api`, `client.api` | Sanctum Bearer / `X-API-KEY` |
| Fallback `/api/v1/{fallbackPlaceholder}` | 1 | `api`, `throttle:api`, `client.api` | Sanctum Bearer / `X-API-KEY` |
| **Total** | **132** | — | — |

---

## 2. Daftar Lengkap Seluruh Route API (`/api/*` — 84 Routes)

### A. Public Unauthenticated APM Kiosk & Display API (`/api/apm-api/*`)
| Method | URI | Controller / Action | Middleware | Validasi Request | Status Auth |
|---|---|---|---|---|---|
| `POST` | `/api/apm-api/search-peserta` | `ApmController@searchPeserta` | `api, throttle:120,1` | Manual (`nomor` required) | **TIDAK ADA AUTH** |
| `GET\|HEAD` | `/api/apm-api/jadwal-hari-ini` | `ApmController@jadwalHariIni` | `api, throttle:120,1` | Tidak ada | **TIDAK ADA AUTH** |
| `POST` | `/api/apm-api/check-in` | `ApmController@checkIn` | `api, throttle:120,1` | Inline (`kodebooking`) | **TIDAK ADA AUTH** |
| `POST` | `/api/apm-api/daftar-mandiri` | `ApmController@daftarMandiri` | `api, throttle:120,1` | Inline (`jenispasien`, dll) | **TIDAK ADA AUTH** |
| `POST` | `/api/apm-api/update-task` | `ApmController@updateTask` | `api, throttle:120,1` | Inline (`kodebooking`, `taskid 1-7`) | **TIDAK ADA AUTH** |
| `GET\|HEAD` | `/api/apm-api/status-antrean` | `ApmController@statusAntrean` | `api, throttle:120,1` | Tidak ada | **TIDAK ADA AUTH** |
| `GET\|HEAD` | `/api/apm-api/display-state` | `DisplayAntreanController@state` | `api, throttle:120,1` | Tidak ada | **TIDAK ADA AUTH** |

### B. Gateway Root, Antrol Stub & APM Authenticated (`/api/v1/*`)
| Method | URI | Controller / Action | Middleware | Status |
|---|---|---|---|---|
| `GET\|HEAD` | `/api/v1` | Closure | `api, throttle:api, client.api` | Aktif (health/info) |
| `GET\|HEAD` | `/api/v1/antrol/antrean` | `AntreanRsController@index` | `api, throttle:api, client.api` | **STUB (`data: []`)** |
| `GET\|HEAD` | `/api/v1/antrol/poli` | `AntreanRsController@poli` | `api, throttle:api, client.api` | **STUB (`data: []`)** |
| `GET\|HEAD` | `/api/v1/antrol/dokter` | `AntreanRsController@dokter` | `api, throttle:api, client.api` | **STUB (`data: []`)** |
| `GET\|HEAD` | `/api/v1/antrol/jadwal-dokter` | `AntreanRsController@jadwalDokter` | `api, throttle:api, client.api` | **STUB (`data: []`)** |
| `POST` | `/api/v1/apm/search-peserta` | `ApmController@searchPeserta` | `api, throttle:api, client.api` | Aktif (bug `queryListRujukanFaskes1`) |
| `GET\|HEAD` | `/api/v1/apm/jadwal-hari-ini` | `ApmController@jadwalHariIni` | `api, throttle:api, client.api` | Hardcoded catalog |
| `POST` | `/api/v1/apm/check-in` | `ApmController@checkIn` | `api, throttle:api, client.api` | Aktif (race condition) |
| `POST` | `/api/v1/apm/daftar-mandiri` | `ApmController@daftarMandiri` | `api, throttle:api, client.api` | Aktif (race condition) |
| `POST` | `/api/v1/apm/update-task` | `ApmController@updateTask` | `api, throttle:api, client.api` | Aktif (tanpa state lock) |
| `GET\|HEAD` | `/api/v1/apm/status-antrean` | `ApmController@statusAntrean` | `api, throttle:api, client.api` | Aktif |

### C. BPJS VClaim, Referensi, Rujukan, Surat Kontrol, SPRI & Rekam Medis (`/api/v1/bpjs/*` — 37 Routes)
Semua menggunakan middleware `api, throttle:api, client.api`:

| Method | URI | Action | FormRequest |
|---|---|---|---|
| `GET\|HEAD` | `/api/v1/bpjs/peserta` | `BpjsVClaimController@peserta` | `PesertaRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/sep` | `BpjsVClaimController@cariSep` | `SearchSepRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/sep-riwayat` | `BpjsVClaimController@historyPelayananPeserta` | `HistoryPelayananPesertaRequest` |
| `POST` | `/api/v1/bpjs/sep` | `BpjsVClaimController@insertSep` | `InsertSepRequest` |
| `PUT` | `/api/v1/bpjs/sep` | `BpjsVClaimController@updateSep` | `UpdateSepRequest` |
| `DELETE` | `/api/v1/bpjs/sep` | `BpjsVClaimController@hapusSep` | `DeleteSepRequest` |
| `PUT` | `/api/v1/bpjs/sep/checkout` | `BpjsVClaimController@checkoutSep` | `CheckOutSepRequest` |
| `POST` | `/api/v1/bpjs/sep/pengajuan` | `BpjsVClaimController@pengajuanSep` | `PengajuanSepRequest` |
| `POST` | `/api/v1/bpjs/sep/approval` | `BpjsVClaimController@approvalSep` | `ApprovalSepRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/monitoring-kunjungan` | `BpjsVClaimController@monitoringKunjungan` | `MonitoringKunjunganRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/monitoring-klaim` | `BpjsVClaimController@monitoringKlaim` | `MonitoringKlaimRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/referensi/poli` | `BpjsReferensiController@poli` | `KeywordRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/referensi/diagnosa` | `BpjsReferensiController@diagnosa` | `KeywordRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/referensi/faskes` | `BpjsReferensiController@faskes` | `FaskesRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/referensi/dokter-dpjp` | `BpjsReferensiController@dokterDpjp` | `DokterDpjpRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/referensi/provinsi` | `BpjsReferensiController@provinsi` | — |
| `GET\|HEAD` | `/api/v1/bpjs/referensi/kabupaten` | `BpjsReferensiController@kabupaten` | `KabupatenRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/referensi/kecamatan` | `BpjsReferensiController@kecamatan` | `KecamatanRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/referensi/prosedur` | `BpjsReferensiController@prosedur` | `KeywordRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/rekam-medis/resources` | `BpjsMedicalRecordController@resources` | — |
| `GET\|HEAD` | `/api/v1/bpjs/rekam-medis/resources/{resource}` | `BpjsMedicalRecordController@resourceDetail` | — |
| `GET\|HEAD` | `/api/v1/bpjs/rekam-medis/history` | `BpjsMedicalRecordController@history` | — |
| `POST` | `/api/v1/bpjs/rekam-medis/preview` | `BpjsMedicalRecordController@preview` | `MedicalRecordPreviewRequest` |
| `POST` | `/api/v1/bpjs/rekam-medis/insert` | `BpjsMedicalRecordController@insert` | `MedicalRecordPreviewRequest` |
| `POST` | `/api/v1/bpjs/rekam-medis/dispatch` | `BpjsMedicalRecordController@dispatch` | `MedicalRecordPreviewRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/rujukan/list` | `BpjsRujukanController@list` | `ListRujukanRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/rujukan/detail` | `BpjsRujukanController@detail` | `DetailRujukanRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/rujukan/jumlah-sep` | `BpjsRujukanController@jumlahSep` | `JumlahSepRujukanRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/surat-kontrol/sep` | `BpjsSukonController@cariSep` | `SearchSepSuratKontrolRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/surat-kontrol/detail` | `BpjsSukonController@cariSuratKontrol` | `SearchSuratKontrolRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/surat-kontrol/list` | `BpjsSukonController@listRencanaKontrol` | `ListRencanaKontrolRequest` |
| `GET\|HEAD` | `/api/v1/bpjs/surat-kontrol/list-tanggal` | `BpjsSukonController@listRencanaKontrolByTanggal` | `ListRencanaKontrolTanggalRequest` |
| `POST` | `/api/v1/bpjs/surat-kontrol/insert` | `BpjsSukonController@insertSuratKontrol` | `InsertSuratKontrolRequest` |
| `POST` | `/api/v1/bpjs/surat-kontrol/update` | `BpjsSukonController@updateSuratKontrol` | `UpdateSuratKontrolRequest` |
| `DELETE` | `/api/v1/bpjs/surat-kontrol` | `BpjsSukonController@hapusSuratKontrol` | `DeleteSuratKontrolRequest` |
| `POST` | `/api/v1/bpjs/spri/insert` | `BpjsSukonController@insertSpri` | `InsertSpriRequest` |
| `POST` | `/api/v1/bpjs/spri/update` | `BpjsSukonController@updateSpri` | `UpdateSpriRequest` |

### D. SATUSEHAT FHIR (`/api/v1/satu-sehat/*` — 16 Routes)
Semua memakai `api, throttle:api, client.api`:

| Method | URI | Action | FormRequest | Stack |
|---|---|---|---|---|
| `GET\|HEAD` | `/api/v1/satu-sehat/token` | `TokenController@index` | — | **Stack B (`Services\SatuSehat`)** |
| `POST` | `/api/v1/satu-sehat/encounter/send` | `EncounterController@send` | `SendEncounterRequest` | **Stack B (`Services\SatuSehat`)** |
| `POST` | `/api/v1/satu-sehat/condition/send` | `ConditionController@send` | `SendConditionRequest` | Stack A (`SatuSehatManager`) |
| `POST` | `/api/v1/satu-sehat/observation/send` | `ObservationController@send` | `SendObservationRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/procedure/send` | `ProcedureController@send` | `SendProcedureRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/service-request/send` | `ServiceRequestController@send` | `SendServiceRequestRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/coverage/send` | `CoverageController@send` | `SendCoverageRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/account/send` | `AccountController@send` | `SendAccountRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/charge-item/send` | `ChargeItemController@send` | `SendChargeItemRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/invoice/send` | `InvoiceController@send` | `SendInvoiceRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/claim/send` | `ClaimController@send` | `SendClaimRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/allergy-intolerance/send` | `AllergyIntoleranceController@send` | `SendAllergyIntoleranceRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/medication-request/send` | `MedicationRequestController@send` | `SendMedicationRequestRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/medication-dispense/send` | `MedicationDispenseController@send` | `SendMedicationDispenseRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/diagnostic-report/send` | `DiagnosticReportController@send` | `SendDiagnosticReportRequest` | Stack A |
| `POST` | `/api/v1/satu-sehat/immunization/send` | `ImmunizationController@send` | `SendImmunizationRequest` | Stack A |

### E. Simulator Stateful API (`/api/v1/simulasi/*` — 12 Routes, incl. fallback)
Middleware: `api, SimulationResponse, throttle:api, client.api`:
- `GET /api/v1/simulasi/bpjs/peserta` -> `SimulationController@peserta`
- `GET /api/v1/simulasi/bpjs/rujukan/detail` -> `SimulationController@rujukanDetail`
- `GET /api/v1/simulasi/bpjs/rujukan/list` -> `SimulationController@rujukanList`
- `POST /api/v1/simulasi/bpjs/sep` -> `SimulationController@sepCreate`
- `GET /api/v1/simulasi/bpjs/sep` -> `SimulationController@sepRead`
- `PUT /api/v1/simulasi/bpjs/sep` -> `SimulationController@sepUpdate`
- `DELETE /api/v1/simulasi/bpjs/sep` -> `SimulationController@sepCancel`
- `POST /api/v1/simulasi/antrol/antrean` -> `SimulationController@antreanCreate`
- `GET /api/v1/simulasi/antrol/antrean` -> `SimulationController@antreanRead`
- `POST /api/v1/simulasi/antrol/task` -> `SimulationController@task`
- `POST /api/v1/simulasi/antrol/batal` -> `SimulationController@antreanCancel`
- `GET /api/v1/simulasi/{fallbackPlaceholder}` -> Closure 404
- `GET /api/v1/{fallbackPlaceholder}` -> Closure 404

---

## 3. Daftar Lengkap Route Web (`routes/web.php` — 48 Routes)

| Grup | Route & Method | Name | Middleware | Controller / Action |
|---|---|---|---|---|
| Publik | `GET /` | `landing` | `web` | Closure (Inertia `Landing`) |
| Publik | `GET /apm` | `apm.kiosk` | `web` | `ApmKioskPageController@index` |
| Publik | `GET /display/antrean` | `display.antrean` | `web` | `DisplayAntreanController@index` |
| **Publik (BERMASALAH)** | `GET /poli/panggil`, `POST /poli/panggil/{antrean}/panggil`, `POST /poli/panggil/{antrean}/selesai` | `poli.panggil`, `.call`, `.done` | `web` (**NO AUTH!**) | `PoliPanggilController` |
| Guest | `GET /login`, `POST /login` | `login`, `login.store` | `web, guest` (+ `throttle:login`) | `AdminAuthController@create/store` |
| Guest | `POST /demo-login` | `login.demo` | `web, guest, throttle:demo` | `AdminAuthController@demoLogin` |
| Guest | `GET /register`, `POST /register` | `register`, `register.store` | `web, guest` (+ `throttle:register`) | `ClientAuthController@create/store` |
| Utilitas | `GET /error/{status}`, `/robots.txt`, `/sitemap.xml`, `/downloads/postman-collection`, `/sanctum/csrf-cookie`, `/up` | `downloads.postman`, `sanctum.csrf-cookie` | `web` (`/up` kosong) | Closures / `PostmanCollectionController` |
| Client Auth | `GET /client/dashboard`, `POST /client/api-keys/regenerate`, `POST /client/payment-proofs`, `GET /payment-proofs/{paymentProof}/image` | `client.dashboard`, `client.api-keys.regenerate`, `client.payment-proofs.store`, `payment-proofs.image` | `web, auth` (+ `throttle`) | `ClientDashboardController`, `ClientPaymentProofController`, `PaymentProofImageController` |
| Admin (Subscribed) | `GET /admin` | `admin.home` | `web, auth, subscribed` | Closure redirect |
| **Admin (TANPA `role:superadmin`!)** | `GET /admin/antrol-monitor`, `POST /admin/antrol-monitor/{antrean}/advance-task`, `GET /admin/sep`, `POST /admin/sep/search`, `POST /admin/sep/generate` | `admin.antrol-monitor*`, `admin.sep*` | `web, auth, subscribed` (**BOLEH DEMO/CLIENT!**) | `AdminAntrolMonitorController`, `AdminSepController` |
| Admin Tester | `GET /admin/bpjs-tester`, `POST /admin/bpjs-tester/{encrypt,decrypt,log-simulation}`, `GET /admin/bpjs-medical-record`, `GET /admin/satusehat-tester`, `GET /admin/version`, `GET /admin/version/check`, `POST /logout` | `admin.bpjs-tester*`, `admin.bpjs-medical-record`, `admin.satusehat-tester`, `admin.version*`, `logout` | `web, auth, subscribed` (+ `throttle:simulation`) | `BpjsTesterPageController`, `BpjsMedicalRecordPageController`, `SatuSehatTesterPageController`, `AdminVersionController`, `AdminAuthController@destroy` |
| Superadmin | `GET /admin/dashboard`, `GET /admin/clients`, `POST /admin/clients/{user}/{extend,set-trial,revoke-tokens}`, `DELETE /admin/clients/{user}`, `POST /admin/payment-proofs`, `POST /admin/payment-proofs/{paymentProof}/{approve,reject}`, `DELETE /admin/payment-proofs/{paymentProof}`, `GET /admin/pricing`, `POST /admin/pricing` | `admin.dashboard`, `admin.clients*`, `admin.payment-proofs*`, `admin.pricing*` | `web, auth, subscribed, role:superadmin` (+ `throttle:uploads`) | `AdminDashboardController`, `AdminClientController`, `AdminPaymentProofController`, `AdminPricingSettingController` |

---

## 4. Controller API Tidak Ter-route (Dead / Dormant Code)
1. `app/Http/Controllers/Api/AuthController.php` — berbahaya (`register()` assign `superadmin`).
2. `app/Http/Controllers/Api/UserManagementController.php` — berbahaya (tanpa authz).
3. `app/Http/Controllers/Api/ApotekController.php` — stub kosong.
4. `app/Http/Controllers/Api/DashboardController.php` — stub kosong.
5. `app/Http/Controllers/Api/VClaimController.php` — stub kosong.
6. `BpjsVClaimController::riwayatSep()` — method ada, route memakai `historyPelayananPeserta`.
