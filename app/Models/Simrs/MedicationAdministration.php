<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicationAdministration extends Model
{
    protected $fillable = [
        'inpatient_admission_id',
        'visit_id',
        'patient_id',
        'prescription_id',
        'medicine_name',
        'dose',
        'route',
        'scheduled_at',
        'administered_at',
        'status',
        'administered_by',
        'notes',
        'patient_barcode_scanned',
        'medicine_barcode_scanned',
        'verified_five_rights',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'administered_at' => 'datetime',
            'patient_barcode_scanned' => 'boolean',
            'medicine_barcode_scanned' => 'boolean',
            'verified_five_rights' => 'boolean',
        ];
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(InpatientAdmission::class, 'inpatient_admission_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function administeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administered_by');
    }
}
