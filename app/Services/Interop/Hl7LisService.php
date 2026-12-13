<?php

namespace App\Services\Interop;

use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\InteropMessage;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class Hl7LisService
{
    /**
     * Ingest HL7 v2 ORU^R01 laboratory observation result message.
     *
     * @return array<string, mixed>
     */
    public function ingestOruR01(string $rawHl7, ?User $actor = null): array
    {
        $lines = preg_split("/\r\n|\n|\r/", trim($rawHl7)) ?: [];
        $segments = array_values(array_filter(array_map('trim', $lines)));

        if (empty($segments) || ! str_starts_with($segments[0], 'MSH|')) {
            throw new DomainException('Format HL7 v2 tidak valid: segmen MSH wajib di baris pertama.', 422);
        }

        $mshParts = explode('|', $segments[0]);
        $messageControlId = $mshParts[9] ?? ('HL7-'.now()->format('YmdHis'));
        $orderNo = null;
        $obxItems = [];
        $hasCritical = false;

        foreach ($segments as $seg) {
            $fields = explode('|', $seg);
            $type = $fields[0] ?? '';

            if ($type === 'OBR') {
                $orderNo = trim((string) ($fields[2] ?? $fields[3] ?? ''));
            } elseif ($type === 'OBX') {
                $obsId = $fields[3] ?? '';
                $obsParts = explode('^', $obsId);
                $paramName = trim((string) ($obsParts[1] ?? $obsParts[0] ?? 'Parameter'));
                $value = trim((string) ($fields[5] ?? ''));
                $unit = trim((string) ($fields[6] ?? ''));
                $refRange = trim((string) ($fields[7] ?? ''));
                $abnormalFlag = strtoupper(trim((string) ($fields[8] ?? 'N')));

                $isCrit = in_array($abnormalFlag, ['HH', 'LL', 'CRIT', 'AA'], true);
                if ($isCrit) {
                    $hasCritical = true;
                }

                $obxItems[] = [
                    'parameter' => $paramName,
                    'value' => $value,
                    'unit' => $unit,
                    'reference_range' => $refRange,
                    'flag' => $abnormalFlag ?: 'N',
                ];
            }
        }

        if (! $orderNo || empty($obxItems)) {
            throw new DomainException('Pesan HL7 ORU^R01 harus memuat nomor order (OBR) dan minimal 1 hasil (OBX).', 422);
        }

        $redactedPayload = $this->redactHl7Pid($segments);

        return DB::transaction(function () use ($orderNo, $obxItems, $hasCritical, $messageControlId, $redactedPayload, $actor) {
            $order = DiagnosticOrder::query()->where('order_no', $orderNo)->lockForUpdate()->first();

            if (! $order) {
                InteropMessage::create([
                    'protocol' => 'HL7_V2',
                    'direction' => 'INBOUND',
                    'message_type' => 'ORU^R01',
                    'external_ref' => $messageControlId,
                    'status' => 'FAILED',
                    'payload_redacted' => $redactedPayload,
                    'error_message' => "DiagnosticOrder {$orderNo} tidak ditemukan.",
                ]);

                throw new DomainException("Order penunjang {$orderNo} tidak ditemukan.", 404);
            }

            $summaryLines = array_map(
                static fn (array $item) => sprintf('%s: %s %s [%s]', $item['parameter'], $item['value'], $item['unit'], $item['flag']),
                $obxItems
            );

            $order->update([
                'result_items' => $obxItems,
                'result_summary' => implode('; ', $summaryLines),
                'is_critical' => $order->is_critical || $hasCritical,
                'critical_reported_at' => ($order->is_critical || $hasCritical) ? ($order->critical_reported_at ?? now()) : null,
                'lis_external_id' => $messageControlId,
                'status' => $order->status === 'VERIFIED' ? 'VERIFIED' : 'RESULT_ENTERED',
            ]);

            $msg = InteropMessage::create([
                'protocol' => 'HL7_V2',
                'direction' => 'INBOUND',
                'message_type' => 'ORU^R01',
                'external_ref' => $messageControlId,
                'diagnostic_order_id' => $order->id,
                'status' => 'PROCESSED',
                'payload_redacted' => $redactedPayload,
                'processed_at' => now(),
            ]);

            AuditTrailService::record(
                action: 'interop.hl7.oru_ingested',
                module: 'interop',
                auditableType: DiagnosticOrder::class,
                auditableId: $order->id,
                newValues: [
                    'order_no' => $order->order_no,
                    'items_count' => count($obxItems),
                    'is_critical' => $order->is_critical,
                ],
                actor: $actor
            );

            return [
                'interop_message_id' => $msg->id,
                'order_no' => $order->order_no,
                'status' => $order->status,
                'is_critical' => $order->is_critical,
                'items_count' => count($obxItems),
            ];
        });
    }

    public function generateOrmO01(DiagnosticOrder $order): string
    {
        $order->loadMissing(['patient', 'tariff']);
        $ts = now()->format('YmdHis');
        $ctrl = 'ORM'.$order->id.$ts;
        $hospitalCode = config('simrs.hospital.code', 'RS-001');
        $rm = $order->patient?->medical_record_no ?? 'UNKNOWN';
        $gender = $order->patient?->gender ?? 'U';
        $dob = $order->patient?->birth_date?->format('Ymd') ?? '';
        $testCode = $order->tariff?->code ?? 'LAB';
        $testName = str_replace(['|', '^'], ' ', (string) $order->test_name);

        $segments = [
            "MSH|^~\\&|HAURA_SIMRS|{$hospitalCode}|LIS_ANALYZER|LAB|{$ts}||ORM^O01|{$ctrl}|P|2.5.1",
            "PID|1||{$rm}^^^SIMRS^MR||REDACTED||{$dob}|{$gender}",
            "ORC|NW|{$order->order_no}|||{$order->priority}",
            "OBR|1|{$order->order_no}||{$testCode}^{$testName}^LOCAL|||{$ts}",
        ];

        $payload = implode("\r", $segments);

        InteropMessage::create([
            'protocol' => 'HL7_V2',
            'direction' => 'OUTBOUND',
            'message_type' => 'ORM^O01',
            'external_ref' => $ctrl,
            'diagnostic_order_id' => $order->id,
            'status' => 'SENT',
            'payload_redacted' => $payload,
            'processed_at' => now(),
        ]);

        return $payload;
    }

    /**
     * @param  array<int, string>  $segments
     */
    private function redactHl7Pid(array $segments): string
    {
        $out = [];
        foreach ($segments as $seg) {
            if (str_starts_with($seg, 'PID|')) {
                $fields = explode('|', $seg);
                if (isset($fields[5])) {
                    $fields[5] = 'REDACTED';
                }
                if (isset($fields[11])) {
                    $fields[11] = 'REDACTED';
                }
                if (isset($fields[13])) {
                    $fields[13] = 'REDACTED';
                }
                $out[] = implode('|', $fields);
            } else {
                $out[] = $seg;
            }
        }

        return implode("\n", $out);
    }
}
