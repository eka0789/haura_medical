# DATABASE AUDIT — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Sumber Bukti:** `database/migrations/` (17 file), `app/Models/` (8 model), `config/database.php`, inspeksi langsung `database/database.sqlite`, dan pencarian transaksi/locking pada `app/`.

---

## 1. Gambaran Umum Skema Database

- **Engine Default:** SQLite (`WAL` mode, `synchronous=normal`, `busy_timeout=5000`, `transaction_mode=IMMEDIATE`, `foreign_key_constraints=true` di `config/database.php:35-48`).
- **Total Migrasi:** 17 file.
- **Total Tabel Aktual di `database/database.sqlite`:** 18 tabel (17 tabel aplikasi/framework + tabel `migrations`).
- **Soft Deletes:** **0 tabel** memakai `softDeletes()`.
- **Enkripsi Kolom (At-Rest Encryption):** **0 model** memakai Eloquent cast `encrypted` atau `Crypt::encrypt*`.

### Tabel yang Absen Total (Gap SIMRS Operasional)
Tidak ada tabel untuk: `patients`, `doctors`/`practitioners`, `nurses`, `poliklinik`, `rooms`/`beds`, `visits`/`encounters`, `medical_records`/`soap_notes`, `vital_signs`, `diagnoses_icd10`, `procedures_icd9`, `prescriptions`, `medicines`, `medicine_batches`, `stock_movements`, `suppliers`, `purchase_orders`, `tariffs`, `invoices`, `payments`, `deposits`, `chart_of_accounts`, `journals`, `journal_entries`, maupun `audit_trails`.

---

## 2. Inventarisasi Tabel, Primary Key, Foreign Key, Index & Constraint

| # | Tabel | Rows (Lokal) | PK | Foreign Keys | Unique Constraints | Indexes Tambahan | Masalah Integritas / Kinerja |
|---|---|---:|---|---|---|---|---|
| 1 | `users` | 2 | `id` | — | `email` | — | `phone` tidak unik; `subscription_ends_at` tanpa index; `subscription_ends_at` ada di `$fillable` (`User.php:19`). |
| 2 | `password_reset_tokens` | 0 | `email` | — | PK `email` | — | Standar Laravel. |
| 3 | `sessions` | 11 | `id` | **Tidak ada FK** (`user_id` hanya integer nullable) | PK `id` | `user_id`, `last_activity` | Potensi orphan session saat user dihapus; payload tidak terenkripsi (`SESSION_ENCRYPT=false` di `.env.example`). |
| 4 | `cache` | 6 | `key` | — | PK `key` | `expiration` | Berbagi SQLite write-lock untuk rate limiter & kuota API. |
| 5 | `cache_locks` | 0 | `key` | — | PK `key` | `expiration` | Idem. |
| 6 | `jobs` | 0 | `id` | — | — | `['queue','reserved_at','available_at']` | Tidak ada worker container di `docker-compose.yml`. |
| 7 | `job_batches` | 0 | `id` | — | PK `id` | — | Standar Laravel. |
| 8 | `failed_jobs` | 0 | `id` | — | `uuid` | — | Standar Laravel. |
| 9 | `personal_access_tokens` | 0 | `id` | — | `token` (SHA-256) | `tokenable_type,tokenable_id`, `expires_at` | `config/sanctum.php:50` menyetel `expiration => null` (token tidak pernah expired). |
| 10 | `permissions` | 17 | `id` | — | `['name','guard_name']` | — | Standar Spatie. |
| 11 | `roles` | 6 | `id` | — | `['name','guard_name']` | — | Standar Spatie (`superadmin`, `bpjs`, `farmasi`, `pendaftaran`, `client`, `demo`). |
| 12 | `model_has_permissions` | 0 | Composite (`permission_id,model_id,model_type`) | `permission_id -> permissions.id (CASCADE)` | PK | `['model_id','model_type']` | Standar Spatie. |
| 13 | `model_has_roles` | 2 | Composite (`role_id,model_id,model_type`) | `role_id -> roles.id (CASCADE)` | PK | `['model_id','model_type']` | Standar Spatie. |
| 14 | `role_has_permissions` | 34 | Composite (`permission_id,role_id`) | `role_id -> roles.id`, `permission_id -> permissions.id` (CASCADE) | PK | — | Catatan: permission seperti `vclaim.*`, `apotek.*` di-seed, tetapi tidak pernah diperiksa di middleware/controller mana pun. |
| 15 | `satusehat_tokens` | 0 | `id` | — | **Tidak ada** | **Tidak ada** | Tidak ada unique/index di `environment`; setiap refresh me-`insert` baris baru tanpa cleanup; `token` disimpan **plaintext**. |
| 16 | `bpjs_medical_record_jobs` | 0 | `id` | — | **Tidak ada** | `encounter_id`, `patient_id`, `sep_no`, `status` | Tidak ada unique/idempotency constraint pada `(sep_no, bulan, tahun, jns_pelayanan)` -> duplikasi pengiriman MR dimungkinkan. |
| 17 | `bpjs_medical_record_payloads` | 0 | `id` | `job_id -> bpjs_medical_record_jobs.id (CASCADE)` | **Tidak ada** | `bpjs_response_code` | `job_id` tidak unik (1 job bisa punya banyak payload); menyimpan `bundle_json`, `normalized_bundle_json`, `gzip_payload` (plaintext/base64) di sebelah `encrypted_payload`. |
| 18 | `site_settings` | 0 | `id` | — | `key` (redundant `unique()->index()`) | — | Cache 300s di `SiteSetting`. |
| 19 | `payment_proofs` | 0 | `id` | `user_id -> users.id (CASCADE)`, `verified_by -> users.id (SET NULL)` | — | Tidak ada index eksplisit pada `status`, `created_at` | Cascade delete menghapus record DB saat user dihapus, meninggalkan file yatim di disk privat; tidak ada constraint anti-double-approve. |
| 20 | `gateway_logs` | 0 | `id` | `user_id -> users.id (SET NULL)` | — | `['created_at','status_code']`, `['user_id','created_at']`, `endpoint`, `service` | Menyimpan PII/PHI plaintext di `request_payload` & `response_summary`; bug cast `array` vs `json_encode` double-encoding; migrasi `2026_10_30_200000` tidak idempoten (menggeser +7 jam setiap kali dijalankan ulang). |
| 21 | `antreans` | 1 | `id` | — | `kode_booking` | `nomorkartu`, `nik`, `kodepoli`, `kodedokter`, `tanggalperiksa` | **Tidak ada** unique constraint `(tanggalperiksa, kodepoli, kodedokter, angkaantrean)` atau `(tanggalperiksa, kodepoli, nomorantrean)` -> race condition nomor antrean ganda! Tidak ada composite index `(tanggalperiksa, kodepoli, status)`. `nik`, `nomorkartu`, `nohp`, `norm` plaintext tanpa `$hidden`. |
| 22 | `simulation_records` | 0 | `id` | `user_id -> users.id (CASCADE)` | `['user_id','kind','external_id']`, `['user_id','kind','request_id']` | `['user_id','kind','allocation_scope']` | Desain terbaik di repo (unik & idempoten), namun tidak memiliki Eloquent Model (diakses via `DB::table`). |

---

## 3. Audit Model Eloquent (`app/Models/`)

1. **`Antrean` (`app/Models/Antrean.php`):** 34 kolom `$fillable`, `$hidden` kosong (`nik`, `nomorkartu`, `nohp`, `norm` terekspos saat serialisasi JSON!), `tanggalperiksa` tidak di-cast ke `date`, **0 relationship**.
2. **`GatewayLog` (`app/Models/GatewayLog.php`):** Mendefinisikan `'request_payload' => 'array'` dan `'response_summary' => 'array'` (L30-31). **Bug aktual:** `EnsureClientApiKey.php:178` dan `BpjsTesterPageController.php:125` mengoper hasil `json_encode(...)` (string) ke kolom `request_payload` sehingga mengalami **double JSON encoding**, dan `EnsureClientApiKey.php:179` mengoper raw substring 500 karakter ke `response_summary` yang menghasilkan **`null`** saat dibaca sebagai array cast.
3. **`SatuSehatToken` (`app/Models/SatuSehatToken.php`):** `$hidden` kosong (L11-23), `$timestamps = false`, kolom `token` tidak terenkripsi.
4. **`User` (`app/Models/User.php`):** Memasukkan `'subscription_ends_at'` ke `$fillable` (L19) — risiko privilege escalation jika ada binding input massal di masa depan.
5. **`PaymentProof` (`app/Models/PaymentProof.php`):** Menggunakan disk privat `local` (`storage/app/private/payment_proofs`), akses gambar dilindungi `PaymentProofImageController`.
6. **`BpjsMedicalRecordJob` & `BpjsMedicalRecordPayload`:** Relasi `hasMany` / `belongsTo` benar, namun payload JSON tidak di-cast atau dienkripsi at-rest.

---

## 4. Batas Transaksi, Locking, Race Condition & Idempotency

Pencarian di seluruh `app/` menunjukkan **hanya `SimulationController` yang menggunakan `DB::transaction` dan mekanisme locking** (`SimulationController.php:342-353, 393-403`). Seluruh modul operasional lainnya **TIDAK menggunakan transaksi database maupun row locking**:

1. **Race Condition Nomor Antrean & Kuota (`ApmController::daftarMandiri`, L272-307):**
   - Menghitung `$urutan = Antrean::where(...)->count() + 1` di luar transaksi/lock, lalu `Antrean::create(...)` tanpa unique constraint urutan. Dua pasien yang mendaftar bersamaan di kiosk akan mendapat `nomorantrean` dan `angkaantrean` **kembar**, serta dapat melampaui batas kuota.
   - Kode booking `APM` + `Str::random(4)` (L269) berpotensi collision tanpa mekanisme retry.
2. **Race Condition Check-In (`ApmController::checkIn`, L162-235):**
   - Tidak ada transaksi atau lock antara pengecekan `status === 'Check-In'`, fetch Mobile JKN -> `Antrean::create`, pemanggilan BPJS Task 3, dan update DB lokal. Request paralel berisiko duplikasi call Task 3 ke BPJS.
3. **Race Condition Perpanjangan Langganan (`AdminPaymentProofController::approve` L83-107 & `AdminClientController::extendSubscription` L145-160):**
   - Pola read-modify-write `$user->subscription_ends_at->addDays($days)` tanpa `DB::transaction` dan tanpa `lockForUpdate` memungkinkan eksekusi bersamaan memperpanjang masa aktif **2x lipat**, atau mengupdate status proof menjadi `approved` tanpa memperpanjang user jika `save()` gagal.
4. **Ketiadaan Transaksi & Idempotency di `BpjsMedicalRecordController` & `ProcessBpjsMedicalRecordJob`:**
   - `storeSnapshot()` (L279-309) membuat `BpjsMedicalRecordJob` dan `BpjsMedicalRecordPayload` secara terpisah tanpa transaksi.
   - Tidak ada idempotency key pada `insert()` / `dispatch()`; retry atau double submit membuat job duplikat untuk SEP yang sama.
5. **Token Stampede pada `App\Services\SatuSehat\OAuth2Client::getValidToken()` (L110-129):**
   - Tidak ada distributed/cache lock saat token kedaluwarsa, sehingga request konkuren akan memanggil `/accesstoken` berulang kali dan menyisipkan baris ganda ke `satusehat_tokens`.

---

## 5. Penyimpanan Data Sensitif (PHI / PII / Credentials)

- **PHI & PII Plaintext:**
  - `bpjs_medical_record_payloads` menyimpan full FHIR bundle JSON (`bundle_json`, `normalized_bundle_json`, `gzip_payload`, `request_json`, `response_json`) dalam plaintext/base64.
  - `antreans` menyimpan `nik`, `nomorkartu`, `nama_pasien`, `nohp`, `norm`, `nomor_sep` dalam plaintext.
  - `gateway_logs` menyimpan `request_payload` & `response_summary` (yang berisi `nik`, `noKartu`, `nama`, diagnosis) dalam plaintext tanpa masking.
- **OAuth Token Plaintext:**
  - `satusehat_tokens.token` (DB) dan `storage/framework/cache/satusehat_token.json` (file) menyimpan Bearer access token SATUSEHAT tanpa enkripsi.
- **SQLite Concurrency Risk:**
  - Di produksi (`deploy/docker-compose.yml`), satu file SQLite menangani write transaksi antrean, penulisan log API setiap request (`GatewayLog::create`), penulisan `cache` & `cache_locks` (rate limiter), `sessions`, dan `jobs`. Pada beban tinggi, antrean writer lock akan memicu `SQLITE_BUSY` setelah melewati `busy_timeout = 5000ms`.
