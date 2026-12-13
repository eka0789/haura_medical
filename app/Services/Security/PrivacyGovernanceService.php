<?php

namespace App\Services\Security;

use App\Models\Simrs\BreakGlassAccess;
use App\Models\Simrs\Patient;
use App\Models\Simrs\PatientConsent;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use Illuminate\Http\Request;

class PrivacyGovernanceService
{
    public function grantBreakGlass(Patient $patient, string $reason, User $actor, ?Visit $visit = null, ?Request $request = null): BreakGlassAccess
    {
        $ttlHours = (int) config('simrs.privacy.break_glass_ttl_hours', 4);

        $access = BreakGlassAccess::create([
            'user_id' => $actor->id,
            'patient_id' => $patient->id,
            'visit_id' => $visit?->id,
            'emergency_reason' => trim($reason),
            'granted_at' => now(),
            'expires_at' => now()->addHours($ttlHours),
            'ip_address' => $request?->ip(),
        ]);

        AuditTrailService::recordPhiAccess(
            action: 'security.break_glass_granted',
            module: 'privacy',
            auditableType: Patient::class,
            auditableId: $patient->id,
            reason: $reason,
            request: $request,
            actor: $actor
        );

        return $access->fresh(['user:id,name', 'patient:id,medical_record_no,name', 'visit:id,visit_no']);
    }

    public function reviewBreakGlass(BreakGlassAccess $access, string $notes, User $reviewer, ?Request $request = null): BreakGlassAccess
    {
        $access->update([
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => trim($notes),
        ]);

        AuditTrailService::record(
            action: 'security.break_glass_reviewed',
            module: 'privacy',
            auditableType: BreakGlassAccess::class,
            auditableId: $access->id,
            newValues: ['reviewed_by' => $reviewer->id],
            reason: $notes,
            request: $request,
            actor: $reviewer
        );

        return $access->fresh(['user:id,name', 'patient:id,medical_record_no,name', 'reviewer:id,name']);
    }

    public function recordConsent(Patient $patient, string $consentType, string $status, ?string $notes, User $actor, ?Request $request = null): PatientConsent
    {
        $retentionYears = (int) config('simrs.privacy.retention_years', 25);

        $consent = PatientConsent::updateOrCreate(
            [
                'patient_id' => $patient->id,
                'consent_type' => $consentType,
            ],
            [
                'status' => $status,
                'granted_at' => now(),
                'revoked_at' => $status === 'REVOKED' ? now() : null,
                'retention_until' => now()->addYears($retentionYears)->toDateString(),
                'recorded_by' => $actor->id,
                'notes' => $notes,
            ]
        );

        AuditTrailService::record(
            action: 'privacy.consent_updated',
            module: 'privacy',
            auditableType: PatientConsent::class,
            auditableId: $consent->id,
            newValues: [
                'patient_id' => $patient->id,
                'consent_type' => $consentType,
                'status' => $status,
            ],
            reason: $notes,
            request: $request,
            actor: $actor
        );

        return $consent->fresh(['patient:id,medical_record_no,name', 'recorder:id,name']);
    }

    /**
     * UU PDP Right of Data Portability export.
     *
     * @return array<string, mixed>
     */
    public function buildPortabilityExport(Patient $patient, User $actor, ?Request $request = null): array
    {
        $patient->load([
            'visits.poliklinik:id,name',
            'visits.doctor:id,name',
            'visits.medicalRecord',
            'visits.prescriptions.items.medicine',
            'visits.diagnosticOrders',
        ]);

        AuditTrailService::recordPhiAccess(
            action: 'phi.export_portability',
            module: 'privacy',
            auditableType: Patient::class,
            auditableId: $patient->id,
            reason: 'Ekspor portabilitas data pasien (UU PDP)',
            request: $request,
            actor: $actor
        );

        $consents = PatientConsent::query()
            ->where('patient_id', $patient->id)
            ->get(['consent_type', 'status', 'granted_at', 'revoked_at', 'retention_until']);

        return [
            'exported_at' => now()->toIso8601String(),
            'regulation_basis' => 'UU PDP & PMK 24/2022',
            'hospital' => config('simrs.hospital.name', 'HAURA MEDICAL'),
            'patient' => [
                'medical_record_no' => $patient->medical_record_no,
                'name' => $patient->name,
                'birth_date' => $patient->birth_date?->toDateString(),
                'gender' => $patient->gender,
                'blood_type' => $patient->blood_type,
                'allergies' => $patient->allergies,
            ],
            'consents' => $consents,
            'visits' => $patient->visits->map(fn (Visit $v) => [
                'visit_no' => $v->visit_no,
                'registered_at' => $v->registered_at?->toIso8601String(),
                'poliklinik' => $v->poliklinik?->name,
                'doctor' => $v->doctor?->name,
                'diagnosis_icd10' => $v->medicalRecord?->primary_icd10,
                'diagnosis_display' => $v->medicalRecord?->primary_icd10_display,
                'assessment' => $v->medicalRecord?->assessment,
                'plan' => $v->medicalRecord?->plan,
                'prescriptions' => $v->prescriptions->flatMap(fn ($rx) => $rx->items->map(fn ($i) => [
                    'medicine' => $i->medicine?->name,
                    'dosage' => $i->dosage,
                    'qty' => $i->qty,
                ])),
                'diagnostics' => $v->diagnosticOrders->map(fn ($d) => [
                    'order_no' => $d->order_no,
                    'test_name' => $d->test_name,
                    'result_summary' => $d->result_summary,
                ]),
            ])->values()->all(),
        ];
    }
}
