<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Visit;
use App\Services\Audit\AuditTrailService;
use App\Services\Simrs\PatientRegistrationService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class IgdController extends Controller
{
    public function index(): Response
    {
        $visits = Visit::with(['patient:id,medical_record_no,name,nik,is_unidentified,allergies', 'doctor:id,name', 'medicalRecord:id,visit_id,is_locked'])
            ->where('visit_type', 'IGD')
            ->latest('registered_at')
            ->limit(40)
            ->get()
            ->map(function (Visit $visit) {
                $arr = $visit->toArray();
                if (! empty($arr['patient']['nik'])) {
                    $nik = (string) $arr['patient']['nik'];
                    $arr['patient']['nik'] = strlen($nik) > 8
                        ? substr($nik, 0, 4).str_repeat('*', strlen($nik) - 8).substr($nik, -4)
                        : str_repeat('*', strlen($nik));
                }

                return $arr;
            });

        return Inertia::render('Simrs/Igd', [
            'visits' => $visits,
            'doctors' => Doctor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'insurers' => Insurer::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function registerEmergency(Request $request, PatientRegistrationService $reg): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:150'],
            'nik' => ['nullable', 'string', 'max:32'],
            'gender' => ['nullable', 'in:male,female,other,unknown'],
            'triage_level' => ['required', 'in:MERAH,KUNING,HIJAU,HITAM'],
            'chief_complaint' => ['required', 'string', 'max:255'],
            'doctor_id' => ['nullable', 'exists:doctors,id'],
            'insurer_id' => ['nullable', 'exists:insurers,id'],
            'is_unidentified' => ['nullable', 'boolean'],
        ]);

        try {
            $igdPoliId = Poliklinik::where('code', 'IGD')->value('id');
            $visit = $reg->registerVisit([
                'name' => $validated['name'] ?: 'Mr/Ms X (Darurat IGD)',
                'nik' => $validated['nik'] ?: null,
                'gender' => $validated['gender'] ?? 'unknown',
                'is_unidentified' => (bool) ($validated['is_unidentified'] ?? empty($validated['nik'])),
                'visit_type' => 'IGD',
                'poliklinik_id' => $igdPoliId,
                'doctor_id' => $validated['doctor_id'] ?? null,
                'insurer_id' => $validated['insurer_id'] ?? null,
                'triage_level' => $validated['triage_level'],
                'chief_complaint' => $validated['chief_complaint'],
            ], $request->user());

            return back()->with('success', "Pasien IGD terdaftar cepat: {$visit->visit_no} (Triase {$visit->triage_level}).");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function updateTriage(Request $request, Visit $visit, AuditTrailService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'triage_level' => ['required', 'in:MERAH,KUNING,HIJAU,HITAM'],
            'status' => ['required', 'in:TRIAGE,IN_EXAMINATION,OBSERVATION,COMPLETED'],
            'disposition' => ['nullable', 'in:PULANG,RAWAT_INAP,RUJUK,MENINGGAL'],
        ]);

        try {
            $old = DB::transaction(function () use ($visit, $validated) {
                $locked = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();

                if ($locked->visit_type !== 'IGD') {
                    throw new DomainException('Kunjungan ini bukan kunjungan IGD.', 422);
                }

                if ($locked->status === 'CANCELLED') {
                    throw new DomainException('Kunjungan IGD yang dibatalkan tidak dapat diperbarui.', 422);
                }

                $oldState = ['triage_level' => $locked->triage_level, 'status' => $locked->status];
                $locked->update($validated + ($validated['status'] === 'COMPLETED' ? ['completed_at' => now()] : []));

                return $oldState;
            });

            AuditTrailService::record('simrs.igd.triage_updated', 'igd', Visit::class, $visit->id, $old, $validated, null, $request);

            return back()->with('success', "Status & triase IGD {$visit->visit_no} diperbarui.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
