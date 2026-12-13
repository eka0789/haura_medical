<?php

use App\Http\Controllers\Api\Antrol\AntreanRsController;
use App\Http\Controllers\Api\Apm\ApmController;
use App\Http\Controllers\Api\Bpjs\BpjsMedicalRecordController;
use App\Http\Controllers\Api\Bpjs\BpjsReferensiController;
use App\Http\Controllers\Api\Bpjs\BpjsRujukanController;
use App\Http\Controllers\Api\Bpjs\BpjsSukonController;
use App\Http\Controllers\Api\Bpjs\BpjsVClaimController;
use App\Http\Controllers\Api\Interop\InteropGatewayController;
use App\Http\Controllers\Api\SatuSehat\AccountController;
use App\Http\Controllers\Api\SatuSehat\AllergyIntoleranceController;
use App\Http\Controllers\Api\SatuSehat\ChargeItemController;
use App\Http\Controllers\Api\SatuSehat\ClaimController;
use App\Http\Controllers\Api\SatuSehat\CompositionController;
use App\Http\Controllers\Api\SatuSehat\ConditionController;
use App\Http\Controllers\Api\SatuSehat\CoverageController;
use App\Http\Controllers\Api\SatuSehat\DiagnosticReportController;
use App\Http\Controllers\Api\SatuSehat\EncounterController;
use App\Http\Controllers\Api\SatuSehat\ImmunizationController;
use App\Http\Controllers\Api\SatuSehat\InvoiceController;
use App\Http\Controllers\Api\SatuSehat\LocationController;
use App\Http\Controllers\Api\SatuSehat\MedicationDispenseController;
use App\Http\Controllers\Api\SatuSehat\MedicationRequestController;
use App\Http\Controllers\Api\SatuSehat\ObservationController;
use App\Http\Controllers\Api\SatuSehat\OrganizationController;
use App\Http\Controllers\Api\SatuSehat\PatientController;
use App\Http\Controllers\Api\SatuSehat\PractitionerController;
use App\Http\Controllers\Api\SatuSehat\ProcedureController;
use App\Http\Controllers\Api\SatuSehat\ServiceRequestController;
use App\Http\Controllers\Api\SatuSehat\SyncLogController;
use App\Http\Controllers\Api\SatuSehat\TokenController;
use App\Http\Controllers\Api\Simrs\SimrsApiController;
use App\Http\Controllers\Api\SimulationController;
use App\Http\Controllers\Simrs\SimrsAiController;
use App\Http\Controllers\Web\DisplayAntreanController;
use App\Http\Middleware\SimulationResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/simulasi')->middleware([SimulationResponse::class, 'throttle:api', 'client.api'])->group(function () {
    Route::get('/bpjs/peserta', [SimulationController::class, 'peserta']);
    Route::get('/bpjs/rujukan/detail', [SimulationController::class, 'rujukanDetail']);
    Route::get('/bpjs/rujukan/list', [SimulationController::class, 'rujukanList']);
    Route::post('/bpjs/sep', [SimulationController::class, 'sepCreate']);
    Route::get('/bpjs/sep', [SimulationController::class, 'sepRead']);
    Route::put('/bpjs/sep', [SimulationController::class, 'sepUpdate']);
    Route::delete('/bpjs/sep', [SimulationController::class, 'sepCancel']);
    Route::post('/antrol/antrean', [SimulationController::class, 'antreanCreate']);
    Route::get('/antrol/antrean', [SimulationController::class, 'antreanRead']);
    Route::post('/antrol/task', [SimulationController::class, 'task']);
    Route::post('/antrol/batal', [SimulationController::class, 'antreanCancel']);
    Route::fallback(fn () => response()->json([
        'metaData' => ['code' => '404', 'message' => 'Endpoint simulasi tidak ditemukan.'],
        'response' => null,
    ], 404));
});

Route::prefix('v1')->middleware(['throttle:api', 'client.api'])->group(function () {
    Route::get('/', function () {
        return response()->json([
            'metaData' => [
                'code' => '200',
                'message' => 'Sukses',
            ],
            'response' => (object) [
                'app' => 'SIMRS API',
                'version' => 'v1',
                'status' => 'active',
            ],
        ]);
    });

    Route::prefix('bpjs')->group(function () {
        Route::get('/peserta', [BpjsVClaimController::class, 'peserta']);
        Route::get('/sep', [BpjsVClaimController::class, 'cariSep']);
        Route::get('/sep-riwayat', [BpjsVClaimController::class, 'historyPelayananPeserta']);
        Route::post('/sep', [BpjsVClaimController::class, 'insertSep']);
        Route::put('/sep', [BpjsVClaimController::class, 'updateSep']);
        Route::delete('/sep', [BpjsVClaimController::class, 'hapusSep']);

        Route::get('/monitoring-kunjungan', [BpjsVClaimController::class, 'monitoringKunjungan']);
        Route::get('/monitoring-klaim', [BpjsVClaimController::class, 'monitoringKlaim']);

        Route::get('/referensi/poli', [BpjsReferensiController::class, 'poli']);
        Route::get('/referensi/diagnosa', [BpjsReferensiController::class, 'diagnosa']);
        Route::get('/referensi/faskes', [BpjsReferensiController::class, 'faskes']);
        Route::get('/referensi/dokter-dpjp', [BpjsReferensiController::class, 'dokterDpjp']);
        Route::get('/referensi/provinsi', [BpjsReferensiController::class, 'provinsi']);
        Route::get('/referensi/kabupaten', [BpjsReferensiController::class, 'kabupaten']);
        Route::get('/referensi/kecamatan', [BpjsReferensiController::class, 'kecamatan']);
        Route::get('/referensi/prosedur', [BpjsReferensiController::class, 'prosedur']);
        Route::get('/rekam-medis/resources', [BpjsMedicalRecordController::class, 'resources']);
        Route::get('/rekam-medis/resources/{resource}', [BpjsMedicalRecordController::class, 'resourceDetail']);
        Route::get('/rekam-medis/history', [BpjsMedicalRecordController::class, 'history']);
        Route::post('/rekam-medis/preview', [BpjsMedicalRecordController::class, 'preview']);
        Route::post('/rekam-medis/insert', [BpjsMedicalRecordController::class, 'insert']);
        Route::post('/rekam-medis/dispatch', [BpjsMedicalRecordController::class, 'dispatch']);

        // Rujukan
        Route::get('/rujukan/list', [BpjsRujukanController::class, 'list']);
        Route::get('/rujukan/detail', [BpjsRujukanController::class, 'detail']);
        Route::get('/rujukan/jumlah-sep', [BpjsRujukanController::class, 'jumlahSep']);

        // SEP tambahan
        Route::put('/sep/checkout', [BpjsVClaimController::class, 'checkoutSep']);
        Route::post('/sep/pengajuan', [BpjsVClaimController::class, 'pengajuanSep']);
        Route::post('/sep/approval', [BpjsVClaimController::class, 'approvalSep']);

        // Sukon
        Route::get('/surat-kontrol/sep', [BpjsSukonController::class, 'cariSep']);
        Route::get('/surat-kontrol/detail', [BpjsSukonController::class, 'cariSuratKontrol']);
        Route::get('/surat-kontrol/list', [BpjsSukonController::class, 'listRencanaKontrol']);
        Route::get('/surat-kontrol/list-tanggal', [BpjsSukonController::class, 'listRencanaKontrolByTanggal']);
        Route::post('/surat-kontrol/insert', [BpjsSukonController::class, 'insertSuratKontrol']);
        Route::post('/surat-kontrol/update', [BpjsSukonController::class, 'updateSuratKontrol']);
        Route::delete('/surat-kontrol', [BpjsSukonController::class, 'hapusSuratKontrol']);

        // SPRI
        Route::post('/spri/insert', [BpjsSukonController::class, 'insertSpri']);
        Route::post('/spri/update', [BpjsSukonController::class, 'updateSpri']);
    });

    Route::prefix('antrol')->group(function () {
        Route::get('/antrean', [AntreanRsController::class, 'index']);
        Route::get('/poli', [AntreanRsController::class, 'poli']);
        Route::get('/dokter', [AntreanRsController::class, 'dokter']);
        Route::get('/jadwal-dokter', [AntreanRsController::class, 'jadwalDokter']);
    });

    Route::prefix('apm')->group(function () {
        Route::post('/search-peserta', [ApmController::class, 'searchPeserta']);
        Route::get('/jadwal-hari-ini', [ApmController::class, 'jadwalHariIni']);
        Route::post('/check-in', [ApmController::class, 'checkIn']);
        Route::post('/daftar-mandiri', [ApmController::class, 'daftarMandiri']);
        Route::post('/update-task', [ApmController::class, 'updateTask']);
        Route::get('/status-antrean', [ApmController::class, 'statusAntrean']);
    });

    Route::prefix('satu-sehat')->group(function () {
        Route::get('/token', [TokenController::class, 'index']);
        Route::post('/patient/send', [PatientController::class, 'send']);
        Route::get('/patient/lookup', [PatientController::class, 'lookup']);
        Route::post('/practitioner/send', [PractitionerController::class, 'send']);
        Route::post('/organization/send', [OrganizationController::class, 'send']);
        Route::post('/location/send', [LocationController::class, 'send']);
        Route::post('/composition/send', [CompositionController::class, 'send']);
        Route::get('/sync-logs', [SyncLogController::class, 'index']);
        Route::post('/sync-logs/{syncLog}/retry', [SyncLogController::class, 'retry']);
        Route::post('/encounter/send', [EncounterController::class,      'send']);
        Route::post('/condition/send', [ConditionController::class,      'send']);
        Route::post('/observation/send', [ObservationController::class,    'send']);
        Route::post('/procedure/send', [ProcedureController::class,      'send']);
        Route::post('/service-request/send', [ServiceRequestController::class, 'send']);

        // Klaim BPJS-K
        Route::post('/coverage/send', [CoverageController::class,   'send']);
        Route::post('/account/send', [AccountController::class,    'send']);
        Route::post('/charge-item/send', [ChargeItemController::class, 'send']);
        Route::post('/invoice/send', [InvoiceController::class,    'send']);
        Route::post('/claim/send', [ClaimController::class,      'send']);

        // Klinis tambahan
        Route::post('/allergy-intolerance/send', [AllergyIntoleranceController::class,  'send']);
        Route::post('/medication-request/send', [MedicationRequestController::class,   'send']);
        Route::post('/medication-dispense/send', [MedicationDispenseController::class,  'send']);
        Route::post('/diagnostic-report/send', [DiagnosticReportController::class,    'send']);
        Route::post('/immunization/send', [ImmunizationController::class,        'send']);
    });

    Route::prefix('simrs')->group(function () {
        Route::get('/patients', [SimrsApiController::class, 'listPatients'])
            ->middleware('permission:simrs.registrasi.view');
        Route::post('/patients', [SimrsApiController::class, 'storePatient'])
            ->middleware('permission:simrs.registrasi.manage');
        Route::post('/visits', [SimrsApiController::class, 'registerVisit'])
            ->middleware('permission:simrs.registrasi.manage');
        Route::post('/rme/{visit}/soap', [SimrsApiController::class, 'saveSoap'])
            ->middleware('permission:simrs.rme.write');
        Route::post('/rme/{record}/sign', [SimrsApiController::class, 'signRme'])
            ->middleware('permission:simrs.rme.sign');
        Route::post('/inpatient/admit', [SimrsApiController::class, 'admitInpatient'])
            ->middleware('permission:simrs.rawat-inap.manage');
        Route::post('/inpatient/{admission}/discharge', [SimrsApiController::class, 'dischargeInpatient'])
            ->middleware('permission:simrs.rawat-inap.manage');
        Route::post('/pharmacy/visits/{visit}/prescriptions', [SimrsApiController::class, 'createPrescription'])
            ->middleware('permission:simrs.rme.prescribe');
        Route::post('/pharmacy/prescriptions/{prescription}/dispense', [SimrsApiController::class, 'dispensePrescription'])
            ->middleware('permission:simrs.farmasi.dispense');
        Route::post('/billing/invoices/{invoice}/pay', [SimrsApiController::class, 'payInvoice'])
            ->middleware('permission:simrs.kasir.pay');
        Route::get('/accounting/reports', [SimrsApiController::class, 'accountingReports'])
            ->middleware('permission:simrs.akuntansi.view');
        Route::post('/penunjang/visits/{visit}/orders', [SimrsApiController::class, 'createDiagnosticOrder'])
            ->middleware('permission:simrs.penunjang.order');
        Route::post('/cppt/visits/{visit}/notes', [SimrsApiController::class, 'submitCpptNote'])
            ->middleware('permission:simrs.cppt.write');

        Route::prefix('ai')->middleware('throttle:ai')->group(function () {
            Route::post('/visits/{visit}/soap-draft', [SimrsAiController::class, 'soapDraft'])
                ->middleware('permission:simrs.ai.clinical');
            Route::post('/visits/{visit}/casemix-audit', [SimrsAiController::class, 'casemixAudit'])
                ->middleware('permission:simrs.ai.clinical');
            Route::post('/visits/{visit}/cdss-safety', [SimrsAiController::class, 'cdssSafety'])
                ->middleware('permission:simrs.ai.clinical');
            Route::post('/triage-ews', [SimrsAiController::class, 'triageEws'])
                ->middleware('permission:simrs.ai.clinical');
            Route::post('/executive-copilot', [SimrsAiController::class, 'executiveCopilot'])
                ->middleware('permission:simrs.ai.management');
        });
    });

    Route::prefix('interop')->group(function () {
        Route::post('/lis/hl7-oru', [InteropGatewayController::class, 'ingestHl7Oru'])
            ->middleware('permission:simrs.penunjang.result');
        Route::get('/lis/orders/{order}/hl7-orm', [InteropGatewayController::class, 'generateHl7Orm'])
            ->middleware('permission:simrs.penunjang.view');
        Route::post('/pacs/orders/{order}/study', [InteropGatewayController::class, 'attachPacsStudy'])
            ->middleware('permission:simrs.penunjang.result');
    });

    Route::fallback(function () {
        return response()->json([
            'metaData' => [
                'code' => '404',
                'message' => 'Endpoint tidak ditemukan',
            ],
            'response' => (object) [],
        ], 404);
    });
});

// Endpoint khusus Kiosk APM (Layar Sentuh Mesin Mandiri RS)
Route::prefix('apm-api')->middleware('throttle:120,1')->group(function () {
    Route::get('/jadwal-hari-ini', [ApmController::class, 'jadwalHariIni']);
    Route::get('/display-state', [DisplayAntreanController::class, 'state']);

    Route::middleware('kiosk.api')->group(function () {
        Route::post('/search-peserta', [ApmController::class, 'searchPeserta']);
        Route::post('/check-in', [ApmController::class, 'checkIn']);
        Route::post('/daftar-mandiri', [ApmController::class, 'daftarMandiri']);
        Route::post('/update-task', [ApmController::class, 'updateTask']);
        Route::get('/status-antrean', [ApmController::class, 'statusAntrean']);
    });
});
