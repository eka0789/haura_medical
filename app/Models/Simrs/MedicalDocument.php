<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalDocument extends Model
{
    protected $fillable = [
        'doc_no',
        'visit_id',
        'patient_id',
        'doc_type',
        'title',
        'content_json',
        'signer_name',
        'witness_name',
        'signed_at',
        'signature_hash',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'content_json' => 'encrypted:array',
            'signed_at' => 'datetime',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
