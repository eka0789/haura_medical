<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicalAssessment extends Model
{
    protected $fillable = [
        'visit_id',
        'patient_id',
        'inpatient_admission_id',
        'author_id',
        'assessment_type',
        'pain_score',
        'fall_risk_score',
        'nutrition_score',
        'ews_score',
        'ews_level',
        'gcs_score',
        'fluid_intake_ml',
        'fluid_output_ml',
        'ventilator_mode',
        'diet_order',
        'vitals_json',
        'findings',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'vitals_json' => 'array',
            'findings' => 'encrypted',
            'recorded_at' => 'datetime',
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

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
