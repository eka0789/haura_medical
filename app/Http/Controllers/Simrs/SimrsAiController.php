<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\AiInteractionLog;
use App\Models\Simrs\Visit;
use App\Services\Ai\ClinicalAiService;
use App\Services\Ai\SimrsAiGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SimrsAiController extends Controller
{
    public function soapDraft(Request $request, Visit $visit, ClinicalAiService $ai): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:4000'],
        ]);

        return response()->json($ai->generateSoapDraft($visit, $validated['notes'], $request->user()));
    }

    public function dischargeResume(Request $request, Visit $visit, ClinicalAiService $ai): JsonResponse
    {
        return response()->json($ai->generateDischargeResume($visit, $request->user()));
    }

    public function casemixAudit(Request $request, Visit $visit, ClinicalAiService $ai): JsonResponse
    {
        return response()->json($ai->suggestIcdAndAuditClaim($visit, $request->user()));
    }

    public function cdssSafety(Request $request, Visit $visit, ClinicalAiService $ai): JsonResponse
    {
        $validated = $request->validate([
            'medicine_ids' => ['required', 'array', 'min:1'],
            'medicine_ids.*' => ['integer', 'exists:medicines,id'],
        ]);

        return response()->json($ai->analyzePrescriptionSafety($visit, $validated['medicine_ids'], $request->user()));
    }

    public function triageEws(Request $request, ClinicalAiService $ai): JsonResponse
    {
        $validated = $request->validate([
            'visit_id' => ['nullable', 'exists:visits,id'],
            'chief_complaint' => ['required', 'string', 'max:500'],
            'vitals' => ['nullable', 'array'],
        ]);

        $visit = ! empty($validated['visit_id']) ? Visit::find($validated['visit_id']) : null;

        return response()->json($ai->assessTriageAndEws($validated['vitals'] ?? [], $validated['chief_complaint'], $visit, $request->user()));
    }

    public function forecastOperations(Request $request, ClinicalAiService $ai): JsonResponse
    {
        return response()->json($ai->forecastOperations($request->user()));
    }

    public function executiveCopilot(Request $request, ClinicalAiService $ai): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:1000'],
        ]);

        return response()->json($ai->executiveCopilotQuery($validated['question'], $request->user()));
    }

    public function recordDecision(Request $request, AiInteractionLog $log, SimrsAiGateway $gateway): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:ACCEPTED,MODIFIED,REJECTED'],
        ]);

        $updated = $gateway->recordClinicianDecision($log, $validated['decision'], $request->user());

        return response()->json(['ok' => true, 'log' => $updated]);
    }
}
