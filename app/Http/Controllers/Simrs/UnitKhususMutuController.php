<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\ClinicalAssessment;
use App\Models\Simrs\MedicalDocument;
use App\Models\Simrs\MedicalServiceFee;
use App\Models\Simrs\QualitySafetyEvent;
use App\Models\Simrs\SpecialtyUnitRecord;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Services\Simrs\ClinicalAssessmentService;
use App\Services\Simrs\SpecialtyUnitService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UnitKhususMutuController extends Controller
{
    public function index(SpecialtyUnitService $specialty): Response
    {
        return Inertia::render('Simrs/UnitKhususMutu', [
            'assessments' => ClinicalAssessment::with(['patient:id,medical_record_no,name', 'visit:id,visit_no', 'author:id,name'])
                ->latest('recorded_at')
                ->limit(40)
                ->get(),
            'documents' => MedicalDocument::with(['patient:id,medical_record_no,name', 'visit:id,visit_no', 'creator:id,name'])
                ->latest('id')
                ->limit(30)
                ->get(),
            'specialtyRecords' => SpecialtyUnitRecord::with(['patient:id,medical_record_no,name', 'visit:id,visit_no', 'performer:id,name', 'tariff:id,code,name,price'])
                ->latest('id')
                ->limit(40)
                ->get(),
            'qualityEvents' => QualitySafetyEvent::with(['reporter:id,name', 'visit:id,visit_no'])
                ->latest('occurred_at')
                ->limit(40)
                ->get(),
            'credentialAlerts' => $specialty->credentialAlerts(),
            'serviceFees' => MedicalServiceFee::with(['doctor:id,name', 'visit:id,visit_no'])
                ->latest('earned_at')
                ->limit(40)
                ->get(),
            'visits' => Visit::with('patient:id,medical_record_no,name')
                ->whereNotIn('status', ['CANCELLED'])
                ->latest('registered_at')
                ->limit(40)
                ->get(['id', 'visit_no', 'patient_id', 'visit_type']),
            'tariffs' => Tariff::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'price']),
            'allowedUnits' => SpecialtyUnitService::ALLOWED_UNITS,
        ]);
    }

    public function storeAssessment(Request $request, ClinicalAssessmentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'visit_id' => ['required', 'exists:visits,id'],
            'assessment_type' => ['required', 'in:AWAL_KEPERAWATAN,ICU_FLOWSHEET,GIZI_MST,RISIKO_JATUH,NYERI'],
            'pain_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'fall_risk_score' => ['nullable', 'integer', 'min:0', 'max:125'],
            'nutrition_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'gcs_score' => ['nullable', 'integer', 'min:3', 'max:15'],
            'fluid_intake_ml' => ['nullable', 'integer', 'min:0'],
            'fluid_output_ml' => ['nullable', 'integer', 'min:0'],
            'ventilator_mode' => ['nullable', 'string', 'max:60'],
            'diet_order' => ['nullable', 'string', 'max:120'],
            'vitals_json' => ['nullable', 'array'],
            'findings' => ['nullable', 'string'],
        ]);

        $visit = Visit::findOrFail($validated['visit_id']);
        $ass = $service->recordAssessment($visit, $validated, $request->user());

        return back()->with('success', "Asesmen {$ass->assessment_type} tersimpan (Skor EWS: {$ass->ews_score} / {$ass->ews_level}).");
    }

    public function issueDocument(Request $request, ClinicalAssessmentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'visit_id' => ['required', 'exists:visits,id'],
            'doc_type' => ['required', 'in:GENERAL_CONSENT,INFORMED_CONSENT,RESUME_MEDIS,SURAT_SAKIT,SURAT_SEHAT,SURAT_LAHIR,SURAT_KEMATIAN,RUJUKAN_SISRUTE'],
            'title' => ['required', 'string', 'max:180'],
            'signer_name' => ['nullable', 'string', 'max:150'],
            'witness_name' => ['nullable', 'string', 'max:150'],
            'content_json' => ['nullable', 'array'],
        ]);

        try {
            $visit = Visit::findOrFail($validated['visit_id']);
            $doc = $service->issueDocument($visit, $validated, $request->user());

            return back()->with('success', "Dokumen {$doc->doc_no} ({$doc->doc_type}) berhasil diterbitkan & ditandatangani.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function storeSpecialtyRecord(Request $request, SpecialtyUnitService $service): RedirectResponse
    {
        $validated = $request->validate([
            'visit_id' => ['required', 'exists:visits,id'],
            'unit_type' => ['required', 'string', 'max:30'],
            'service_name' => ['nullable', 'string', 'max:180'],
            'tariff_id' => ['nullable', 'exists:tariffs,id'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'clinical_notes' => ['nullable', 'string'],
            'parameters_json' => ['nullable', 'array'],
        ]);

        try {
            $visit = Visit::findOrFail($validated['visit_id']);
            $rec = $service->createRecord($visit, $validated, $request->user());

            return back()->with('success', "Layanan {$rec->unit_type} ({$rec->record_no}) berhasil dicatat.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function completeSpecialtyRecord(Request $request, SpecialtyUnitRecord $record, SpecialtyUnitService $service): RedirectResponse
    {
        $validated = $request->validate([
            'clinical_notes' => ['nullable', 'string'],
            'parameters_json' => ['nullable', 'array'],
        ]);

        try {
            $service->completeRecord($record, $validated, $request->user());

            return back()->with('success', "Layanan {$record->record_no} diselesaikan.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function reportQualityEvent(Request $request, SpecialtyUnitService $service): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'in:PPI_HAIS,IKP_KTD,IKP_KNC,IKP_KTC,IKP_SENTINEL,INM_MUTU,IPSRS_KALIBRASI'],
            'unit' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:180'],
            'severity' => ['required', 'in:LOW,MODERATE,HIGH,SENTINEL'],
            'visit_id' => ['nullable', 'exists:visits,id'],
            'description' => ['required', 'string'],
        ]);

        $event = $service->reportQualityEvent($validated, $request->user());

        return back()->with('success', "Laporan mutu/keselamatan {$event->event_no} berhasil dicatat.");
    }

    public function resolveQualityEvent(Request $request, QualitySafetyEvent $event, SpecialtyUnitService $service): RedirectResponse
    {
        $validated = $request->validate([
            'root_cause' => ['required', 'string'],
            'corrective_action' => ['required', 'string'],
        ]);

        $service->resolveQualityEvent($event, $validated, $request->user());

        return back()->with('success', "Insiden {$event->event_no} telah diselesaikan & ditutup.");
    }
}
