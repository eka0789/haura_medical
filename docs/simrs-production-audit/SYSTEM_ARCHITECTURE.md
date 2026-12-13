# SYSTEM ARCHITECTURE — SIMRS GATEWAY ("HAURA MEDICAL")

**Tanggal Audit:** 2026-12-13  
**Scope:** Arsitektur aktual yang ditemukan di `app/`, `bootstrap/`, `config/`, `routes/`, `resources/js/`, dan `deploy/`.

---

## 1. Arsitektur Aktual vs Blueprint Dokumentasi

Dokumen internal `docs/architecture-blueprint.md` merekomendasikan pemisahan lapisan `Domain/`, `Application/`, `Infrastructure/`, dan `Http/`, serta satu client HTTP terpadu. **Pada implementasi aktual**, struktur tersebut belum diadopsi:
- Aplikasi berjalan dengan arsitektur monolitik Laravel 12 + Inertia Vue 3 (SSR tidak diaktifkan).
- Terdapat **duplikasi dan fragmentasi komponen** pada integrasi SATUSEHAT (`App\SatuSehat\*` vs `App\Services\SatuSehat\*`) dan inkonsistensi pola bridging pada BPJS (`ExternalIntegrationResponder` pada VClaim/Rujukan/Sukon/Referensi vs akses langsung di `BpjsMedicalRecordController`, `ApmController`, `AdminSepController`, `PoliPanggilController`, dan `AdminAntrolMonitorController`).
- Beberapa controller API (`AntreanRsController`, `ApotekController`, `VClaimController`, `AuthController`, `UserManagementController`, `DashboardController`) merupakan stub kosong atau legacy unrouted code.

---

## 2. Peta Komponen Sistem

```mermaid
flowchart TB
    subgraph ClientSide["Klien & Pengguna Rumah Sakit"]
        EMR["SIMRS Eksternal / Postman Client"]
        Browser["Browser Admin / Client / Tester"]
        Kiosk["Layar Sentuh APM (/apm)"]
        TV["Display TV Antrean (/display/antrean)"]
        PoliUI["Layar Panggil Poli (/poli/panggil)"]
    end

    subgraph Edge["Edge / Reverse Proxy (deploy.sh)"]
        CF["Cloudflare / Nginx Host (:443)"]
        Docker["Docker Container (127.0.0.1:8090 -> :8080)<br/>Nginx + PHP 8.4-FPM"]
    end

    subgraph App["Laravel 12 Monolith"]
        MW["Middleware: SecurityHeaders, HandleInertia,<br/>EnsureClientApiKey, EnsureActiveSubscription,<br/>SimulationResponse, RateLimiter"]
        WebCtrl["Web Controllers (19)<br/>Admin, Client, APM, Display, Poli, Tester"]
        ApiCtrl["API Controllers (30)<br/>BPJS VClaim/Sukon/MR, SATUSEHAT, APM, Simulasi"]
        SyncCmd["CLI Sync: simrs:sync-antrol (BUGGY)"]
        JobQ["Queue Job: ProcessBpjsMedicalRecordJob"]
    end

    subgraph Services["Integration Services"]
        BPJSSvc["BaseBridgingV3 / BridgingV3 / AntrianBridgingService<br/>(verify=false, HMAC-SHA256, AES-256-CBC, LZString)"]
        MockReg["BpjsMockRegistry & SimulationController"]
        SS_A["SATUSEHAT Stack A: App\SatuSehat\*<br/>(cURL HttpClient + JSON File TokenStore)"]
        SS_B["SATUSEHAT Stack B: App\Services\SatuSehat\*<br/>(Laravel Http + DB satusehat_tokens)"]
    end

    subgraph Storage["Persistence (Single SQLite File + Local Disk)"]
        SQLite[("SQLite WAL<br/>Tables + Sessions + Cache + Jobs + GatewayLogs")]
        Disk["Local Private Disk<br/>(payment_proofs, satusehat_token.json)"]
    end

    subgraph External["Sistem Eksternal"]
        BPJS["Server BPJS Kesehatan<br/>(VClaim, Antrol, e-Rekam Medis)"]
        SS["Server Kemenkes SATUSEHAT<br/>(OAuth2 & FHIR R4)"]
        GH["GitHub API (Version Check)"]
    end

    EMR --> CF --> Docker --> MW --> ApiCtrl
    Browser --> CF
    Kiosk --> CF
    TV --> CF
    PoliUI --> CF
    CF --> WebCtrl

    ApiCtrl --> MockReg
    ApiCtrl --> BPJSSvc --> BPJS
    ApiCtrl --> SS_A --> SS
    ApiCtrl --> SS_B --> SS
    ApiCtrl --> JobQ -.->|"QUEUE_CONNECTION=database<br/>(No worker in docker-compose)"| SQLite
    WebCtrl --> GH
    WebCtrl --> BPJSSvc
    MW --> SQLite
    WebCtrl --> SQLite
    WebCtrl --> Disk
    SyncCmd -.->|"Broken method signature"| BPJSSvc
```

---

## 3. Diagram Alur Data Kritis

### A. Alur Request API Gateway (`/api/v1/*`) & Kuota
```mermaid
sequenceDiagram
    participant C as API Client
    participant RL as Throttle:api (120/min/client)
    participant Auth as EnsureClientApiKey
    participant DB as SQLite (cache & gateway_logs)
    participant Resp as ExternalIntegrationResponder
    participant BPJS as BPJS Server

    C->>RL: Request + Bearer / X-API-KEY
    RL->>Auth: Resolve PersonalAccessToken (cached on request)
    alt No Token & !runningUnitTests()
        Auth->>DB: Log 401 ke gateway_logs (+ IP fail counter)
        Auth-->>C: 401 JSON
    else Valid Token
        Auth->>DB: Cache::increment(client_req_{id}_{date})
        alt Trial & usedToday > pricing_trial_limit
            Auth->>DB: Cache::decrement + Log 429
            Auth-->>C: 429 daily_quota_exceeded
        else Allowed
            Auth->>Resp: Forward ke Controller
            alt X-Mock-Mode=true OR !isConfigured()
                Resp-->>C: Mock JSON (jika route ada di BpjsMockRegistry)
            else Live Mode
                Resp->>BPJS: HTTPS (verify=false!) + HMAC-SHA256
                BPJS-->>Resp: JSON + encrypted AES-256-CBC + LZString
                Resp-->>C: JSON + X-Target-* Debug Headers
            end
            Auth->>DB: GatewayLog::create (payload & response plaintext!)
        end
    end
```

### B. Alur Antrean APM Kiosk -> Poli Panggil -> Display TV -> BPJS Antrol
```mermaid
sequenceDiagram
    participant P as Pasien (APM Kiosk)
    participant API as /api/apm-api/* (UNAUTH!)
    participant DB as SQLite (antreans & cache)
    participant Poli as /poli/panggil (UNAUTH!)
    participant TV as /display/antrean
    participant BPJS as BPJS Antrol

    P->>API: POST /search-peserta (nomor, tipe)
    API->>BPJS: queryGetPeserta (queryListRujukanFaskes1 GAGAL/tdk ada!)
    P->>API: POST /daftar-mandiri atau /check-in
    Note over API,DB: Tanpa DB::transaction / lock! Rawannya nomor antrean ganda
    API->>DB: Insert/Update antreans (Task 1,2,3)
    API->>BPJS: tambahAntrean / updateWaktuAntrean (catch Throwable silently)
    Poli->>DB: POST /poli/panggil/{id}/panggil -> status='Dipanggil Poli', task4_waktu
    Poli->>DB: Cache::put('antrol_last_call', incl. nama_pasien)
    Poli->>BPJS: updateWaktuAntrean(Task 4) (catch Throwable silently)
    TV->>API: Polling GET /api/apm-api/display-state
    API-->>TV: active_poli + last_call (termasuk nama_pasien!)
```

### C. Alur Split SATUSEHAT (Stack A vs Stack B)
```mermaid
flowchart LR
    R1["GET /api/v1/satu-sehat/token<br/>POST /api/v1/satu-sehat/encounter/send"] -->|"Memakai config/services.php<br/>(SATUSEHAT_AUTH_DEV, CLIENTID_DEV)"| StackB["App\Services\SatuSehat\OAuth2Client<br/>+ EncounterSubmissionService"]
    StackB --> DBTok[("Tabel satusehat_tokens<br/>(Plaintext, no lock)")]
    StackB -->|"HTTP POST tanpa 401 retry"| SS_Srv["SATUSEHAT API"]

    R2["14 Endpoint FHIR Lainnya<br/>(Condition, Observation, Procedure, dll)"] -->|"Memakai config/satusehat.php<br/>(SATUSEHAT_DEV_AUTH_URL, DEV_CLIENT_ID)"| StackA["App\SatuSehat\SatuSehatManager<br/>+ FhirClient (cURL)"]
    StackA --> FileTok[("storage/framework/cache/satusehat_token.json<br/>(Plaintext JSON, LOCK_EX)")]
    StackA -->|"Retry 1x pada 401; tanpa retry 429/5xx"| SS_Srv
```

---

## 4. Ringkasan Celah Arsitektur Utama

1. **Mismatch antara Identitas Aplikasi ("SIMRS") dengan Realitas Kode (Bridging Gateway + Simulator):** Tidak ada bounded context untuk EMR/Klinis, Farmasi, Penunjang, Kasir, dan Akuntansi.
2. **Split Integration Architecture di SATUSEHAT:** Dua stack berbeda membaca environment variable dan token storage yang berbeda, mematahkan endpoint `/token` dan `/encounter/send` pada `.env.example` standar.
3. **Absennya Boundary Keamanan pada Modul Operasional Kiosk & Poli:** Endpoint `/api/apm-api/*` dan `/poli/panggil/*` terbuka ke publik tanpa autentikasi atau isolasi jaringan.
4. **Ketiadaan Asynchronous Reliability & Reconciliation Infrastructure:** `QUEUE_CONNECTION=database` tanpa worker di Docker, tidak ada tabel outbox/rekonsiliasi untuk SATUSEHAT maupun Antrol retry, serta `simrs:sync-antrol` rusak secara sintaks pemanggilan method.
5. **Single Point of Failure Persistence:** Seluruh data operasional, session, cache, rate-limit, queue job, dan log telemetry menumpuk pada satu file SQLite (`database.sqlite`).
