<?php

namespace App\Services\Interop;

use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\InteropMessage;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;

class DicomPacsService
{
    public function attachStudyMetadata(DiagnosticOrder $order, array $data, ?User $actor = null): DiagnosticOrder
    {
        $studyUid = trim((string) $data['dicom_study_uid']);
        if (! preg_match('/^[0-9]+(\.[0-9]+){2,}$/', $studyUid)) {
            throw new DomainException('Format DICOM StudyInstanceUID tidak valid (harus berupa OID numerik bertitik).', 422);
        }

        $viewerUrl = ! empty($data['pacs_viewer_url'])
            ? trim((string) $data['pacs_viewer_url'])
            : rtrim((string) config('simrs.pacs.base_url'), '/').'/viewer?StudyInstanceUIDs='.urlencode($studyUid);

        $this->assertSafePacsUrl($viewerUrl);

        $order->update([
            'dicom_study_uid' => $studyUid,
            'pacs_viewer_url' => $viewerUrl,
        ]);

        InteropMessage::create([
            'protocol' => 'DICOM_PACS',
            'direction' => 'INBOUND',
            'message_type' => 'STUDY_METADATA',
            'external_ref' => $studyUid,
            'diagnostic_order_id' => $order->id,
            'status' => 'PROCESSED',
            'payload_redacted' => json_encode([
                'order_no' => $order->order_no,
                'dicom_study_uid' => $studyUid,
                'pacs_viewer_url' => $viewerUrl,
            ], JSON_UNESCAPED_SLASHES),
            'processed_at' => now(),
        ]);

        AuditTrailService::record(
            action: 'interop.pacs.study_attached',
            module: 'interop',
            auditableType: DiagnosticOrder::class,
            auditableId: $order->id,
            newValues: ['dicom_study_uid' => $studyUid],
            actor: $actor
        );

        return $order->fresh();
    }

    private function assertSafePacsUrl(string $url): void
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new DomainException('URL PACS viewer tidak valid.', 422);
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new DomainException('Skema URL PACS harus http atau https.', 422);
        }

        $allowedHosts = (array) config('simrs.pacs.allowed_hosts', []);
        if (! in_array($host, $allowedHosts, true)) {
            throw new DomainException("Host PACS '{$host}' tidak masuk allowlist PACS_ALLOWED_HOSTS (anti-SSRF).", 422);
        }
    }
}
