<?php

namespace App\Jobs;

use App\Models\Simrs\Visit;
use App\Services\Simrs\ClinicalBridgingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncSimrsToSatuSehatJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly int $visitId,
        public readonly string $trigger = 'auto',
    ) {}

    public function handle(ClinicalBridgingService $bridging): void
    {
        $visit = Visit::query()->find($this->visitId);
        if (! $visit) {
            return;
        }

        try {
            $bridging->syncVisitToSatuSehat($visit, $this->trigger);
        } catch (Throwable $e) {
            Log::warning('SyncSimrsToSatuSehatJob failed non-fatally', [
                'visit_id' => $this->visitId,
                'trigger' => $this->trigger,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
