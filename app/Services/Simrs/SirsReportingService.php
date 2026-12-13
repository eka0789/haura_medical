<?php

namespace App\Services\Simrs;

use App\Models\Doctor;
use App\Models\Simrs\Bed;
use App\Models\Simrs\InpatientAdmission;
use App\Models\Simrs\MedicalRecord;
use App\Models\Simrs\Patient;
use App\Models\Simrs\SpecialtyUnitRecord;
use App\Models\Simrs\Surgery;
use App\Models\Simrs\Visit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SirsReportingService
{
    /**
     * Generate Kemenkes SIRS Online RL 1 - RL 5 hospital indicators & Aplicares capacity snapshot.
     *
     * @return array<string, mixed>
     */
    public function generateReport(?string $from = null, ?string $to = null): array
    {
        $start = $from ? Carbon::parse($from)->startOfDay() : now()->startOfMonth()->startOfDay();
        $end = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $periodDays = max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);

        $totalBeds = max(1, Bed::query()->where('is_active', true)->count());
        $admissions = InpatientAdmission::query()
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('admitted_at', [$start, $end])
                    ->orWhereBetween('discharged_at', [$start, $end])
                    ->orWhere('status', 'ADMITTED');
            })
            ->get();

        $totalCareDays = 0;
        $dischargedCount = 0;
        $totalDeaths = 0;
        $deathsGe48h = 0;

        foreach ($admissions as $adm) {
            $admStart = $adm->admitted_at && $adm->admitted_at->greaterThan($start) ? $adm->admitted_at : $start;
            $admEnd = $adm->discharged_at && $adm->discharged_at->lessThan($end) ? $adm->discharged_at : $end;
            if ($admEnd->greaterThanOrEqualTo($admStart)) {
                $days = max(1, (int) $admStart->copy()->startOfDay()->diffInDays($admEnd->copy()->startOfDay()) + 1);
                $totalCareDays += $days;
            }

            if (in_array($adm->status, ['DISCHARGED', 'DECEASED'], true)) {
                $dischargedCount++;
            }
            if ($adm->status === 'DECEASED') {
                $totalDeaths++;
                if ($adm->admitted_at && $adm->discharged_at && $adm->admitted_at->diffInHours($adm->discharged_at) >= 48) {
                    $deathsGe48h++;
                }
            }
        }

        $bor = round(($totalCareDays / ($totalBeds * $periodDays)) * 100, 2);
        $alos = $dischargedCount > 0 ? round($totalCareDays / $dischargedCount, 2) : 0.0;
        $toi = $dischargedCount > 0 ? round((($totalBeds * $periodDays) - $totalCareDays) / $dischargedCount, 2) : 0.0;
        $bto = round($dischargedCount / $totalBeds, 2);
        $ndr = $dischargedCount > 0 ? round(($deathsGe48h / $dischargedCount) * 1000, 2) : 0.0;
        $gdr = $dischargedCount > 0 ? round(($totalDeaths / $dischargedCount) * 1000, 2) : 0.0;

        // RL 2: Staff by role
        $staffByRole = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->selectRaw('roles.name as role, COUNT(*) as total')
            ->groupBy('roles.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => ['role' => $r->role, 'total' => (int) $r->total])
            ->all();

        // RL 3: Service counts
        $visitsQuery = Visit::query()->whereBetween('registered_at', [$start, $end])->where('status', '!=', 'CANCELLED');
        $rl3 = [
            'rajal' => (clone $visitsQuery)->where('visit_type', 'RAJAL')->count(),
            'igd' => (clone $visitsQuery)->where('visit_type', 'IGD')->count(),
            'ranap' => (clone $visitsQuery)->where('visit_type', 'RANAP')->count(),
            'operasi_ibs' => Surgery::query()->whereBetween('scheduled_at', [$start, $end])->where('status', '!=', 'CANCELLED')->count(),
            'unit_khusus' => SpecialtyUnitRecord::query()->whereBetween('created_at', [$start, $end])->count(),
        ];

        // RL 4: Top 10 ICD-10
        $topIcd10 = MedicalRecord::query()
            ->selectRaw('primary_icd10 as code, MAX(primary_icd10_display) as display, COUNT(*) as total')
            ->whereNotNull('primary_icd10')
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('primary_icd10')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($r) => ['code' => $r->code, 'display' => $r->display ?: $r->code, 'total' => (int) $r->total])
            ->all();

        // RL 5: Payer & Gender breakdown
        $byPayer = Visit::query()
            ->leftJoin('insurers', 'insurers.id', '=', 'visits.insurer_id')
            ->whereBetween('visits.registered_at', [$start, $end])
            ->where('visits.status', '!=', 'CANCELLED')
            ->selectRaw("COALESCE(insurers.name, 'Umum') as payer, COUNT(*) as total")
            ->groupBy('payer')
            ->get()
            ->map(fn ($r) => ['payer' => $r->payer, 'total' => (int) $r->total])
            ->all();

        $byGender = Patient::query()
            ->selectRaw('gender, COUNT(*) as total')
            ->groupBy('gender')
            ->get()
            ->map(fn ($r) => ['gender' => $r->gender, 'total' => (int) $r->total])
            ->all();

        return [
            'period' => [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                'days' => $periodDays,
            ],
            'rl1_indicators' => [
                'total_beds' => $totalBeds,
                'care_days' => $totalCareDays,
                'discharges' => $dischargedCount,
                'bor_pct' => $bor,
                'alos_days' => $alos,
                'toi_days' => $toi,
                'bto_times' => $bto,
                'ndr_permil' => $ndr,
                'gdr_permil' => $gdr,
            ],
            'rl2_workforce' => [
                'active_users' => User::query()->where('is_active', true)->count(),
                'active_doctors' => Doctor::query()->where('is_active', true)->count(),
                'by_role' => $staffByRole,
            ],
            'rl3_services' => $rl3,
            'rl4_top_diseases' => $topIcd10,
            'rl5_demographics' => [
                'by_payer' => $byPayer,
                'by_gender' => $byGender,
            ],
        ];
    }
}
