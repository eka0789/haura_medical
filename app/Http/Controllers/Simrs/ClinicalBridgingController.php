<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\Visit;
use App\Services\Simrs\ClinicalBridgingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ClinicalBridgingController extends Controller
{
    public function verifyBpjs(Request $request, ClinicalBridgingService $bridging): JsonResponse
    {
        $validated = $request->validate([
            'nomor' => ['required', 'string', 'min:8', 'max:32'],
            'tipe' => ['nullable', 'integer', 'in:1,2'],
        ]);

        $res = $bridging->verifyBpjsParticipant(
            $validated['nomor'],
            (int) ($validated['tipe'] ?? 1),
            $request->user()
        );

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function issueSep(Request $request, Visit $visit, ClinicalBridgingService $bridging): RedirectResponse
    {
        $validated = $request->validate([
            'no_kartu' => ['nullable', 'string', 'max:32'],
            'no_rujukan' => ['nullable', 'string', 'max:50'],
            'asal_rujukan' => ['nullable', 'in:1,2'],
            'tgl_rujukan' => ['nullable', 'date'],
            'ppk_rujukan' => ['nullable', 'string', 'max:30'],
            'diag_awal' => ['nullable', 'string', 'max:30'],
            'kelas_rawat' => ['nullable', 'in:1,2,3'],
            'kls_rawat_naik' => ['nullable', 'string', 'max:10'],
            'tujuan_kunj' => ['nullable', 'in:0,1,2'],
            'assesment_pel' => ['nullable', 'string', 'max:10'],
            'no_surat_kontrol' => ['nullable', 'string', 'max:50'],
            'laka_lantas' => ['nullable', 'in:0,1,2,3'],
            'katarak' => ['nullable', 'in:0,1'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $res = $bridging->issueSepForVisit($visit, $validated, $request->user());

        if (! $res['ok']) {
            return back()->withErrors(['error' => $res['message']]);
        }

        return back()->with('success', $res['message']);
    }

    public function syncSatuSehat(Request $request, Visit $visit, ClinicalBridgingService $bridging): RedirectResponse
    {
        $res = $bridging->syncVisitToSatuSehat($visit, 'manual_ui', $request->user());

        if (! $res['ok']) {
            return back()->withErrors(['error' => $res['message']]);
        }

        return back()->with('success', $res['message']);
    }

    public function syncAplicares(Request $request, ClinicalBridgingService $bridging): RedirectResponse
    {
        $res = $bridging->syncAplicaresBedAvailability($request->user());

        return back()->with('success', $res['message']);
    }
}
