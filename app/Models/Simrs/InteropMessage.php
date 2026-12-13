<?php

namespace App\Models\Simrs;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InteropMessage extends Model
{
    protected $fillable = [
        'protocol',
        'direction',
        'message_type',
        'external_ref',
        'diagnostic_order_id',
        'status',
        'payload_redacted',
        'error_message',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }

    public function diagnosticOrder(): BelongsTo
    {
        return $this->belongsTo(DiagnosticOrder::class);
    }
}
