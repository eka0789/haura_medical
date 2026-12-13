<?php

namespace App\Http\Controllers\Api\Interop;

use App\Http\Controllers\Controller;
use App\Models\Simrs\DiagnosticOrder;
use App\Services\Interop\DicomPacsService;
use App\Services\Interop\Hl7LisService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InteropGatewayController extends Controller
{
    public function ingestHl7Oru(Request $request, Hl7LisService $service): JsonResponse
    {
        $validated = $request->validate([
            'hl7_message' => ['required', 'string', 'max:50000'],
        ]);

        try {
            $result = $service->ingestOruR01($validated['hl7_message'], $request->user());

            return response()->json([
                'metaData' => ['code' => '200', 'message' => 'HL7 ORU^R01 diproses'],
                'response' => $result,
            ]);
        } catch (DomainException $e) {
            $status = in_array((int) $e->getCode(), [400, 403, 404, 409, 422], true) ? (int) $e->getCode() : 422;

            return response()->json([
                'metaData' => ['code' => (string) $status, 'message' => $e->getMessage()],
                'response' => null,
            ], $status);
        }
    }

    public function generateHl7Orm(DiagnosticOrder $order, Hl7LisService $service): JsonResponse
    {
        $hl7 = $service->generateOrmO01($order);

        return response()->json([
            'metaData' => ['code' => '200', 'message' => 'HL7 ORM^O01 dibuat'],
            'response' => [
                'order_no' => $order->order_no,
                'hl7_message' => $hl7,
            ],
        ]);
    }

    public function attachPacsStudy(Request $request, DiagnosticOrder $order, DicomPacsService $service): JsonResponse
    {
        $validated = $request->validate([
            'dicom_study_uid' => ['required', 'string', 'max:128'],
            'pacs_viewer_url' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $updated = $service->attachStudyMetadata($order, $validated, $request->user());

            return response()->json([
                'metaData' => ['code' => '200', 'message' => 'Metadata DICOM PACS ditautkan'],
                'response' => [
                    'order_no' => $updated->order_no,
                    'dicom_study_uid' => $updated->dicom_study_uid,
                    'pacs_viewer_url' => $updated->pacs_viewer_url,
                ],
            ]);
        } catch (DomainException $e) {
            $status = in_array((int) $e->getCode(), [400, 403, 404, 409, 422], true) ? (int) $e->getCode() : 422;

            return response()->json([
                'metaData' => ['code' => (string) $status, 'message' => $e->getMessage()],
                'response' => null,
            ], $status);
        }
    }
}
