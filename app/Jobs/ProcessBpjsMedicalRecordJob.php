<?php

namespace App\Jobs;

use App\Models\BpjsMedicalRecordJob;
use App\Models\BpjsMedicalRecordPayload;
use App\Services\Bpjs\BridgingV3;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProcessBpjsMedicalRecordJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $jobId,
        public readonly int $payloadId,
        public readonly array $requestPayload,
    ) {}

    public function uniqueId(): string
    {
        return 'bpjs-mr-'.$this->jobId;
    }

    public function handle(BridgingV3 $bpjs): void
    {
        $job = BpjsMedicalRecordJob::findOrFail($this->jobId);
        if ($job->status === 'sent') {
            return;
        }

        $payloadRecord = BpjsMedicalRecordPayload::findOrFail($this->payloadId);
        $query = $bpjs->insertMedicalRecord($this->requestPayload);

        if (! $query->exec()) {
            $err = $bpjs->getError();
            $errMessage = (string) ($err['message'] ?? 'Upstream BPJS Medical Record error');
            $errCode = (string) ($err['code'] ?? '500');

            DB::transaction(function () use ($job, $payloadRecord, $bpjs, $errMessage, $errCode) {
                $job->update([
                    'status' => $this->attempts() >= $this->tries ? 'failed' : 'retrying',
                    'last_error' => $errMessage,
                ]);

                $payloadRecord->update([
                    'request_json' => json_encode($this->requestPayload, JSON_UNESCAPED_SLASHES),
                    'response_json' => json_encode([
                        'metaData' => $bpjs->getMetaData(),
                        'response' => $bpjs->getResponse(),
                    ], JSON_UNESCAPED_SLASHES),
                    'bpjs_response_code' => $errCode,
                    'bpjs_response_message' => $errMessage,
                ]);
            });

            // Throw so Laravel retries up to $tries with $backoff instead of immediate permanent fail
            throw new RuntimeException('BPJS Medical Record error: '.$errMessage);
        }

        DB::transaction(function () use ($job, $payloadRecord, $bpjs) {
            $job->update([
                'status' => 'sent',
                'last_error' => null,
                'sent_at' => now(),
            ]);

            $payloadRecord->update([
                'request_json' => json_encode($this->requestPayload, JSON_UNESCAPED_SLASHES),
                'response_json' => json_encode([
                    'metaData' => $bpjs->getMetaData(),
                    'response' => $bpjs->getResponse(),
                ], JSON_UNESCAPED_SLASHES),
                'bpjs_response_code' => (string) $bpjs->getMetaData()->code,
                'bpjs_response_message' => (string) $bpjs->getMetaData()->message,
            ]);
        });
    }

    public function failed(\Throwable $e): void
    {
        BpjsMedicalRecordJob::where('id', $this->jobId)->update([
            'status' => 'failed',
            'last_error' => $e->getMessage(),
        ]);
    }
}
