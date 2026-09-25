<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class LeaveCreditAdjustment extends Model
{
    protected $table = 'leave_credit_adjustments';

    /** The ledger is append-only; reversals are represented by new rows. */
    protected $guarded = ['*'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Leave-credit adjustments are immutable.');
        });
        static::deleting(static function (): void {
            throw new LogicException('Leave-credit adjustments cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'snapshot_id' => 'integer',
            'effective_date' => 'date:Y-m-d',
            'vl_amount' => 'decimal:3',
            'sl_amount' => 'decimal:3',
            'sil_amount' => 'decimal:3',
            'created_by' => 'integer',
            'reverses_adjustment_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(LeaveCreditYearSnapshot::class, 'snapshot_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(MUser::class, 'created_by', 'id');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_adjustment_id', 'id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_adjustment_id', 'id');
    }
}
