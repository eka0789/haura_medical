<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\IcdCode;
use App\Models\Simrs\MedicalRecord;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Services\Audit\AuditTrailService;
use App\Services\Simrs\MedicalRecordService;
use App\Services\Simrs\PharmacyService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RmeController extends Controller
{
    public function index(Request $request): Response
    {
        $selectedVisitId = $request->integer('visit_id');
        $visits = Visit::with([
            'patient:id,medical_record_no,name,birth_date,gender,allergies,blood_type',
            'poliklinik:id,name',
            'doctor:id,name',
            'medicalRecord.addendums',
            'medicalRecord.signer:id,name',
            'prescriptions.items.medicine:id,code,name,unit',
        ])
            ->whereNotIn('status', ['CANCELLED'])
            ->latest('registered_at')
            ->limit(30)
            ->get();

        $activeVisit = $selectedVisitId
            ? $visits->firstWhere('id', $selectedVisitId) ?? Visit::with([
                'patient', 'poliklinik', 'doctor', 'medicalRecord.addendums', 'medicalRecord.signer', 'prescriptions.items.medicine',
            ])->find($selectedVisitId)
            : $visits->first();

        if ($activeVisit) {
            AuditTrailService::recordPhiAccess('phi.read', 'rme', Visit::class, $activeVisit->id, 'Akses Rekam Medis Elektronik', $request);
        }

        $icd10 = IcdCode::where('system', 'ICD-10')->where('is_active', true)->orderBy('code')->limit(50)->get(['code', 'description', 'description_id']);
        $selectedCode = $activeVisit?->medicalRecord?->primary_icd10;
        if ($selectedCode && ! $icd10->contains('code', $selectedCode)) {
            $extra = IcdCode::where('system', 'ICD-10')->where('code', $selectedCode)->first(['code', 'description', 'description_id']);
            if ($extra) {
                $icd10->prepend($extra);
            }
        }

        return Inertia::render('Simrs/Rme', [
            'visits' => $visits,
            'activeVisit' => $activeVisit,
            'icd10List' => $icd10,
            'icd9List' => IcdCode::where('system', 'ICD-9-CM')->where('is_active', true)->orderBy('code')->limit(50)->get(['code', 'description', 'description_id']),
            'tariffs' => Tariff::whereIn('category', ['ACTION', 'LAB', 'RADIOLOGY'])->where('is_active', true)->orderBy('name')->get(['code', 'name', 'price']),
            'medicines' => Medicine::where('is_active', true)
                ->withSum('batches', 'stock_qty')
                ->orderBy('name')
                ->limit(50)
                ->get(['id', 'code', 'name', 'unit', 'sell_price', 'allergen_tags', 'is_high_alert', 'is_lasa', 'is_narcotic']),
        ]);
    }

    public function lookupIcd(Request $request): JsonResponse
    {
        $system = $request->query('system') === 'ICD-9-CM' ? 'ICD-9-CM' : 'ICD-10';
        $q = trim((string) $request->query('q', ''));

        $items = IcdCode::query()
            ->where('system', $system)
            ->where('is_active', true)
            ->when($q !== '', fn ($qr) => $qr->where(function ($sub) use ($q) {
                $sub->where('code', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%")
                    ->orWhere('description_id', 'like', "%{$q}%");
            }))
            ->orderBy('code')
            ->limit(25)
            ->get(['code', 'description', 'description_id']);

        return response()->json(['items' => $items]);
    }

    public function lookupMedicines(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $items = Medicine::query()
            ->where('is_active', true)
            ->withSum('batches', 'stock_qty')
            ->when($q !== '', fn ($qr) => $qr->where(function ($sub) use ($q) {
                $sub->where('code', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%")
                    ->orWhere('kfa_code', 'like', "%{$q}%");
            }))
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'code', 'kfa_code', 'name', 'unit', 'sell_price', 'allergen_tags', 'is_high_alert', 'is_lasa', 'is_narcotic']);

        return response()->json(['items' => $items]);
    }

    public function saveSoap(Request $request, Visit $visit, MedicalRecordService $service): RedirectResponse
    {
        $validated = $request->validate([
            'subjective' => ['required', 'string'],
            'objective' => ['required', 'string'],
            'assessment' => ['required', 'string'],
            'plan' => ['required', 'string'],
            'primary_icd10' => ['required', 'string', 'max:20'],
            'primary_icd10_display' => ['nullable', 'string', 'max:255'],
            'secondary_icd10' => ['nullable', 'array'],
            'procedures_icd9' => ['nullable', 'array'],
            'nursing_notes' => ['nullable', 'string'],
            'allergy_notes' => ['nullable', 'string'],
            'referral_note' => ['nullable', 'string'],
            'informed_consent_signed' => ['nullable', 'boolean'],
            'tariff_codes' => ['nullable', 'array'],
            'vital_signs' => ['nullable', 'array'],
            'disposition' => ['nullable', 'in:PULANG,RAWAT_INAP,RUJUK,MENINGGAL'],
            'observation' => ['nullable', 'boolean'],
        ]);

        try {
            $service->saveSoap($visit, $validated, $request->user());

            return back()->with('success', "Catatan RME kunjungan {$visit->visit_no} berhasil disimpan.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function signAndLock(Request $request, MedicalRecord $record, MedicalRecordService $service): RedirectResponse
    {
        try {
            $service->signAndLock($record, $request->user());

            return back()->with('success', 'Rekam medis telah disahkan secara elektronik (TTE) dan dikunci.');
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function addAddendum(Request $request, MedicalRecord $record, MedicalRecordService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'note' => ['required', 'string'],
        ]);

        try {
            $service->addAddendum($record, $validated['note'], $validated['reason'], $request->user());

            return back()->with('success', 'Addendum permanen berhasil ditambahkan.');
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function storePrescription(Request $request, Visit $visit, PharmacyService $pharmacy): RedirectResponse
    {
        $validated = $request->validate([
            'allergy_override_reason' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'exists:medicines,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:500'],
            'items.*.dosage' => ['required', 'string', 'max:120'],
        ]);

        try {
            $rx = $pharmacy->createPrescription(
                $visit,
                $validated['items'],
                $request->user(),
                $validated['allergy_override_reason'] ?? null
            );

            return back()->with('success', "E-Resep {$rx->prescription_no} berhasil dikirim ke Farmasi.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
