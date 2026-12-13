<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EquipmentMaintenanceLog extends Model
{
    protected $fillable = [
        'medical_equipment_id',
        'maintenance_type',
        'performed_at',
        'performed_by',
        'result',
        'next_due_date',
        'certificate_no',
        'cost',
        'notes',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'performed_at' => 'date',
            'next_due_date' => 'date',
            'cost' => 'decimal:2',
        ];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(MedicalEquipment::class, 'medical_equipment_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
