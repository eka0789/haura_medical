<?php

namespace Tests\Feature\Simrs;

use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\AiInteractionLog;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\Patient;
use App\Models\User;
use App\Services\Ai\PhiDeidentifier;
use App\Services\Simrs\PatientRegistrationService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SimrsAiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);
    }

    public function test_phi_deidentifier_scrubs_all_patient_identifiers(): void
    {
        $patient = new Patient([
            'medical_record_no' => 'RM-202612-0042',
            'nik' => '3273010101901234',
            'bpjs_no' => '0001827364599',
            'name' => 'Budi Hartono',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka Selatan No. 10 Jakarta',
        ]);

        $raw = 'Pasien Budi Hartono (RM-202612-0042) NIK 3273010101901234 BPJS 0001827364599 telp 081234567890 datang dengan demam.';
        $clean = PhiDeidentifier::deidentifyText($raw, $patient);

        $this->assertStringNotContainsString('Budi Hartono', $clean);
        $this->assertStringNotContainsString('3273010101901234', $clean);
        $this->assertStringNotContainsString('0001827364599', $clean);
        $this->assertStringNotContainsString('081234567890', $clean);
        $this->assertFalse(PhiDeidentifier::containsRawPhi($clean, $patient));
    }

    public function test_ai_clinical_endpoints_work_with_external_gemini_mock_and_fallback_and_enforce_rbac(): void
    {
        $reg = app(PatientRegistrationService::class);
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $kasir = User::where('email', 'kasir@simrs.local')->firstOrFail();
        $manajemen = User::where('email', 'manajemen@simrs.local')->firstOrFail();

        $bpjs = Insurer::where('code', 'BPJS')->firstOrFail();
        $patient = $reg->createOrFindPatient([
            'nik' => '3273010101906666',
            'name' => 'Rahasia Pasien AI',
            'gender' => 'female',
            'allergies' => ['penicillin'],
        ], $dokter);

        $visit = $reg->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'RAJAL',
            'poliklinik_id' => Poliklinik::where('code', 'INT')->value('id'),
            'doctor_id' => Doctor::firstOrFail()->id,
            'insurer_id' => $bpjs->id,
            'chief_complaint' => 'Demam dan batuk 3 hari',
        ], $dokter);

        // 1. Test Gemini provider with Http::fake() AND confirm zero PHI leaves hospital server
        config([
            'ai.enabled' => true,
            'ai.provider' => 'gemini',
            'ai.gemini.api_key' => 'fake-key-test',
            'ai.gemini.base_url' => 'https://gemini-mock.test/v1beta',
        ]);

        Http::fake([
            'https://gemini-mock.test/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'subjective' => 'Demam dan batuk sejak 3 hari lalu',
                                    'objective' => 'TD 120/80 mmHg, Suhu 38.2 C',
                                    'assessment' => 'ISPA Akut',
                                    'plan' => 'Paracetamol 3x500mg dan istirahat',
                                    'recommended_tests' => ['Darah Lengkap'],
                                    'confidence' => 0.92,
                                ]),
                            ]],
                        ],
                    ]],
                ], 200)
                ->push(['error' => 'unavailable'], 503),
        ]);

        $soapResp = $this->actingAs($dokter)->postJson("/simrs/ai/visits/{$visit->id}/soap-draft", [
            'notes' => 'Pasien Rahasia Pasien AI NIK 3273010101906666 mengeluh demam batuk 3 hari',
        ])->assertOk();

        $soapResp->assertJsonPath('status', 'SUCCESS')
            ->assertJsonPath('data.assessment', 'ISPA Akut');

        Http::assertSent(function ($req) {
            return str_contains($req->url(), 'gemini-mock.test')
                && ! str_contains($req->body(), 'Rahasia Pasien AI')
                && ! str_contains($req->body(), '3273010101906666');
        });

        $logId = $soapResp->json('log_id');
        $this->actingAs($dokter)->postJson("/simrs/ai/logs/{$logId}/decision", ['decision' => 'ACCEPTED'])
            ->assertOk()
            ->assertJsonPath('log.clinician_decision', 'ACCEPTED');

        // 2. Test automatic fallback when external AI is offline/503 (2nd call in sequence)
        $auditResp = $this->actingAs($dokter)->postJson("/simrs/ai/visits/{$visit->id}/casemix-audit")
            ->assertOk()
            ->assertJsonPath('status', 'FALLBACK');
        $this->assertNotEmpty($auditResp->json('data.pending_risks')); // Missing SEP + unlocked RME flagged

        // 3. Test CDSS Drug Safety: Penicillin cross-allergy + Warfarin+Ibuprofen MAJOR DDI
        config(['ai.provider' => 'deterministic']);
        $amox = Medicine::where('code', 'OBT-AMX500')->firstOrFail();
        $warf = Medicine::where('code', 'OBT-WARF2')->firstOrFail();
        $ibup = Medicine::where('code', 'OBT-IBUP400')->firstOrFail();

        $cdssResp = $this->actingAs($dokter)->postJson("/simrs/ai/visits/{$visit->id}/cdss-safety", [
            'medicine_ids' => [$amox->id, $warf->id, $ibup->id],
        ])->assertOk();

        $cdssResp->assertJsonPath('data.safe_to_prescribe', false)
            ->assertJsonPath('data.highest_severity', 'CRITICAL');

        // 4. Test IGD Triage/EWS AI Screener + Discharge Resume + Operations Forecast + Executive Copilot
        $this->actingAs($dokter)->postJson('/simrs/ai/triage-ews', [
            'chief_complaint' => 'Nyeri dada hebat dan sesak berat',
            'vitals' => ['bp_systolic' => 88, 'heart_rate' => 132, 'respiratory_rate' => 26, 'spo2' => 90],
        ])->assertOk()->assertJsonPath('data.recommended_triage', 'MERAH');

        $this->actingAs($dokter)->postJson("/simrs/ai/visits/{$visit->id}/discharge-resume")
            ->assertOk()
            ->assertJsonStructure(['data' => ['ringkasan_masuk', 'diagnosis_akhir', 'terapi_pulang']]);

        $this->actingAs($manajemen)->postJson('/simrs/ai/forecast-operations')
            ->assertOk()
            ->assertJsonStructure(['data' => ['bed_capacity_status', 'predicted_bor_48h_pct']]);

        $this->actingAs($manajemen)->postJson('/simrs/ai/executive-copilot', [
            'question' => 'Bagaimana BOR dan pendapatan bulan ini?',
        ])->assertOk()->assertJsonStructure(['data' => ['executive_answer', 'key_metrics']]);

        // 5. Negative RBAC Security Tests
        $this->actingAs($kasir)->postJson("/simrs/ai/visits/{$visit->id}/soap-draft", ['notes' => 'Test'])->assertForbidden();
        $this->actingAs($dokter)->postJson('/simrs/ai/executive-copilot', ['question' => 'Revenue?'])->assertForbidden();
        $this->actingAs($manajemen)->postJson("/simrs/ai/visits/{$visit->id}/cdss-safety", ['medicine_ids' => [$amox->id]])->assertForbidden();

        $this->assertGreaterThanOrEqual(5, AiInteractionLog::count());
    }

    public function test_ollama_on_premise_provider_works_without_external_cloud(): void
    {
        $reg = app(PatientRegistrationService::class);
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $visit = $reg->registerVisit([
            'nik' => '3273010101903333',
            'name' => 'Pasien OnPremise Ollama',
            'gender' => 'male',
            'visit_type' => 'RAJAL',
            'poliklinik_id' => Poliklinik::where('code', 'INT')->value('id'),
        ], $dokter);

        config([
            'ai.enabled' => true,
            'ai.provider' => 'ollama',
            'ai.ollama.base_url' => 'http://ollama-local.test:11434',
            'ai.ollama.model' => 'qwen2.5:7b',
        ]);

        Http::fake([
            'http://ollama-local.test:11434/api/chat' => Http::response([
                'message' => [
                    'content' => json_encode([
                        'subjective' => 'Sakit kepala tegang 2 hari',
                        'objective' => 'TD 120/80 mmHg',
                        'assessment' => 'Tension-type headache',
                        'plan' => 'Paracetamol 500mg prn',
                        'recommended_tests' => [],
                        'confidence' => 0.91,
                    ]),
                ],
            ], 200),
        ]);

        $res = $this->actingAs($dokter)->postJson("/simrs/ai/visits/{$visit->id}/soap-draft", [
            'notes' => 'Pasien Pasien OnPremise Ollama NIK 3273010101903333 sakit kepala 2 hari',
        ])->assertOk();

        $res->assertJsonPath('status', 'SUCCESS')
            ->assertJsonPath('provider', 'ollama')
            ->assertJsonPath('data.assessment', 'Tension-type headache');

        Http::assertSent(fn ($req) => str_contains($req->url(), 'ollama-local.test:11434/api/chat')
            && ! str_contains($req->body(), '3273010101903333'));
    }
}
