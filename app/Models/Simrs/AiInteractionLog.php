<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiInteractionLog extends Model
{
    protected $fillable = [
        'user_id',
        'module',
        'provider',
        'model_name',
        'visit_id',
        'phi_deidentified',
        'prompt_hash',
        'input_summary',
        'output_json',
        'confidence_score',
        'clinician_decision',
        'latency_ms',
        'status',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'phi_deidentified' => 'boolean',
            'input_summary' => 'array',
            'output_json' => 'array',
            'confidence_score' => 'decimal:2',
            'latency_ms' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
