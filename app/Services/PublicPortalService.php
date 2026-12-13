<?php

namespace App\Services;

use App\Models\Antrean;
use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Room;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class PublicPortalService
{
    /**
     * Aggregate public-safe hospital data for the landing portal.
     * Never exposes patient PII, doctor SIP/STR credentials, or internal billing metrics.
     *
     * @return array<string, mixed>
     */
    public function getPortalData(): array
    {
        $polikliniks = $this->fetchPolikliniks();
        $doctors = $this->fetchDoctors();
        [$bedClasses, $bedSummary] = $this->fetchBeds();
        $insurers = $this->fetchInsurers();
        $queueSummary = $this->fetchQueueSummary();

        return [
            'polikliniks' => $polikliniks,
            'doctors' => $doctors,
            'bed_classes' => $bedClasses,
            'bed_summary' => $bedSummary,
            'insurers' => $insurers,
            'queue_summary' => $queueSummary,
            'stats' => [
                'polikliniks_count' => count($polikliniks),
                'doctors_count' => count($doctors),
                'beds_available' => $bedSummary['available'],
                'beds_total' => $bedSummary['total'],
                'insurers_count' => count($insurers),
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchPolikliniks(): array
    {
        if (! Schema::hasTable('polikliniks')) {
            return [];
        }

        return Poliklinik::query()
            ->where('is_active', true)
            ->select(['id', 'code', 'bpjs_code', 'name', 'floor', 'room_label'])
            ->withCount(['doctors' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('id')
            ->get()
            ->map(fn (Poliklinik $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'bpjs_code' => $p->bpjs_code,
                'name' => $p->name,
                'floor' => $p->floor,
                'room_label' => $p->room_label,
                'doctors_count' => (int) ($p->doctors_count ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchDoctors(): array
    {
        if (! Schema::hasTable('doctors') || ! Schema::hasTable('polikliniks')) {
            return [];
        }

        return Doctor::query()
            ->where('is_active', true)
            ->select(['id', 'poliklinik_id', 'code', 'name', 'specialization', 'practice_schedule', 'daily_quota'])
            ->with(['poliklinik:id,code,name,floor,room_label'])
            ->orderBy('poliklinik_id')
            ->orderBy('name')
            ->get()
            ->map(fn (Doctor $d) => [
                'id' => $d->id,
                'poliklinik_id' => $d->poliklinik_id,
                'code' => $d->code,
                'name' => $d->name,
                'specialization' => $d->specialization,
                'practice_schedule' => $d->practice_schedule,
                'daily_quota' => (int) ($d->daily_quota ?? 0),
                'poliklinik' => $d->poliklinik ? [
                    'id' => $d->poliklinik->id,
                    'code' => $d->poliklinik->code,
                    'name' => $d->poliklinik->name,
                    'floor' => $d->poliklinik->floor,
                    'room_label' => $d->poliklinik->room_label,
                ] : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, int>}
     */
    private function fetchBeds(): array
    {
        $emptySummary = [
            'total' => 0,
            'available' => 0,
            'occupied' => 0,
            'occupancy_pct' => 0,
        ];

        if (! Schema::hasTable('rooms') || ! Schema::hasTable('beds')) {
            return [[], $emptySummary];
        }

        $rooms = Room::query()
            ->where('is_active', true)
            ->select(['id', 'code', 'name', 'ward', 'care_class', 'floor', 'daily_rate'])
            ->with(['beds' => fn ($q) => $q->where('is_active', true)->select(['id', 'room_id', 'status'])])
            ->orderBy('id')
            ->get();

        $totalBeds = 0;
        $availableBeds = 0;

        $classes = $rooms->map(function (Room $room) use (&$totalBeds, &$availableBeds) {
            $roomTotal = $room->beds->count();
            $roomAvail = $room->beds->where('status', 'AVAILABLE')->count();
            $roomOccupied = max(0, $roomTotal - $roomAvail);

            $totalBeds += $roomTotal;
            $availableBeds += $roomAvail;

            return [
                'code' => $room->code,
                'name' => $room->name,
                'ward' => $room->ward,
                'care_class' => $room->care_class,
                'floor' => $room->floor,
                'daily_rate' => (float) $room->daily_rate,
                'total_beds' => $roomTotal,
                'available_beds' => $roomAvail,
                'occupied_beds' => $roomOccupied,
            ];
        })->values()->all();

        $occupiedBeds = max(0, $totalBeds - $availableBeds);
        $occupancyPct = $totalBeds > 0 ? (int) round(($occupiedBeds / $totalBeds) * 100) : 0;

        return [
            $classes,
            [
                'total' => $totalBeds,
                'available' => $availableBeds,
                'occupied' => $occupiedBeds,
                'occupancy_pct' => $occupancyPct,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchInsurers(): array
    {
        if (! Schema::hasTable('insurers')) {
            return [];
        }

        return Insurer::query()
            ->where('is_active', true)
            ->select(['code', 'name', 'type'])
            ->orderBy('id')
            ->get()
            ->map(fn (Insurer $ins) => [
                'code' => $ins->code,
                'name' => $ins->name,
                'type' => $ins->type,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function fetchQueueSummary(): array
    {
        $summary = [
            'today_total' => 0,
            'today_waiting' => 0,
            'today_active' => 0,
            'today_done' => 0,
        ];

        if (! Schema::hasTable('antreans')) {
            return $summary;
        }

        $today = Carbon::today()->toDateString();
        $rows = Antrean::query()
            ->where('tanggalperiksa', $today)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $waiting = (int) ($rows['Menunggu'] ?? 0) + (int) ($rows['Check-In'] ?? 0);
        $active = (int) ($rows['Dipanggil Poli'] ?? 0);
        $done = (int) ($rows['Selesai Layanan Dokter'] ?? 0);
        $total = (int) $rows->sum();

        return [
            'today_total' => $total,
            'today_waiting' => $waiting,
            'today_active' => $active,
            'today_done' => $done,
        ];
    }
}
