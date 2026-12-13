<?php

namespace App\Models\Simrs;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InpatientAdmission extends Model
{
    protected $fillable = [
        'admission_no',
        'visit_id',
        'patient_id',
        'room_id',
        'bed_id',
        'attending_doctor_id',
        'care_class',
        'status',
        'admitted_at',
        'last_room_billed_date',
        'discharged_at',
        'discharge_disposition',
        'discharge_summary',
        'admitted_by',
        'discharged_by',
    ];

    protected function casts(): array
    {
        return [
            'admitted_at' => 'datetime',
            'last_room_billed_date' => 'date',
            'discharged_at' => 'datetime',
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

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function bed(): BelongsTo
    {
        return $this->belongsTo(Bed::class);
    }

    public function attendingDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'attending_doctor_id');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(BedTransfer::class);
    }

    public function cpptNotes(): HasMany
    {
        return $this->hasMany(CpptNote::class);
    }

    public function medicationAdministrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class);
    }

    public function admittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admitted_by');
    }

    public function dischargedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discharged_by');
    }
}
