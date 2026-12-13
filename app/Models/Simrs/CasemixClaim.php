<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CasemixClaim extends Model
{
    protected $fillable = [
        'claim_no',
        'visit_id',
        'patient_id',
        'no_sep',
        'care_type',
        'care_class',
        'primary_icd10',
        'secondary_icd10',
        'procedures_icd9',
        'inacbg_code',
        'inacbg_description',
        'idrg_code',
        'grouper_tariff',
        'hospital_tariff',
        'variance_amount',
        'status',
        'pending_reason',
        'ai_audit_score',
        'ai_audit_findings',
        'coded_by',
        'verified_by',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'secondary_icd10' => 'array',
            'procedures_icd9' => 'array',
            'ai_audit_findings' => 'array',
            'grouper_tariff' => 'decimal:2',
            'hospital_tariff' => 'decimal:2',
            'variance_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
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

    public function coder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coded_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
