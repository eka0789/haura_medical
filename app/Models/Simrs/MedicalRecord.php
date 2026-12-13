<?php

namespace App\Models\Simrs;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalRecord extends Model
{
    protected $fillable = [
        'visit_id',
        'patient_id',
        'doctor_id',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'vital_signs',
        'primary_icd10',
        'primary_icd10_display',
        'secondary_icd10',
        'procedures_icd9',
        'nursing_notes',
        'allergy_notes',
        'referral_note',
        'informed_consent_signed',
        'is_locked',
        'signed_by',
        'signed_at',
        'electronic_signature_hash',
        'tte_provider',
        'tte_certificate_id',
        'satusehat_condition_id',
        'satusehat_observation_ids',
        'satusehat_procedure_ids',
        'satusehat_composition_id',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'subjective' => 'encrypted',
            'objective' => 'encrypted',
            'assessment' => 'encrypted',
            'plan' => 'encrypted',
            'nursing_notes' => 'encrypted',
            'allergy_notes' => 'encrypted',
            'referral_note' => 'encrypted',
            'vital_signs' => 'array',
            'secondary_icd10' => 'array',
            'procedures_icd9' => 'array',
            'satusehat_observation_ids' => 'array',
            'satusehat_procedure_ids' => 'array',
            'informed_consent_signed' => 'boolean',
            'is_locked' => 'boolean',
            'signed_at' => 'datetime',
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

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function addendums(): HasMany
    {
        return $this->hasMany(MedicalRecordAddendum::class);
    }
}
