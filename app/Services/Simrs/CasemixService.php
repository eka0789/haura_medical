<?php

namespace App\Services\Simrs;

use App\Models\Simrs\CasemixClaim;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class CasemixService
{
    public function __construct(
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function groupVisit(Visit $visit, array $data, User $actor): CasemixClaim
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $lockedVisit = Visit::query()
                ->with(['medicalRecord', 'invoice', 'inpatientAdmission', 'surgeries'])
                ->whereKey($visit->id)
                ->lockForUpdate()
                ->firstOrFail();

            $careType = strtoupper((string) ($data['care_type'] ?? $lockedVisit->visit_type ?? 'RAJAL'));
            $careClass = strtoupper((string) ($data['care_class'] ?? $lockedVisit->inpatientAdmission?->care_class ?? 'KELAS_3'));
            $primaryIcd10 = strtoupper(trim((string) ($data['primary_icd10'] ?? $lockedVisit->medicalRecord?->primary_icd10 ?? 'Z00.0')));
            $secondaryIcd10 = array_values(array_filter(array_map('strval', $data['secondary_icd10'] ?? $lockedVisit->medicalRecord?->secondary_icd10 ?? [])));
            $proceduresIcd9 = array_values(array_filter(array_map('strval', $data['procedures_icd9'] ?? $lockedVisit->medicalRecord?->procedures_icd9 ?? [])));

            [$inacbgCode, $inacbgDesc, $idrgCode, $baseTariff] = $this->resolveInaCbgTariff(
                $careType,
                $careClass,
                $primaryIcd10,
                $secondaryIcd10,
                $proceduresIcd9
            );

            $hospitalTariff = round((float) ($lockedVisit->invoice?->total_amount ?? 0), 2);
            $variance = round($baseTariff - $hospitalTariff, 2);

            $claim = CasemixClaim::query()->where('visit_id', $lockedVisit->id)->lockForUpdate()->first();
            if (! $claim) {
                $prefix = 'CMX-'.now()->format('Ym').'-';
                $claimNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                    $last = CasemixClaim::query()->where('claim_no', 'like', $prefix.'%')->orderByDesc('id')->value('claim_no');

                    return DocumentNumberService::extractTrailingNumber($last, $prefix);
                });

                $claim = CasemixClaim::create([
                    'claim_no' => $claimNo,
                    'visit_id' => $lockedVisit->id,
                    'patient_id' => $lockedVisit->patient_id,
                    'no_sep' => $lockedVisit->no_sep,
                    'care_type' => $careType,
                    'care_class' => $careClass,
                    'primary_icd10' => $primaryIcd10,
                    'secondary_icd10' => $secondaryIcd10,
                    'procedures_icd9' => $proceduresIcd9,
                    'inacbg_code' => $inacbgCode,
                    'inacbg_description' => $inacbgDesc,
                    'idrg_code' => $idrgCode,
                    'grouper_tariff' => $baseTariff,
                    'hospital_tariff' => $hospitalTariff,
                    'variance_amount' => $variance,
                    'status' => 'GROUPED',
                    'coded_by' => $actor->id,
                ]);
            } else {
                if (in_array($claim->status, ['SUBMITTED', 'PAID'], true)) {
                    throw new DomainException("Klaim {$claim->claim_no} sudah berstatus {$claim->status} dan tidak dapat digrouper ulang.", 422);
                }

                $claim->update([
                    'no_sep' => $lockedVisit->no_sep,
                    'care_type' => $careType,
                    'care_class' => $careClass,
                    'primary_icd10' => $primaryIcd10,
                    'secondary_icd10' => $secondaryIcd10,
                    'procedures_icd9' => $proceduresIcd9,
                    'inacbg_code' => $inacbgCode,
                    'inacbg_description' => $inacbgDesc,
                    'idrg_code' => $idrgCode,
                    'grouper_tariff' => $baseTariff,
                    'hospital_tariff' => $hospitalTariff,
                    'variance_amount' => $variance,
                    'status' => 'GROUPED',
                    'coded_by' => $actor->id,
                ]);
            }

            $this->audit->record(
                action: 'simrs.casemix.grouped',
                module: 'casemix',
                auditableType: CasemixClaim::class,
                auditableId: $claim->id,
                newValues: [
                    'claim_no' => $claim->claim_no,
                    'inacbg_code' => $inacbgCode,
                    'grouper_tariff' => $baseTariff,
                    'variance_amount' => $variance,
                ],
                actor: $actor
            );

            return $claim->fresh(['visit', 'patient', 'coder', 'verifier']);
        });
    }

    public function verifyAndSubmit(CasemixClaim $claim, string $action, ?string $reason, User $actor): CasemixClaim
    {
        return DB::transaction(function () use ($claim, $action, $reason, $actor) {
            $locked = CasemixClaim::query()->with(['visit.medicalRecord', 'visit.insurer'])->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $normalized = strtolower(trim($action));

            if ($normalized === 'verify') {
                if (empty($locked->primary_icd10) || empty($locked->inacbg_code)) {
                    throw new DomainException('Kode ICD-10 utama dan hasil grouper INA-CBGs wajib terisi sebelum verifikasi.', 422);
                }
                if ($locked->visit?->medicalRecord && ! $locked->visit->medicalRecord->is_locked) {
                    throw new DomainException('RME dokter belum disahkan (TTE Lock). Selesaikan pengesahan RME sebelum finalisasi Casemix.', 422);
                }

                $locked->update([
                    'status' => 'VERIFIED',
                    'verified_by' => $actor->id,
                ]);
            } elseif ($normalized === 'submit') {
                if (! in_array($locked->status, ['VERIFIED', 'GROUPED'], true)) {
                    throw new DomainException('Klaim harus diverifikasi sebelum dikirim ke E-Klaim.', 422);
                }
                $isBpjs = strtoupper((string) $locked->visit?->insurer?->code) === 'BPJS';
                if ($isBpjs && empty($locked->no_sep) && empty($locked->visit?->no_sep)) {
                    throw new DomainException('Klaim BPJS JKN wajib memiliki Nomor SEP sebelum dikirim ke E-Klaim.', 422);
                }

                $locked->update([
                    'status' => 'SUBMITTED',
                    'verified_by' => $locked->verified_by ?? $actor->id,
                    'submitted_at' => now(),
                ]);
            } elseif ($normalized === 'pending') {
                $locked->update([
                    'status' => 'PENDING',
                    'pending_reason' => $reason ?: 'Menunggu kelengkapan berkas klinis / penunjang',
                ]);
            } else {
                throw new DomainException("Aksi Casemix '{$action}' tidak dikenali.", 422);
            }

            $this->audit->record(
                action: 'simrs.casemix.'.$normalized,
                module: 'casemix',
                auditableType: CasemixClaim::class,
                auditableId: $locked->id,
                newValues: ['status' => $locked->status],
                reason: $reason,
                actor: $actor
            );

            return $locked->fresh(['visit', 'patient', 'coder', 'verifier']);
        });
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: float}
     */
    private function resolveInaCbgTariff(
        string $careType,
        string $careClass,
        string $primaryIcd10,
        array $secondaryIcd10,
        array $proceduresIcd9
    ): array {
        $severity = count($secondaryIcd10) >= 2 ? 3 : (count($secondaryIcd10) === 1 ? 2 : 1);
        $hasSurgery = array_intersect($proceduresIcd9, ['47.09', '74.1']) !== [];
        $classMultiplier = match ($careClass) {
            'VIP', 'VVIP', 'KELAS_1' => 1.35,
            'KELAS_2' => 1.15,
            'ICU', 'HCU' => 1.85,
            default => 1.0,
        };

        if ($careType === 'RAJAL' || $careType === 'IGD') {
            $base = $hasSurgery || $proceduresIcd9 !== [] ? 385000.0 : 195000.0;
            $code = 'Q-5-44-0';
            $desc = 'Pelayanan Rawat Jalan / Gawat Darurat Reguler';
            $idrg = 'IDRG-OP-'.substr($primaryIcd10, 0, 1).'01';

            if (str_starts_with($primaryIcd10, 'I21') || str_starts_with($primaryIcd10, 'I63')) {
                $base = 650000.0;
                $code = 'I-5-10-0';
                $desc = 'Pelayanan Kardiovaskular/Serebrovaskular Rawat Jalan';
            }

            return [$code, $desc, $idrg, round($base, 2)];
        }

        if ($hasSurgery || str_starts_with($primaryIcd10, 'O82')) {
            $code = "O-6-10-{$severity}";
            $desc = "Prosedur Pembedahan / Sectio Caesarea Tingkat {$severity}";
            $idrg = "IDRG-SURG-S{$severity}";
            $base = (6800000.0 + (($severity - 1) * 1950000.0)) * $classMultiplier;

            return [$code, $desc, $idrg, round($base, 2)];
        }

        if (str_starts_with($primaryIcd10, 'O80')) {
            $code = "O-6-13-{$severity}";
            $desc = "Persalinan Normal Tingkat {$severity}";
            $idrg = "IDRG-OBG-S{$severity}";
            $base = (2450000.0 + (($severity - 1) * 750000.0)) * $classMultiplier;

            return [$code, $desc, $idrg, round($base, 2)];
        }

        $chapter = substr($primaryIcd10, 0, 1);
        $base = match ($chapter) {
            'I' => 4800000.0,
            'J' => 3600000.0,
            'A', 'B' => 3100000.0,
            'N' => 4200000.0,
            default => 2950000.0,
        };

        $final = ($base + (($severity - 1) * 1250000.0)) * $classMultiplier;

        return [
            "{$chapter}-4-10-{$severity}",
            "Rawat Inap Non-Bedah Grup {$chapter} Severity {$severity}",
            "IDRG-IP-{$chapter}{$severity}",
            round($final, 2),
        ];
    }
}
