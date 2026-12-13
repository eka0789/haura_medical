<?php

namespace App\Jobs;

use App\Models\IntegrationSyncLog;
use App\Models\Simrs\Visit;
use App\Services\Simrs\ClinicalBridgingService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SyncSimrsToSatuSehatJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 60;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly int $visitId,
        public readonly string $trigger = 'auto',
    ) {}

    public function uniqueId(): string
    {
        return 'satusehat-visit-'.$this->visitId;
    }

    public function handle(ClinicalBridgingService $bridging): void
    {
        $visit = Visit::query()->find($this->visitId);
        if (! $visit) {
            return;
        }

        $isAsyncQueue = $this->job !== null && $this->job->getConnectionName() !== 'sync';

        try {
            $result = $bridging->syncVisitToSatuSehat($visit, $this->trigger);

            if (! $result['ok'] && $result['status'] !== 'skipped_unconfigured' && $isAsyncQueue) {
                throw new RuntimeException($result['message']);
            }
        } catch (Throwable $e) {
            if ($isAsyncQueue) {
                throw $e;
            }

            Log::warning('SyncSimrsToSatuSehatJob failed non-fatally on sync queue', [
                'visit_id' => $this->visitId,
                'trigger' => $this->trigger,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('SyncSimrsToSatuSehatJob exhausted retries', [
            'visit_id' => $this->visitId,
            'trigger' => $this->trigger,
            'error' => $exception->getMessage(),
        ]);

        IntegrationSyncLog::create([
            'target' => 'SATUSEHAT',
            'resource_type' => 'VisitOrchestrator',
            'local_reference_type' => Visit::class,
            'local_reference_id' => $this->visitId,
            'status' => 'failed',
            'http_status' => 502,
            'error_message' => mb_substr($exception->getMessage(), 0, 500),
            'payload_summary' => ['visit_id' => $this->visitId, 'trigger' => $this->trigger],
            'attempts' => $this->tries,
            'last_attempted_at' => now(),
        ]);
    }
}
