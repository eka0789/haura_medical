<?php

namespace App\Models\Simrs;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalEquipment extends Model
{
    protected $table = 'medical_equipments';

    protected $fillable = [
        'asset_code',
        'name',
        'category',
        'brand_model',
        'serial_number',
        'location_unit',
        'risk_level',
        'status',
        'last_calibrated_at',
        'next_calibration_due',
        'calibration_certificate_no',
        'vendor_name',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'last_calibrated_at' => 'date',
            'next_calibration_due' => 'date',
        ];
    }

    public function maintenanceLogs(): HasMany
    {
        return $this->hasMany(EquipmentMaintenanceLog::class);
    }
}
