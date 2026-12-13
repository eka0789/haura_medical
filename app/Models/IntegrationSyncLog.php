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
        'last_attempted_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'http_status' => 'integer',
            'payload_summary' => 'array',
            'last_attempted_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
