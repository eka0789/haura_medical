<?php

namespace App\Models\Simrs;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'medical_record_no',
        'nik',
        'nik_hash',
        'bpjs_no',
        'bpjs_hash',
        'name',
        'birth_date',
        'gender',
        'phone',
        'address',
        'blood_type',
        'allergies',
        'emergency_contact_name',
        'emergency_contact_phone',
        'satusehat_patient_id',
        'is_unidentified',
    ];

    protected $hidden = [
        'nik_hash',
        'bpjs_hash',
    ];

    protected function casts(): array
    {
        return [
            'nik' => 'encrypted',
            'bpjs_no' => 'encrypted',
            'phone' => 'encrypted',
            'address' => 'encrypted',
            'emergency_contact_phone' => 'encrypted',
            'birth_date' => 'date',
            'allergies' => 'array',
            'is_unidentified' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $patient) {
            if ($patient->isDirty('nik') || (! empty($patient->nik) && empty($patient->nik_hash))) {
                $patient->nik_hash = self::hashIdentifier($patient->nik);
            }
            if ($patient->isDirty('bpjs_no') || (! empty($patient->bpjs_no) && empty($patient->bpjs_hash))) {
                $patient->bpjs_hash = self::hashIdentifier($patient->bpjs_no);
            }
        });
    }

    /**
     * Compute a deterministic HMAC-SHA256 blind index for exact lookup of encrypted NIK/BPJS numbers.
     */
    public static function hashIdentifier(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $normalized = strtolower(trim($value));
        if ($normalized === '') {
            return null;
        }

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function medicalRecords(): HasMany
    {
        return $this->hasMany(MedicalRecord::class);
    }

    public function diagnosticOrders(): HasMany
    {
        return $this->hasMany(DiagnosticOrder::class);
    }

    public function cpptNotes(): HasMany
    {
        return $this->hasMany(CpptNote::class);
    }

    public function medicationAdministrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
