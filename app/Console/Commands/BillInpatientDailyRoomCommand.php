<?php

namespace App\Console\Commands;

use App\Services\Simrs\InpatientService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class BillInpatientDailyRoomCommand extends Command
{
    protected $signature = 'simrs:bill-inpatient-daily {--date= : Tanggal tagihan YYYY-MM-DD (default hari ini)}';

    protected $description = 'Terbitkan tagihan kamar harian otomatis (idempoten) untuk seluruh pasien rawat inap aktif.';

    public function handle(InpatientService $inpatient): int
    {
        $dateOption = $this->option('date');
        $targetDate = $dateOption ? Carbon::parse((string) $dateOption) : now();

        $result = $inpatient->billDailyRoomCharges($targetDate);

        $this->info(sprintf(
            'Billing kamar harian (%s): %d admisi ditagihkan (Rp %s), %d dilewati.',
            $result['date'],
            $result['billed_count'],
            number_format($result['total_amount'], 0, ',', '.'),
            $result['skipped_count']
        ));

        return self::SUCCESS;
    }
}
