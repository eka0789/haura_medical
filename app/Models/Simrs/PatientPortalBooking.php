<?php

namespace App\Models\Simrs;

use App\Models\Antrean;
use App\Models\Doctor;
use App\Models\Poliklinik;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientPortalBooking extends Model
{
    protected $fillable = [
        'booking_code',
        'patient_name',
        'nik_hash',
        'phone',
        'birth_date',
        'poliklinik_id',
        'doctor_id',
        'insurer_type',
        'bpjs_no',
        'booking_date',
        'queue_estimate',
        'status',
        'antrean_id',
        'notes',
    ];

    protected $hidden = [
        'nik_hash',
        'bpjs_no',
    ];

    protected function casts(): array
    {
        return [
            'patient_name' => 'encrypted',
            'phone' => 'encrypted',
            'bpjs_no' => 'encrypted',
            'birth_date' => 'date',
            'booking_date' => 'date',
        ];
    }

    public function poliklinik(): BelongsTo
    {
        return $this->belongsTo(Poliklinik::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function antrean(): BelongsTo
    {
        return $this->belongsTo(Antrean::class);
    }
}
