<?php

namespace App\Models\Simrs;

use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Visit extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'visit_no',
        'patient_id',
        'visit_type',
        'poliklinik_id',
        'doctor_id',
        'insurer_id',
        'status',
        'triage_level',
        'queue_no',
        'no_sep',
        'chief_complaint',
        'satusehat_encounter_id',
        'disposition',
        'registered_at',
        'completed_at',
        'cancelled_reason',
        'registered_by',
    ];

    protected function casts(): array
    {
        return [
            'registered_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function poliklinik(): BelongsTo
    {
        return $this->belongsTo(Poliklinik::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function medicalRecord(): HasOne
    {
        return $this->hasOne(MedicalRecord::class);
    }

    public function inpatientAdmission(): HasOne
    {
        return $this->hasOne(InpatientAdmission::class);
    }

    public function diagnosticOrders(): HasMany
    {
        return $this->hasMany(DiagnosticOrder::class);
    }

    public function cpptNotes(): HasMany
    {
        return $this->hasMany(CpptNote::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function clinicalAssessments(): HasMany
    {
        return $this->hasMany(ClinicalAssessment::class);
    }

    public function medicalDocuments(): HasMany
    {
        return $this->hasMany(MedicalDocument::class);
    }

    public function surgeries(): HasMany
    {
        return $this->hasMany(Surgery::class);
    }

    public function maternityDeliveries(): HasMany
    {
        return $this->hasMany(MaternityDelivery::class);
    }

    public function casemixClaim(): HasOne
    {
        return $this->hasOne(CasemixClaim::class);
    }

    public function specialtyUnitRecords(): HasMany
    {
        return $this->hasMany(SpecialtyUnitRecord::class);
    }
}
