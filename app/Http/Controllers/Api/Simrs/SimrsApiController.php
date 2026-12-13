<?php

namespace App\Http\Controllers\Api\Simrs;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Simrs\InpatientAdmission;
use App\Models\Simrs\Invoice;
use App\Models\Simrs\MedicalRecord;
use App\Models\Simrs\Patient;
use App\Models\Simrs\Prescription;
use App\Models\Simrs\Visit;
use App\Services\Simrs\AccountingService;
use App\Services\Simrs\BillingService;
use App\Services\Simrs\DiagnosticService;
use App\Services\Simrs\InpatientService;
use App\Services\Simrs\MedicalRecordService;
use App\Services\Simrs\PatientRegistrationService;
use App\Services\Simrs\PharmacyService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SimrsApiController extends Controller
{
    public function listPatients(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $blindHash = Patient::hashIdentifier($q);

        $patients = Patient::query()
            ->when($q !== '', fn ($query) => $query->where(function ($sub) use ($q, $blindHash) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('medical_record_no', 'like', "%{$q}%");
                if ($blindHash !== null) {
                    $sub->orWhere('nik_hash', $blindHash)
                        ->orWhere('bpjs_hash', $blindHash);
                }
            }))
            ->latest('id')
            ->limit(50)
            ->get();

        return ApiResponse::success($patients, 'Daftar pasien berhasil diambil');
    }

    public function storePatient(Request $request, PatientRegistrationService $service): JsonResponse
    {
        $validated = $request->validate([
            'nik' => ['nullable', 'string', 'min:8', 'max:32'],
            'bpjs_no' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['required', 'in:male,female,other,unknown'],
            'allergies' => ['nullable', 'array'],
        ]);

        try {
            $patient = $service->createOrFindPatient($validated, $request->user());

            return ApiResponse::success($patient, 'Pasien berhasil disimpan', 201);
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function registerVisit(Request $request, PatientRegistrationService $service): JsonResponse
    {
        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'visit_type' => ['required', 'in:RAJAL,RANAP,IGD'],
            'poliklinik_id' => ['nullable', 'exists:polikliniks,id'],
            'doctor_id' => ['nullable', 'exists:doctors,id'],
            'insurer_id' => ['nullable', 'exists:insurers,id'],
            'triage_level' => ['nullable', 'in:MERAH,KUNING,HIJAU,HITAM'],
            'chief_complaint' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $visit = $service->registerVisit($validated, $request->user());

            return ApiResponse::success($visit, 'Kunjungan berhasil didaftarkan', 201);
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function saveSoap(Request $request, Visit $visit, MedicalRecordService $service): JsonResponse
    {
        $validated = $request->validate([
            'subjective' => ['required', 'string'],
            'objective' => ['required', 'string'],
            'assessment' => ['required', 'string'],
            'plan' => ['required', 'string'],
            'primary_icd10' => ['required', 'string', 'max:20'],
            'vital_signs' => ['nullable', 'array'],
        ]);

        try {
            $record = $service->saveSoap($visit, $validated, $request->user());

            return ApiResponse::success($record, 'SOAP RME berhasil disimpan');
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function signRme(Request $request, MedicalRecord $record, MedicalRecordService $service): JsonResponse
    {
        try {
            return ApiResponse::success($service->signAndLock($record, $request->user()), 'RME disahkan dan dikunci');
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function admitInpatient(Request $request, InpatientService $service): JsonResponse
    {
        $validated = $request->validate([
            'visit_id' => ['required', 'exists:visits,id'],
            'bed_id' => ['required', 'exists:beds,id'],
            'care_class' => ['required', 'string', 'max:30'],
        ]);

        try {
            $adm = $service->admit(Visit::findOrFail($validated['visit_id']), (int) $validated['bed_id'], $validated['care_class'], $request->user());

            return ApiResponse::success($adm, 'Admisi rawat inap berhasil', 201);
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function createPrescription(Request $request, Visit $visit, PharmacyService $pharmacy): JsonResponse
    {
        $validated = $request->validate([
            'allergy_override_reason' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'exists:medicines,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.dosage' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $rx = $pharmacy->createPrescription($visit, $validated['items'], $request->user(), $validated['allergy_override_reason'] ?? null);

            return ApiResponse::success($rx, 'Resep berhasil dibuat', 201);
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function dispensePrescription(Request $request, Prescription $prescription, PharmacyService $pharmacy): JsonResponse
    {
        try {
            $rx = $pharmacy->dispense($prescription, $request->user());

            return ApiResponse::success($rx, 'Dispensing FEFO berhasil');
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function payInvoice(Request $request, Invoice $invoice, BillingService $billing): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:CASH,TRANSFER,QRIS,BPJS,DEPOSIT'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            return ApiResponse::success($billing->pay($invoice, $validated, $request->user()), 'Pembayaran berhasil diproses');
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function accountingReports(Request $request, AccountingService $accounting): JsonResponse
    {
        return ApiResponse::success(
            $accounting->reports($request->query('from'), $request->query('to')),
            'Laporan keuangan berhasil disusun'
        );
    }

    public function dischargeInpatient(Request $request, InpatientAdmission $admission, InpatientService $service): JsonResponse
    {
        $validated = $request->validate([
            'disposition' => ['required', 'in:PULANG,RUJUK,MENINGGAL'],
            'discharge_summary' => ['required', 'string'],
        ]);

        try {
            return ApiResponse::success($service->discharge($admission, $validated, $request->user()), 'Pasien dipulangkan');
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function createDiagnosticOrder(Request $request, Visit $visit, DiagnosticService $service): JsonResponse
    {
        $validated = $request->validate([
            'order_type' => ['required', 'in:LAB,RADIOLOGY'],
            'priority' => ['nullable', 'in:ROUTINE,URGENT,STAT'],
            'tariff_id' => ['nullable', 'exists:tariffs,id'],
            'test_name' => ['nullable', 'string', 'max:180'],
            'clinical_notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            return ApiResponse::success($service->createOrder($visit, $validated, $request->user()), 'Order penunjang berhasil dibuat', 201);
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function submitCpptNote(Request $request, Visit $visit, InpatientService $service): JsonResponse
    {
        $validated = $request->validate([
            'profession' => ['required', 'in:DOKTER,PERAWAT,APOTEKER,GIZI,FISIOTERAPI'],
            'subjective' => ['nullable', 'string'],
            'objective' => ['nullable', 'string'],
            'assessment' => ['required', 'string'],
            'plan' => ['required', 'string'],
            'instruction' => ['nullable', 'string'],
        ]);

        try {
            return ApiResponse::success($service->addCpptNote($visit, $validated, $request->user()), 'CPPT berhasil ditambahkan', 201);
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }
}
