<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\CasemixClaim;
use App\Models\Simrs\IcdCode;
use App\Models\Simrs\Visit;
use App\Services\Simrs\CasemixService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CasemixController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Simrs/Casemix', [
            'claims' => CasemixClaim::with([
                'patient:id,medical_record_no,name',
                'visit:id,visit_no,visit_type,no_sep,status',
                'coder:id,name',
                'verifier:id,name',
            ])->latest('id')->limit(50)->get(),
            'visits' => Visit::with([
                'patient:id,medical_record_no,name',
                'insurer:id,code,name',
                'medicalRecord:id,visit_id,primary_icd10,primary_icd10_display,procedures_icd9,is_locked',
                'invoice:id,visit_id,total_amount,status',
            ])
                ->whereNotIn('status', ['CANCELLED'])
                ->latest('registered_at')
                ->limit(40)
                ->get(),
            'icd10List' => IcdCode::where('system', 'ICD-10')->where('is_active', true)->orderBy('code')->limit(50)->get(['code', 'description', 'description_id']),
            'icd9List' => IcdCode::where('system', 'ICD-9-CM')->where('is_active', true)->orderBy('code')->limit(50)->get(['code', 'description', 'description_id']),
        ]);
    }

    public function group(Request $request, Visit $visit, CasemixService $casemix): RedirectResponse
    {
        $validated = $request->validate([
            'care_type' => ['nullable', 'in:RAJAL,RANAP,IGD'],
            'care_class' => ['nullable', 'in:VVIP,VIP,KELAS_1,KELAS_2,KELAS_3,ICU,HCU'],
            'primary_icd10' => ['required', 'string', 'max:20'],
            'secondary_icd10' => ['nullable', 'array'],
            'procedures_icd9' => ['nullable', 'array'],
        ]);

        try {
            $claim = $casemix->groupVisit($visit, $validated, $request->user());

            return back()->with('success', "Grouper {$claim->claim_no} selesai: INA-CBG {$claim->inacbg_code} (Tarif Rp ".number_format((float) $claim->grouper_tariff, 0, ',', '.').').');
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function transition(Request $request, CasemixClaim $claim, CasemixService $casemix): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:verify,submit,pending'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $updated = $casemix->verifyAndSubmit($claim, $validated['action'], $validated['reason'] ?? null, $request->user());

            return back()->with('success', "Status klaim {$updated->claim_no} diperbarui menjadi {$updated->status}.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
