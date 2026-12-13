<?php

namespace Tests\Feature\Simrs;

use App\Jobs\ProcessBpjsMedicalRecordJob;
use App\Models\Antrean;
use App\Models\BpjsMedicalRecordJob;
use App\Models\IntegrationSyncLog;
use App\Services\Bpjs\BridgingV3;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Feature\Api\Concerns\InteractsWithBpjsTestConfig;
use Tests\TestCase;

class BpjsAndSatuSehatHardeningTest extends TestCase
{
    use InteractsWithBpjsTestConfig;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.satusehat.env' => 'DEV',
            'services.satusehat.auth_dev' => 'https://satusehat-auth.test/oauth2/v1',
            'services.satusehat.fhir_dev' => 'https://satusehat-fhir.test/fhir-r4/v1',
            'services.satusehat.client_id_dev' => 'cid',
            'services.satusehat.client_secret_dev' => 'csec',
            'services.satusehat.org_id_dev' => 'ORG-RS-01',
        ]);

        $this->actingAsApiClient();
    }

    public function test_satusehat_core_fhir_resources_and_sync_log_retry_work_end_to_end(): void
    {
        Http::fake([
            'https://satusehat-auth.test/*' => Http::response(['access_token' => 'tok-123', 'expires_in' => 3600], 200),
            'https://satusehat-fhir.test/fhir-r4/v1/Patient' => Http::response(['resourceType' => 'Patient', 'id' => 'PAT-SS-1'], 201),
            'https://satusehat-fhir.test/fhir-r4/v1/Practitioner' => Http::response(['resourceType' => 'Practitioner', 'id' => 'PRC-SS-1'], 201),
            'https://satusehat-fhir.test/fhir-r4/v1/Organization' => Http::response(['resourceType' => 'Organization', 'id' => 'ORG-SS-1'], 201),
            'https://satusehat-fhir.test/fhir-r4/v1/Location' => Http::response(['resourceType' => 'Location', 'id' => 'LOC-SS-1'], 201),
            'https://satusehat-fhir.test/fhir-r4/v1/Composition' => Http::sequence()
                ->push(['issue' => [['details' => ['text' => 'Server busy']]]], 500)
                ->push(['resourceType' => 'Composition', 'id' => 'CMP-SS-1'], 201),
        ]);

        $this->postJson('/api/v1/satu-sehat/patient/send', [
            'nik' => '3273010101900001',
            'name' => 'Ahmad Fauzi',
            'gender' => 'male',
            'birth_date' => '1990-01-01',
        ])->assertStatus(201)->assertJsonPath('response.satusehat_response.id', 'PAT-SS-1');

        $this->postJson('/api/v1/satu-sehat/practitioner/send', [
            'nik' => '3273010101850002',
            'name' => 'dr. Rina',
        ])->assertStatus(201)->assertJsonPath('response.satusehat_response.id', 'PRC-SS-1');

        $this->postJson('/api/v1/satu-sehat/organization/send', [
            'identifier' => 'POLI-INT',
            'name' => 'Poliklinik Penyakit Dalam',
        ])->assertStatus(201)->assertJsonPath('response.satusehat_response.id', 'ORG-SS-1');

        $this->postJson('/api/v1/satu-sehat/location/send', [
            'identifier' => 'LOC-INT-01',
            'name' => 'Ruang 101',
        ])->assertStatus(201)->assertJsonPath('response.satusehat_response.id', 'LOC-SS-1');

        // Composition fails first (HTTP 500 logged to IntegrationSyncLog)
        $this->postJson('/api/v1/satu-sehat/composition/send', [
            'patient_satu_sehat' => 'PAT-SS-1',
            'encounter_id' => 'ENC-1',
            'practitioner_id' => 'PRC-SS-1',
            'summary_text' => 'Kondisi membaik.',
        ])->assertStatus(500);

        $failedLog = IntegrationSyncLog::where('resource_type', 'Composition')->where('status', 'failed')->firstOrFail();

        // Reconciliation retry succeeds on second attempt
        $this->postJson("/api/v1/satu-sehat/sync-logs/{$failedLog->id}/retry")
            ->assertOk()
            ->assertJsonPath('response.status', 'reconciled')
            ->assertJsonPath('response.external_id', 'CMP-SS-1');

        $this->getJson('/api/v1/satu-sehat/sync-logs')
            ->assertOk()
            ->assertJsonPath('response.summary.synced', 6);
    }

    public function test_satusehat_401_automatically_flushes_token_and_retries(): void
    {
        Http::fake([
            'https://satusehat-auth.test/*' => Http::sequence()
                ->push(['access_token' => 'expired-tok', 'expires_in' => 3600], 200)
                ->push(['access_token' => 'fresh-tok', 'expires_in' => 3600], 200),
            'https://satusehat-fhir.test/fhir-r4/v1/Organization' => Http::sequence()
                ->push(['issue' => [['details' => ['text' => 'Invalid token']]]], 401)
                ->push(['resourceType' => 'Organization', 'id' => 'ORG-REFRESHED'], 201),
        ]);

        $this->postJson('/api/v1/satu-sehat/organization/send', [
            'identifier' => 'UNIT-REHAB',
            'name' => 'Instalasi Rehab Medik',
        ])->assertStatus(201)->assertJsonPath('response.satusehat_response.id', 'ORG-REFRESHED');
    }

    public function test_bpjs_non_200_response_maps_to_422_http_status_and_antrol_sync_deduplicates(): void
    {
        $this->configureBpjsService();

        Http::fake([
            'https://bpjs.test/*' => Http::response([
                'metaData' => ['code' => '201', 'message' => 'Data peserta tidak ditemukan'],
                'response' => null,
            ], 200),
        ]);

        $this->getJson('/api/v1/bpjs/peserta?nomor=999999&tipe=1')
            ->assertStatus(422)
            ->assertJsonPath('metaData.code', '201');

        // Antrol sync daemon deduplicates via synced_tasks
        Antrean::create([
            'kode_booking' => 'BK-SYNC-01',
            'jenispasien' => 'JKN',
            'kodepoli' => 'INT',
            'namapoli' => 'PENYAKIT DALAM',
            'kodedokter' => '101',
            'namadokter' => 'dr. Budi',
            'tanggalperiksa' => now()->toDateString(),
            'nomorantrean' => 'A-001',
            'status' => 'Check-In',
            'task3_waktu' => (int) round(microtime(true) * 1000),
        ]);

        Http::fake([
            '*' => Http::response(['metadata' => ['code' => 200, 'message' => 'Ok']], 200),
        ]);

        $this->artisan('simrs:sync-antrol', ['--date' => now()->toDateString()])->assertExitCode(0);
        $antrean = Antrean::where('kode_booking', 'BK-SYNC-01')->firstOrFail();
        $this->assertContains(3, $antrean->synced_tasks ?? []);

        // Running again skips already-synced task 3
        Http::fake(['*' => Http::response([], 200)]);
        $this->artisan('simrs:sync-antrol', ['--date' => now()->toDateString()])->assertExitCode(0);
        Http::assertNothingSent();
    }

    public function test_bpjs_medical_record_job_throws_exception_for_retry_when_upstream_fails(): void
    {
        $jobRecord = BpjsMedicalRecordJob::create([
            'sep_no' => '0082R0120925V000999',
            'jns_pelayanan' => '2',
            'bulan' => '12',
            'tahun' => '2026',
            'status' => 'pending',
        ]);

        $payloadRecord = $jobRecord->payloads()->create([
            'bundle_json' => json_encode(['resourceType' => 'Bundle']),
        ]);

        $job = new ProcessBpjsMedicalRecordJob($jobRecord->id, $payloadRecord->id, ['request' => ['noSep' => '0082R0120925V000999']]);

        $mockBridging = $this->createMock(BridgingV3::class);
        $mockBridging->method('insertMedicalRecord')->willReturnSelf();
        $mockBridging->method('exec')->willReturn(false);
        $mockBridging->method('getError')->willReturn(['code' => '504', 'message' => 'Upstream BPJS timeout']);

        $this->expectException(RuntimeException::class);
        $job->handle($mockBridging);
    }
}
