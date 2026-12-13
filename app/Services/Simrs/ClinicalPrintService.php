<?php

namespace App\Services\Simrs;

use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\MedicalDocument;
use App\Models\Simrs\MedicalRecord;
use App\Models\Simrs\Patient;
use App\Models\Simrs\Prescription;
use App\Models\Simrs\Visit;
use App\Support\Security\SvgBarcodeGenerator;

class ClinicalPrintService
{
    /**
     * @return array<string, mixed>
     */
    public function resumeMedisData(Visit $visit): array
    {
        $visit->load([
            'patient',
            'poliklinik',
            'doctor',
            'insurer',
            'medicalRecord.signer',
            'medicalRecord.addendums.author',
            'prescriptions.items.medicine',
            'diagnosticOrders' => fn ($q) => $q->whereIn('status', ['RESULT_ENTERED', 'VERIFIED']),
        ]);

        $record = $visit->medicalRecord;
        $hash = $record?->electronic_signature_hash ?: hash('sha256', 'DRAFT-'.$visit->visit_no);
        $verifyUrl = url('/verify-document/'.$hash);

        return [
            'hospitalName' => config('simrs.hospital.name', 'HAURA MEDICAL'),
            'hospitalCode' => config('simrs.hospital.code', 'RS-001'),
            'visit' => $visit,
            'record' => $record,
            'signatureHash' => $hash,
            'isSigned' => (bool) ($record?->is_locked && $record?->electronic_signature_hash),
            'verifyUrl' => $verifyUrl,
            'qrSvg' => SvgBarcodeGenerator::qrMatrixSvg($verifyUrl, 84),
            'printedAt' => now()->format('d M Y H:i').' WIB',
        ];
    }

    /**
     * SKP 1 Patient Identification Wristband (2+ identifiers: Name, DOB, MRN).
     *
     * @return array<string, mixed>
     */
    public function wristbandData(Patient $patient): array
    {
        return [
            'hospitalName' => config('simrs.hospital.name', 'HAURA MEDICAL'),
            'patient' => $patient,
            'barcodeSvg' => SvgBarcodeGenerator::codeSvg($patient->medical_record_no, 34),
            'printedAt' => now()->format('d M Y H:i'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function pharmacyLabelsData(Prescription $prescription): array
    {
        $prescription->load(['patient', 'doctor', 'visit.poliklinik', 'items.medicine']);

        return [
            'hospitalName' => config('simrs.hospital.name', 'HAURA MEDICAL'),
            'prescription' => $prescription,
            'barcodeSvg' => SvgBarcodeGenerator::codeSvg($prescription->prescription_no, 28),
            'printedAt' => now()->format('d M Y H:i'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function diagnosticResultData(DiagnosticOrder $order): array
    {
        $order->load(['patient', 'visit.poliklinik', 'orderedBy', 'verifiedBy', 'criticalAcknowledgedBy']);
        $sealPayload = url('/verify-document/'.hash('sha256', $order->order_no.'|'.$order->id));

        return [
            'hospitalName' => config('simrs.hospital.name', 'HAURA MEDICAL'),
            'order' => $order,
            'barcodeSvg' => SvgBarcodeGenerator::codeSvg($order->order_no, 30),
            'qrSvg' => SvgBarcodeGenerator::qrMatrixSvg($sealPayload, 76),
            'printedAt' => now()->format('d M Y H:i').' WIB',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sepData(Visit $visit): array
    {
        $visit->load(['patient', 'poliklinik', 'doctor', 'insurer', 'medicalRecord']);

        return [
            'hospitalName' => config('simrs.hospital.name', 'HAURA MEDICAL'),
            'hospitalCode' => config('simrs.hospital.code', 'RS-001'),
            'visit' => $visit,
            'barcodeSvg' => SvgBarcodeGenerator::codeSvg($visit->no_sep ?: $visit->visit_no, 34),
            'printedAt' => now()->format('d M Y H:i').' WIB',
        ];
    }

    /**
     * Public verification of a TTE signature hash without exposing any patient PII.
     *
     * @return array<string, mixed>
     */
    public function verifyPublicDocumentHash(string $hash): array
    {
        $cleanHash = trim($hash);
        if (! preg_match('/^[a-f0-9]{64}$/i', $cleanHash)) {
            return [
                'valid' => false,
                'document_type' => null,
                'document_no' => null,
                'signer_name' => null,
                'signed_at' => null,
                'provider' => null,
                'hospital_name' => config('simrs.hospital.name', 'HAURA MEDICAL'),
            ];
        }

        $rme = MedicalRecord::query()
            ->with('signer:id,name')
            ->where('electronic_signature_hash', $cleanHash)
            ->first();

        if ($rme) {
            return [
                'valid' => true,
                'document_type' => 'Resume Medis / RME Elektronik',
                'document_no' => 'RME-'.$rme->id,
                'signer_name' => $rme->signer?->name ?? 'Dokter DPJP',
                'signed_at' => $rme->signed_at?->format('d M Y H:i').' WIB',
                'provider' => strtoupper((string) ($rme->tte_provider ?? 'LOCAL_PKI')),
                'hospital_name' => config('simrs.hospital.name', 'HAURA MEDICAL'),
            ];
        }

        $doc = MedicalDocument::query()
            ->with('issuedBy:id,name')
            ->where('electronic_signature_hash', $cleanHash)
            ->first();

        if ($doc) {
            return [
                'valid' => true,
                'document_type' => $doc->document_type,
                'document_no' => $doc->document_no,
                'signer_name' => $doc->issuedBy?->name ?? 'Pejabat Klinis RS',
                'signed_at' => $doc->issued_at?->format('d M Y H:i').' WIB',
                'provider' => 'LOCAL_PKI',
                'hospital_name' => config('simrs.hospital.name', 'HAURA MEDICAL'),
            ];
        }

        return [
            'valid' => false,
            'document_type' => null,
            'document_no' => null,
            'signer_name' => null,
            'signed_at' => null,
            'provider' => null,
            'hospital_name' => config('simrs.hospital.name', 'HAURA MEDICAL'),
        ];
    }
}
