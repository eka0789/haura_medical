<?php

namespace App\Models\Simrs;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicineBatch extends Model
{
    protected $fillable = [
        'medicine_id',
        'supplier_id',
        'batch_no',
        'expired_date',
        'stock_qty',
        'cost_price',
        'warehouse',
    ];

    protected function casts(): array
    {
        return [
            'expired_date' => 'date',
            'stock_qty' => 'integer',
            'cost_price' => 'decimal:2',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
