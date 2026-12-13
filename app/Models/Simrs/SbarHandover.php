<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SbarHandover extends Model
{
    protected $fillable = [
        'visit_id',
        'patient_id',
        'sender_id',
        'receiver_id',
        'handover_type',
        'situation',
        'background',
        'assessment',
        'recommendation',
        'tbak_required',
        'tbak_readback_notes',
        'tbak_confirmed_by',
        'tbak_confirmed_at',
        'tbak_due_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'situation' => 'encrypted',
            'background' => 'encrypted',
            'assessment' => 'encrypted',
            'recommendation' => 'encrypted',
            'tbak_required' => 'boolean',
            'tbak_confirmed_at' => 'datetime',
            'tbak_due_at' => 'datetime',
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

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    public function tbakConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tbak_confirmed_by');
    }
}
