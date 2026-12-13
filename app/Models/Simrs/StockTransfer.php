<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransfer extends Model
{
    protected $fillable = [
        'transfer_no',
        'medicine_id',
        'from_warehouse',
        'to_warehouse',
        'qty',
        'notes',
        'transferred_by',
        'transferred_at',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'transferred_at' => 'datetime',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }
}
