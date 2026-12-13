<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Simrs\BreakGlassAccess;
use App\Models\Simrs\Patient;
use App\Models\Simrs\PatientConsent;
use App\Models\Simrs\Visit;
use App\Services\Audit\AuditTrailService;
use App\Services\Security\PrivacyGovernanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrivacySecurityController extends Controller
{
    public function index(Request $request): Response
    {
        $integrity = AuditTrailService::verifyIntegrityChain(500);

        $breakGlassList = BreakGlassAccess::query()
            ->with(['user:id,name', 'patient:id,medical_record_no,name', 'visit:id,visit_no', 'reviewer:id,name'])
            ->latest('id')
            ->limit(30)
            ->get();

        $consents = PatientConsent::query()
            ->with(['patient:id,medical_record_no,name', 'recorder:id,name'])
            ->latest('id')
            ->limit(40)
            ->get();

        $phiAccessLogs = AuditLog::query()
            ->where('action', 'like', 'phi.%')
            ->orWhere('action', 'like', 'security.%')
            ->latest('id')
            ->limit(40)
            ->get(['id', 'actor_name', 'actor_role', 'action', 'module', 'auditable_id', 'reason', 'ip_address', 'created_at']);

        $patients = Patient::query()
            ->select(['id', 'medical_record_no', 'name'])
            ->latest('id')
            ->limit(30)
            ->get();

        return Inertia::render('Simrs/PrivacySecurity', [
            'integrity' => $integrity,
            'retentionYears' => (int) config('simrs.privacy.retention_years', 25),
            'breakGlassList' => $breakGlassList,
            'consents' => $consents,
            'phiAccessLogs' => $phiAccessLogs,
            'patients' => $patients,
        ]);
    }

    public function storeBreakGlass(Request $request, PrivacyGovernanceService $service): RedirectResponse
    {
        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'visit_id' => ['nullable', 'exists:visits,id'],
            'emergency_reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $patient = Patient::query()->findOrFail($validated['patient_id']);
        $visit = ! empty($validated['visit_id']) ? Visit::query()->find($validated['visit_id']) : null;

        $service->grantBreakGlass($patient, $validated['emergency_reason'], $request->user(), $visit, $request);

        return back()->with('success', "Akses darurat Break-the-Glass untuk {$patient->medical_record_no} dicatat & diaudit.");
    }

    public function reviewBreakGlass(Request $request, BreakGlassAccess $access, PrivacyGovernanceService $service): RedirectResponse
    {
        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $service->reviewBreakGlass($access, $validated['review_notes'], $request->user(), $request);

        return back()->with('success', 'Review akses Break-the-Glass telah disimpan.');
    }

    public function storeConsent(Request $request, PrivacyGovernanceService $service): RedirectResponse
    {
        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'consent_type' => ['required', 'in:GENERAL_CONSENT,SATUSEHAT_SHARING,AI_ASSISTANCE,RESEARCH'],
            'status' => ['required', 'in:GRANTED,REVOKED'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $patient = Patient::query()->findOrFail($validated['patient_id']);
        $service->recordConsent($patient, $validated['consent_type'], $validated['status'], $validated['notes'] ?? null, $request->user(), $request);

        return back()->with('success', "Persetujuan {$validated['consent_type']} pasien diperbarui ({$validated['status']}).");
    }

    public function exportPatientPortability(Request $request, Patient $patient, PrivacyGovernanceService $service): JsonResponse
    {
        $payload = $service->buildPortabilityExport($patient, $request->user(), $request);

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="portabilitas-uupdp-'.$patient->medical_record_no.'.json"',
        ]);
    }
}
