<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Simrs\MaternityDelivery;
use App\Models\Simrs\Surgery;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Services\Simrs\SurgeryMaternityService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BedahKebidananController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Simrs/BedahKebidanan', [
            'surgeries' => Surgery::with([
                'patient:id,medical_record_no,name',
                'visit:id,visit_no',
                'surgeon:id,name',
                'anesthesiologist:id,name',
                'tariff:id,code,name,price',
            ])->latest('scheduled_at')->limit(40)->get(),
            'deliveries' => MaternityDelivery::with([
                'patient:id,medical_record_no,name',
                'visit:id,visit_no',
                'obstetrician:id,name',
                'babyPatient:id,medical_record_no,name',
            ])->latest('delivery_at')->limit(40)->get(),
            'visits' => Visit::with('patient:id,medical_record_no,name')
                ->whereNotIn('status', ['CANCELLED'])
                ->latest('registered_at')
                ->limit(40)
                ->get(['id', 'visit_no', 'patient_id', 'visit_type', 'doctor_id']),
            'doctors' => Doctor::where('is_active', true)->orderBy('name')->get(['id', 'name', 'specialization']),
            'tariffs' => Tariff::where('category', 'ACTION')->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'price']),
        ]);
    }

    public function scheduleSurgery(Request $request, SurgeryMaternityService $service): RedirectResponse
    {
        $validated = $request->validate([
            'visit_id' => ['required', 'exists:visits,id'],
            'operating_room' => ['required', 'string', 'max:50'],
            'schedule_type' => ['required', 'in:ELEKTIF,CITO'],
            'procedure_name' => ['required', 'string', 'max:200'],
            'icd9cm_code' => ['nullable', 'string', 'max:30'],
            'surgeon_id' => ['nullable', 'exists:doctors,id'],
            'anesthesiologist_id' => ['nullable', 'exists:doctors,id'],
            'anesthesia_type' => ['required', 'in:GENERAL,SPINAL,EPIDURAL,LOKAL,REGIONAL'],
            'scheduled_at' => ['nullable', 'date'],
            'tariff_id' => ['nullable', 'exists:tariffs,id'],
        ]);

        try {
            $visit = Visit::findOrFail($validated['visit_id']);
            $surgery = $service->scheduleSurgery($visit, $validated, $request->user());

            return back()->with('success', "Jadwal operasi {$surgery->surgery_no} berhasil dibuat.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function updateWhoChecklist(Request $request, Surgery $surgery, SurgeryMaternityService $service): RedirectResponse
    {
        $validated = $request->validate([
            'sign_in' => ['required', 'boolean'],
            'time_out' => ['required', 'boolean'],
            'sign_out' => ['required', 'boolean'],
        ]);

        try {
            $service->updateWhoChecklist($surgery, $validated, $request->user());

            return back()->with('success', "WHO Surgical Safety Checklist {$surgery->surgery_no} diperbarui.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function completeSurgery(Request $request, Surgery $surgery, SurgeryMaternityService $service): RedirectResponse
    {
        $validated = $request->validate([
            'aldrete_score' => ['required', 'integer', 'min:0', 'max:10'],
            'operative_report' => ['required', 'string'],
            'anesthesia_notes' => ['nullable', 'string'],
        ]);

        try {
            $service->completeSurgery($surgery, $validated, $request->user());

            return back()->with('success', "Operasi {$surgery->surgery_no} selesai — tagihan & jasa medis dicatat.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function recordDelivery(Request $request, SurgeryMaternityService $service): RedirectResponse
    {
        $validated = $request->validate([
            'visit_id' => ['required', 'exists:visits,id'],
            'obstetrician_id' => ['nullable', 'exists:doctors,id'],
            'gravida_para_abortus' => ['required', 'string', 'max:30'],
            'gestational_weeks' => ['nullable', 'integer', 'min:20', 'max:44'],
            'delivery_method' => ['required', 'in:SPONTAN,VACUUM,FORCEPS,SECTIO_CAESAREA'],
            'partograph_notes' => ['nullable', 'string'],
            'baby_gender' => ['nullable', 'in:male,female,unknown'],
            'baby_weight_grams' => ['nullable', 'integer', 'min:300', 'max:7000'],
            'baby_length_cm' => ['nullable', 'integer', 'min:20', 'max:70'],
            'apgar_1m' => ['nullable', 'integer', 'min:0', 'max:10'],
            'apgar_5m' => ['nullable', 'integer', 'min:0', 'max:10'],
            'register_newborn' => ['nullable', 'boolean'],
            'complications' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $visit = Visit::findOrFail($validated['visit_id']);
            $delivery = $service->recordDelivery($visit, $validated, $request->user());

            return back()->with('success', "Persalinan {$delivery->delivery_no} berhasil dicatat.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
