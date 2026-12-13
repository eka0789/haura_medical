<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\Patient;
use App\Models\Simrs\Prescription;
use App\Models\Simrs\Visit;
use App\Services\Audit\AuditTrailService;
use App\Services\Simrs\ClinicalPrintService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClinicalPrintController extends Controller
{
    public function __construct(
        private readonly ClinicalPrintService $printService
    ) {}

    public function resumeMedis(Request $request, Visit $visit): View
    {
        AuditTrailService::recordPhiAccess('phi.print', 'rme', Visit::class, $visit->id, 'Cetak Resume Medis', $request);

        return view('print.resume-medis', $this->printService->resumeMedisData($visit));
    }

    public function wristband(Request $request, Patient $patient): View
    {
        AuditTrailService::recordPhiAccess('phi.print', 'registrasi', Patient::class, $patient->id, 'Cetak Gelang Identitas Pasien', $request);

        return view('print.wristband', $this->printService->wristbandData($patient));
    }

    public function pharmacyLabels(Request $request, Prescription $prescription): View
    {
        AuditTrailService::recordPhiAccess('phi.print', 'farmasi', Prescription::class, $prescription->id, 'Cetak E-Etiket Obat', $request);

        return view('print.pharmacy-labels', $this->printService->pharmacyLabelsData($prescription));
    }

    public function diagnosticResult(Request $request, DiagnosticOrder $order): View
    {
        AuditTrailService::recordPhiAccess('phi.print', 'penunjang', DiagnosticOrder::class, $order->id, 'Cetak Hasil Penunjang', $request);

        return view('print.diagnostic-result', $this->printService->diagnosticResultData($order));
    }

    public function sep(Request $request, Visit $visit): View
    {
        AuditTrailService::recordPhiAccess('phi.print', 'registrasi', Visit::class, $visit->id, 'Cetak Slip SEP / Kunjungan', $request);

        return view('print.sep', $this->printService->sepData($visit));
    }

    public function verifyPublic(string $hash): View
    {
        return view('print.verify-document', $this->printService->verifyPublicDocumentHash($hash));
    }
}
