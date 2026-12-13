<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationSyncLog extends Model
{
    protected $fillable = [
        'target',
        'resource_type',
        'local_reference_type',
        'local_reference_id',
        'external_id',
        'status',
        'attempts',
        'http_status',
        'error_message',
        'payload_summary',
        'retry_payload',
        'last_attempted_at',
        'synced_at',
    ];

    protected $hidden = [
        'retry_payload',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'http_status' => 'integer',
            'payload_summary' => 'array',
            'retry_payload' => 'encrypted:array',
            'last_attempted_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
