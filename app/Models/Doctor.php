<?php

namespace App\Models;

use App\Models\Simrs\Visit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Doctor extends Model
{
    protected $fillable = [
        'poliklinik_id',
        'user_id',
        'code',
        'bpjs_dpjp_code',
        'name',
        'specialization',
        'sip_number',
        'str_number',
        'str_expires_at',
        'sip_expires_at',
        'service_fee_pct',
        'satusehat_practitioner_id',
        'practice_schedule',
        'daily_quota',
        'consultation_fee',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'daily_quota' => 'integer',
            'consultation_fee' => 'decimal:2',
            'service_fee_pct' => 'decimal:2',
            'str_expires_at' => 'date',
            'sip_expires_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function poliklinik(): BelongsTo
    {
        return $this->belongsTo(Poliklinik::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }
}
