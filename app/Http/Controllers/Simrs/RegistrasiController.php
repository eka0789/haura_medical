<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Patient;
use App\Models\Simrs\Visit;
use App\Services\Simrs\PatientRegistrationService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RegistrasiController extends Controller
{
    public function index(Request $request): Response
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
            ->limit(30)
            ->get();

        return Inertia::render('Simrs/Registrasi', [
            'filters' => ['q' => $q],
            'patients' => $patients,
            'visits' => Visit::with(['patient:id,medical_record_no,name,nik,bpjs_no', 'poliklinik:id,code,name,bpjs_code', 'doctor:id,name,bpjs_dpjp_code', 'insurer:id,code,name'])
                ->latest('registered_at')
                ->limit(40)
                ->get(),
            'polikliniks' => Poliklinik::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'doctors' => Doctor::where('is_active', true)->orderBy('name')->get(['id', 'poliklinik_id', 'code', 'name']),
            'insurers' => Insurer::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'type']),
        ]);
    }

    public function storePatient(Request $request, PatientRegistrationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'nik' => ['nullable', 'string', 'min:8', 'max:32'],
            'bpjs_no' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['required', 'in:male,female,other,unknown'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'blood_type' => ['nullable', 'string', 'max:8'],
            'allergies' => ['nullable', 'string', 'max:300'],
            'reject_if_nik_exists' => ['nullable', 'boolean'],
        ]);

        try {
            $patient = $service->createOrFindPatient($validated, $request->user());

            return back()->with('success', "Pasien {$patient->name} tersimpan dengan No. RM {$patient->medical_record_no}.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function registerVisit(Request $request, PatientRegistrationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'visit_type' => ['required', 'in:RAJAL,RANAP,IGD'],
            'poliklinik_id' => ['nullable', 'exists:polikliniks,id'],
            'doctor_id' => ['nullable', 'exists:doctors,id'],
            'insurer_id' => ['nullable', 'exists:insurers,id'],
            'no_sep' => ['nullable', 'string', 'max:60'],
            'chief_complaint' => ['nullable', 'string', 'max:255'],
            'triage_level' => ['nullable', 'in:MERAH,KUNING,HIJAU,HITAM'],
        ]);

        try {
            $visit = $service->registerVisit($validated, $request->user());

            return back()->with('success', "Kunjungan {$visit->visit_no} berhasil didaftarkan (Antrean: ".($visit->queue_no ?? '-').').');
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function transferPoli(Request $request, Visit $visit, PatientRegistrationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'poliklinik_id' => ['required', 'exists:polikliniks,id'],
            'doctor_id' => ['nullable', 'exists:doctors,id'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $service->transferPoli($visit, (int) $validated['poliklinik_id'], $validated['doctor_id'] ?? null, $validated['reason'], $request->user());

            return back()->with('success', "Pasien kunjungan {$visit->visit_no} dipindahkan ke poliklinik baru.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function cancelVisit(Request $request, Visit $visit, PatientRegistrationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $service->cancelVisit($visit, $validated['reason'], $request->user());

            return back()->with('success', "Kunjungan {$visit->visit_no} dibatalkan.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
