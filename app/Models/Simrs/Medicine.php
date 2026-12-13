<?php

namespace App\Models\Simrs;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Medicine extends Model
{
    protected $fillable = [
        'code',
        'kfa_code',
        'name',
        'category',
        'unit',
        'is_formularium',
        'is_high_alert',
        'is_lasa',
        'is_narcotic',
        'therapeutic_class',
        'max_daily_dose',
        'allergen_tags',
        'min_stock',
        'cost_price',
        'sell_price',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_formularium' => 'boolean',
            'is_high_alert' => 'boolean',
            'is_lasa' => 'boolean',
            'is_narcotic' => 'boolean',
            'allergen_tags' => 'array',
            'min_stock' => 'integer',
            'cost_price' => 'decimal:2',
            'sell_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(MedicineBatch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
