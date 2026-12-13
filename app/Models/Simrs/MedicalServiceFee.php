<?php

namespace App\Models\Simrs;

use App\Models\Doctor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalServiceFee extends Model
{
    protected $fillable = [
        'doctor_id',
        'visit_id',
        'source_type',
        'source_id',
        'description',
        'gross_amount',
        'share_pct',
        'fee_amount',
        'status',
        'earned_at',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'share_pct' => 'decimal:2',
            'fee_amount' => 'decimal:2',
            'earned_at' => 'datetime',
        ];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
