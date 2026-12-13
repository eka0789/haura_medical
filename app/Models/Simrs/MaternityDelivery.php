<?php

namespace App\Models\Simrs;

use App\Models\Doctor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaternityDelivery extends Model
{
    protected $fillable = [
        'delivery_no',
        'visit_id',
        'patient_id',
        'obstetrician_id',
        'gravida_para_abortus',
        'gestational_weeks',
        'delivery_method',
        'partograph_notes',
        'delivery_at',
        'baby_gender',
        'baby_weight_grams',
        'baby_length_cm',
        'apgar_1m',
        'apgar_5m',
        'baby_patient_id',
        'status',
        'complications',
    ];

    protected function casts(): array
    {
        return [
            'partograph_notes' => 'encrypted',
            'delivery_at' => 'datetime',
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

    public function obstetrician(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'obstetrician_id');
    }

    public function babyPatient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'baby_patient_id');
    }
}
