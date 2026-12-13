<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MedicalRecordAddendum extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'medical_record_id',
        'author_id',
        'author_name',
        'reason',
        'note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Addendum rekam medis bersifat permanen dan tidak dapat diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Addendum rekam medis bersifat permanen dan tidak dapat dihapus.');
        });
    }

    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
