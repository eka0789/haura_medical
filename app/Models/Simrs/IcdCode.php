<?php

namespace App\Models\Simrs;

use Illuminate\Database\Eloquent\Model;

class IcdCode extends Model
{
    protected $fillable = [
        'system',
        'code',
        'description',
        'description_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
