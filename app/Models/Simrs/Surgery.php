<?php

namespace App\Models\Simrs;

use App\Models\Doctor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Surgery extends Model
{
    protected $fillable = [
        'surgery_no',
        'visit_id',
        'patient_id',
        'inpatient_admission_id',
        'operating_room',
        'schedule_type',
        'procedure_name',
        'icd9cm_code',
        'surgeon_id',
        'anesthesiologist_id',
        'anesthesia_type',
        'status',
        'who_checklist',
        'scheduled_at',
        'started_at',
        'completed_at',
        'aldrete_score',
        'operative_report',
        'anesthesia_notes',
        'tariff_id',
    ];

    protected function casts(): array
    {
        return [
            'who_checklist' => 'array',
            'operative_report' => 'encrypted',
            'anesthesia_notes' => 'encrypted',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function surgeon(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'surgeon_id');
    }

    public function anesthesiologist(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'anesthesiologist_id');
    }

    public function tariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class);
    }
}
