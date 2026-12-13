<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpecialtyUnitRecord extends Model
{
    protected $fillable = [
        'record_no',
        'visit_id',
        'patient_id',
        'unit_type',
        'service_name',
        'parameters_json',
        'status',
        'clinical_notes',
        'tariff_id',
        'performed_by',
        'performed_at',
    ];

    protected function casts(): array
    {
        return [
            'parameters_json' => 'array',
            'clinical_notes' => 'encrypted',
            'performed_at' => 'datetime',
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

    public function tariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
