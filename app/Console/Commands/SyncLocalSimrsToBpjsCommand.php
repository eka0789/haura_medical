<?php

namespace App\Console\Commands;

use App\Models\Antrean;
use App\Models\IntegrationSyncLog;
use App\Services\Antrian\AntrianBridgingService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

class SyncLocalSimrsToBpjsCommand extends Command
{
    protected $signature = 'simrs:sync-antrol
                            {--date= : Tanggal periksa YYYY-MM-DD (default: hari ini)}
                            {--daemon : Jalankan terus-menerus di background (polling agent)}
                            {--interval=10 : Interval polling dalam detik jika mode daemon}
                            {--dry-run : Pratinjau aliran task tanpa mengirim ke BPJS}';

    protected $description = 'Sinkronisasi antrean & timestamp Task ID 1-7 dari database lokal SIMRS ke BPJS Antrol';

    public function handle(AntrianBridgingService $antrianService): int
    {
        $this->info('===============================================================');
        $this->info('   SIMRS GATEWAY — BPJS ANTREAN ONLINE SYNC AGENT v2.1         ');
        $this->info('===============================================================');

        $isDaemon = (bool) $this->option('daemon');
        $isDryRun = (bool) $this->option('dry-run');
        $interval = max(3, (int) $this->option('interval'));
        $explicitDate = $this->option('date');

        $this->comment('Target Tanggal : '.($explicitDate ?: 'Dinamis (Hari Ini)'));
        $this->comment('Mode Eksekusi  : '.($isDaemon ? "Daemon Polling ({$interval}s)" : 'Single Pass'));
        if ($isDryRun) {
            $this->warn('PERINGATAN     : Mode Dry-Run Aktif (Simulasi, tidak mengirim ke BPJS)');
        }
        $this->newLine();

        do {
            $targetDate = $explicitDate ?: Carbon::today()->toDateString();
            $this->processSync($targetDate, $isDryRun, $antrianService);

            if ($isDaemon) {
                $this->line('<fg=gray>['.now()->toTimeString()."] Menunggu {$interval} detik untuk batch berikutnya...</>");
                sleep($interval);
            }
        } while ($isDaemon);

        $this->info('Sinkronisasi SIMRS ke BPJS Antrol selesai.');

        return Command::SUCCESS;
    }

    protected function processSync(string $targetDate, bool $isDryRun, AntrianBridgingService $antrianService): void
    {
        $antreans = Antrean::where('tanggalperiksa', $targetDate)
            ->where('jenispasien', 'JKN')
            ->orderBy('id', 'asc')
            ->get();

        if ($antreans->isEmpty()) {
            $this->line('<fg=gray>['.now()->toTimeString()."] Tidak ada antrean pasien JKN ditemukan pada {$targetDate}.</>");

            return;
        }

        $totalTasksUpdated = 0;

        foreach ($antreans as $antrean) {
            $syncedTasks = is_array($antrean->synced_tasks) ? $antrean->synced_tasks : [];

            $tasks = [
                1 => $antrean->task1_waktu,
                2 => $antrean->task2_waktu,
                3 => $antrean->task3_waktu,
                4 => $antrean->task4_waktu,
                5 => $antrean->task5_waktu,
                6 => $antrean->task6_waktu,
                7 => $antrean->task7_waktu,
            ];

            foreach ($tasks as $taskId => $waktuMs) {
                if (empty($waktuMs) || in_array($taskId, $syncedTasks, true)) {
                    continue;
                }

                $readableTime = date('Y-m-d H:i:s', (int) ($waktuMs / 1000));

                if ($isDryRun) {
                    $this->line(" [DRY-RUN] Booking: <fg=cyan>{$antrean->kode_booking}</> | Task {$taskId} | Waktu: {$readableTime} ({$waktuMs}ms)");
                    $totalTasksUpdated++;

                    continue;
                }

                $existingFailed = IntegrationSyncLog::query()
                    ->where('target', 'BPJS_ANTROL')
                    ->where('resource_type', "Task-{$taskId}")
                    ->where('local_reference_type', Antrean::class)
                    ->where('local_reference_id', (string) $antrean->id)
                    ->where('status', 'failed')
                    ->first();

                if ($existingFailed) {
                    if ($existingFailed->attempts >= 5) {
                        continue;
                    }
                    $backoffMinutes = min(60, 2 ** max(0, $existingFailed->attempts - 1));
                    if (! app()->runningUnitTests() && $existingFailed->last_attempted_at && $existingFailed->last_attempted_at->gt(now()->subMinutes($backoffMinutes))) {
                        continue;
                    }
                }

                try {
                    $success = $antrianService->updateWaktuAntrean(
                        kodeBooking: $antrean->kode_booking,
                        taskId: $taskId,
                        waktuMs: (int) $waktuMs,
                        keterangan: "Sync Task {$taskId} SIMRS"
                    )->exec();

                    $meta = $antrianService->getMetaData();
                    $code = (string) ($meta->code ?? '500');
                    $message = (string) ($meta->message ?? 'Unknown');

                    if ($success || in_array((int) $code, [200, 201], true)) {
                        $syncedTasks[] = $taskId;
                        $antrean->update(['synced_tasks' => array_values(array_unique($syncedTasks))]);
                        if ($existingFailed) {
                            $existingFailed->update([
                                'status' => 'reconciled',
                                'attempts' => $existingFailed->attempts + 1,
                                'http_status' => 200,
                                'error_message' => null,
                                'payload_summary' => ['taskid' => $taskId, 'waktu' => (int) $waktuMs],
                                'last_attempted_at' => now(),
                                'synced_at' => now(),
                            ]);
                        } else {
                            IntegrationSyncLog::create([
                                'target' => 'BPJS_ANTROL',
                                'resource_type' => "Task-{$taskId}",
                                'local_reference_type' => Antrean::class,
                                'local_reference_id' => (string) $antrean->id,
                                'external_id' => $antrean->kode_booking,
                                'status' => 'success',
                                'attempts' => 1,
                                'http_status' => 200,
                                'payload_summary' => ['taskid' => $taskId, 'waktu' => (int) $waktuMs],
                                'last_attempted_at' => now(),
                                'synced_at' => now(),
                            ]);
                        }
                        $this->line(" <fg=green>✓</> Booking: <fg=cyan>{$antrean->kode_booking}</> | Task {$taskId} terkirim ke BPJS. [{$code} - {$message}]");
                        $totalTasksUpdated++;
                    } else {
                        if ($existingFailed) {
                            $existingFailed->update([
                                'attempts' => $existingFailed->attempts + 1,
                                'http_status' => 422,
                                'error_message' => "{$code} - {$message}",
                                'payload_summary' => ['taskid' => $taskId, 'waktu' => (int) $waktuMs],
                                'last_attempted_at' => now(),
                            ]);
                        } else {
                            IntegrationSyncLog::create([
                                'target' => 'BPJS_ANTROL',
                                'resource_type' => "Task-{$taskId}",
                                'local_reference_type' => Antrean::class,
                                'local_reference_id' => (string) $antrean->id,
                                'external_id' => $antrean->kode_booking,
                                'status' => 'failed',
                                'attempts' => 1,
                                'http_status' => 422,
                                'error_message' => "{$code} - {$message}",
                                'payload_summary' => ['taskid' => $taskId, 'waktu' => (int) $waktuMs],
                                'last_attempted_at' => now(),
                            ]);
                        }
                        $this->line(" <fg=yellow>!</> Booking: <fg=cyan>{$antrean->kode_booking}</> | Task {$taskId}: [{$code} - {$message}]");
                    }
                } catch (Throwable $e) {
                    if ($existingFailed) {
                        $existingFailed->update([
                            'attempts' => $existingFailed->attempts + 1,
                            'http_status' => 500,
                            'error_message' => $e->getMessage(),
                            'payload_summary' => ['taskid' => $taskId, 'waktu' => (int) $waktuMs],
                            'last_attempted_at' => now(),
                        ]);
                    } else {
                        IntegrationSyncLog::create([
                            'target' => 'BPJS_ANTROL',
                            'resource_type' => "Task-{$taskId}",
                            'local_reference_type' => Antrean::class,
                            'local_reference_id' => (string) $antrean->id,
                            'external_id' => $antrean->kode_booking,
                            'status' => 'failed',
                            'attempts' => 1,
                            'http_status' => 500,
                            'error_message' => $e->getMessage(),
                            'payload_summary' => ['taskid' => $taskId, 'waktu' => (int) $waktuMs],
                            'last_attempted_at' => now(),
                        ]);
                    }
                    $this->error(" ✗ Gagal kirim Task {$taskId} untuk {$antrean->kode_booking}: ".$e->getMessage());
                }
            }
        }

        $this->info('['.now()->toTimeString()."] Diproses: {$antreans->count()} antrean, {$totalTasksUpdated} task diperbarui.");
    }
}
