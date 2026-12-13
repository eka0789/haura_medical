<?php

namespace App\Services\Simrs;

use App\Models\Simrs\EquipmentMaintenanceLog;
use App\Models\Simrs\MedicalEquipment;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use Illuminate\Support\Facades\DB;

class EquipmentCalibrationService
{
    public function registerEquipment(array $data, User $actor): MedicalEquipment
    {
        $equipment = MedicalEquipment::create([
            'asset_code' => strtoupper(trim((string) $data['asset_code'])),
            'name' => trim((string) $data['name']),
            'category' => strtoupper((string) $data['category']),
            'brand_model' => $data['brand_model'] ?? null,
            'serial_number' => $data['serial_number'] ?? null,
            'location_unit' => trim((string) $data['location_unit']),
            'risk_level' => strtoupper((string) ($data['risk_level'] ?? 'MEDIUM')),
            'status' => strtoupper((string) ($data['status'] ?? 'OPERATIONAL')),
            'last_calibrated_at' => $data['last_calibrated_at'] ?? null,
            'next_calibration_due' => $data['next_calibration_due'] ?? null,
            'calibration_certificate_no' => $data['calibration_certificate_no'] ?? null,
            'vendor_name' => $data['vendor_name'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        AuditTrailService::record(
            action: 'simrs.equipment.registered',
            module: 'ipsrs',
            auditableType: MedicalEquipment::class,
            auditableId: $equipment->id,
            newValues: ['asset_code' => $equipment->asset_code, 'name' => $equipment->name],
            actor: $actor
        );

        return $equipment;
    }

    public function logMaintenance(MedicalEquipment $equipment, array $data, User $actor): EquipmentMaintenanceLog
    {
        return DB::transaction(function () use ($equipment, $data, $actor) {
            $locked = MedicalEquipment::query()->whereKey($equipment->id)->lockForUpdate()->firstOrFail();

            $type = strtoupper((string) $data['maintenance_type']);
            $result = strtoupper((string) $data['result']);

            $log = EquipmentMaintenanceLog::create([
                'medical_equipment_id' => $locked->id,
                'maintenance_type' => $type,
                'performed_at' => $data['performed_at'],
                'performed_by' => trim((string) $data['performed_by']),
                'result' => $result,
                'next_due_date' => $data['next_due_date'] ?? null,
                'certificate_no' => $data['certificate_no'] ?? null,
                'cost' => (float) ($data['cost'] ?? 0),
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            $newStatus = $result === 'FAIL' ? 'OUT_OF_SERVICE' : 'OPERATIONAL';
            $update = ['status' => $newStatus];

            if ($type === 'CALIBRATION' && $result !== 'FAIL') {
                $update['last_calibrated_at'] = $data['performed_at'];
                $update['calibration_certificate_no'] = $data['certificate_no'] ?? $locked->calibration_certificate_no;
            }
            if (! empty($data['next_due_date'])) {
                $update['next_calibration_due'] = $data['next_due_date'];
            }

            $locked->update($update);

            AuditTrailService::record(
                action: 'simrs.equipment.maintenance_logged',
                module: 'ipsrs',
                auditableType: MedicalEquipment::class,
                auditableId: $locked->id,
                newValues: ['type' => $type, 'result' => $result, 'status' => $newStatus],
                actor: $actor
            );

            return $log->fresh(['equipment', 'recorder']);
        });
    }
}
