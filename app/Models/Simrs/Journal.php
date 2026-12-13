<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class Journal extends Model
{
    protected $fillable = [
        'journal_no',
        'journal_date',
        'fiscal_period_id',
        'reference_type',
        'reference_id',
        'description',
        'total_debit',
        'total_credit',
        'reversal_of_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'journal_date' => 'date',
            'total_debit' => 'decimal:2',
            'total_credit' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Jurnal akuntansi yang sudah diposting tidak dapat diubah. Gunakan jurnal pembalik (reversal).');
        });

        static::deleting(function () {
            throw new LogicException('Jurnal akuntansi bersifat permanen dan tidak dapat dihapus.');
        });
    }

    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
