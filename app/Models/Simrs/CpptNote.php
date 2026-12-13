<?php

namespace App\Models\Simrs;

use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CpptNote extends Model
{
    protected $fillable = [
        'visit_id',
        'inpatient_admission_id',
        'patient_id',
        'author_id',
        'profession',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'instruction',
        'verified_by_dpjp_id',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'subjective' => 'encrypted',
            'objective' => 'encrypted',
            'assessment' => 'encrypted',
            'plan' => 'encrypted',
            'instruction' => 'encrypted',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new DomainException('Catatan CPPT bersifat permanen (append-only) dan tidak dapat dihapus.', 422);
        });
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(InpatientAdmission::class, 'inpatient_admission_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_dpjp_id');
    }
}
