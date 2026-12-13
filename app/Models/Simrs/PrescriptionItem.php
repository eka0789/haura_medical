<?php

namespace App\Models\Simrs;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionItem extends Model
{
    protected $fillable = [
        'prescription_id',
        'medicine_id',
        'qty',
        'dispensed_qty',
        'dosage',
        'unit_price',
        'subtotal',
        'satusehat_medication_request_id',
        'satusehat_medication_dispense_id',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'dispensed_qty' => 'integer',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}
