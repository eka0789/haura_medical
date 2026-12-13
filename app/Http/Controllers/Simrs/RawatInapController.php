<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Simrs\Bed;
use App\Models\Simrs\InpatientAdmission;
use App\Models\Simrs\Room;
use App\Models\Simrs\Visit;
use App\Services\Simrs\InpatientService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RawatInapController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Simrs/RawatInap', [
            'admissions' => InpatientAdmission::with([
                'patient:id,medical_record_no,name',
                'visit:id,visit_no,status',
                'room:id,code,name,care_class',
                'bed:id,code,bed_number,status',
                'attendingDoctor:id,name',
                'transfers.fromBed:id,code',
                'transfers.toBed:id,code',
            ])->latest('admitted_at')->limit(40)->get(),
            'rooms' => Room::with('beds')->where('is_active', true)->orderBy('care_class')->get(),
            'availableBeds' => Bed::with('room:id,name,care_class,daily_rate')->where('status', 'AVAILABLE')->where('is_active', true)->get(),
            'eligibleVisits' => Visit::with('patient:id,medical_record_no,name')
                ->doesntHave('inpatientAdmission')
                ->whereNotIn('status', ['COMPLETED', 'CANCELLED'])
                ->latest('registered_at')
                ->limit(30)
                ->get(),
            'doctors' => Doctor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function admit(Request $request, InpatientService $service): RedirectResponse
    {
        $validated = $request->validate([
            'visit_id' => ['required', 'exists:visits,id'],
            'bed_id' => ['required', 'exists:beds,id'],
            'care_class' => ['required', 'string', 'max:30'],
            'attending_doctor_id' => ['nullable', 'exists:doctors,id'],
        ]);

        try {
            $visit = Visit::findOrFail($validated['visit_id']);
            $admission = $service->admit(
                $visit,
                (int) $validated['bed_id'],
                $validated['care_class'],
                $request->user(),
                $validated['attending_doctor_id'] ?? null
            );

            return back()->with('success', "Admisi rawat inap {$admission->admission_no} berhasil.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function transferBed(Request $request, InpatientAdmission $admission, InpatientService $service): RedirectResponse
    {
        $validated = $request->validate([
            'new_bed_id' => ['required', 'exists:beds,id'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $service->transferBed($admission, (int) $validated['new_bed_id'], $validated['reason'], $request->user());

            return back()->with('success', "Perpindahan kamar {$admission->admission_no} berhasil.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function discharge(Request $request, InpatientAdmission $admission, InpatientService $service): RedirectResponse
    {
        $validated = $request->validate([
            'disposition' => ['required', 'in:PULANG,RUJUK,MENINGGAL'],
            'discharge_summary' => ['required', 'string'],
            'force_unpaid_override' => ['nullable', 'boolean'],
        ]);

        try {
            $service->discharge($admission, $validated, $request->user());

            return back()->with('success', "Pasien {$admission->admission_no} telah dipulangkan & tempat tidur dibebaskan.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
