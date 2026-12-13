<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Simrs\Bed;
use App\Models\Simrs\CpptNote;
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
                'visit.prescriptions.items.medicine:id,name,unit',
                'room:id,code,name,care_class,daily_rate',
                'bed:id,code,bed_number,status',
                'attendingDoctor:id,name',
                'transfers.fromBed:id,code',
                'transfers.toBed:id,code',
                'cpptNotes' => fn ($q) => $q->with(['author:id,name', 'verifier:id,name'])->latest('id'),
                'medicationAdministrations' => fn ($q) => $q->with('administeredBy:id,name')->latest('administered_at'),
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
            'require_cleaning' => ['nullable', 'boolean'],
        ]);
        $validated['require_cleaning'] = $request->has('require_cleaning')
            ? $request->boolean('require_cleaning')
            : true;

        try {
            $service->discharge($admission, $validated, $request->user());

            return back()->with('success', "Pasien {$admission->admission_no} telah dipulangkan & bed masuk antrean sterilisasi PPI.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function markBedClean(Request $request, Bed $bed, InpatientService $service): RedirectResponse
    {
        try {
            $service->markBedClean($bed, $request->user());

            return back()->with('success', "Tempat tidur {$bed->code} selesai disterilisasi & siap digunakan kembali.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function storeCppt(Request $request, InpatientAdmission $admission, InpatientService $service): RedirectResponse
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
            $visit = $admission->visit()->firstOrFail();
            $service->addCpptNote($visit, $validated, $request->user(), $admission);

            return back()->with('success', "Catatan CPPT {$validated['profession']} ditambahkan ke rekam medis {$admission->admission_no}.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function verifyCppt(Request $request, CpptNote $note, InpatientService $service): RedirectResponse
    {
        try {
            $service->verifyCpptByDpjp($note, $request->user());

            return back()->with('success', 'Catatan CPPT telah diverifikasi oleh DPJP.');
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function storeEmar(Request $request, InpatientAdmission $admission, InpatientService $service): RedirectResponse
    {
        $validated = $request->validate([
            'prescription_id' => ['nullable', 'exists:prescriptions,id'],
            'medicine_name' => ['required', 'string', 'max:180'],
            'dose' => ['required', 'string', 'max:80'],
            'route' => ['required', 'in:ORAL,IV,IM,SC,TOPICAL,INHALASI'],
            'status' => ['required', 'in:GIVEN,HELD,REFUSED'],
            'notes' => ['nullable', 'string', 'max:255'],
            'patient_barcode_scanned' => ['nullable', 'boolean'],
            'medicine_barcode_scanned' => ['nullable', 'boolean'],
            'verified_five_rights' => ['nullable', 'boolean'],
        ]);

        try {
            $service->recordMedicationAdministration($admission, $validated, $request->user());

            return back()->with('success', "Pemberian obat {$validated['medicine_name']} dicatat pada e-MAR.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function billDaily(Request $request, InpatientService $service): RedirectResponse
    {
        $result = $service->billDailyRoomCharges(now(), $request->user());

        return back()->with('success', sprintf(
            'Tagihan kamar harian (%s): %d admisi ditagihkan (Rp %s), %d dilewati.',
            $result['date'],
            $result['billed_count'],
            number_format($result['total_amount'], 0, ',', '.'),
            $result['skipped_count']
        ));
    }
}
