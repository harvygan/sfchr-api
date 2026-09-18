<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class LeaveCreditYearSnapshot extends Model
{
    protected $table = 'leave_credit_year_snapshots';

    /** Historical snapshots are written by explicit initialization/backfill flows. */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Leave-credit year snapshots are immutable.');
        });
        static::deleting(static function (): void {
            throw new LogicException('Leave-credit year snapshots cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'emleaverec_id' => 'integer',
            'employee_id' => 'integer',
            'employee_dtr_id_snapshot' => 'integer',
            'credit_year' => 'integer',
            'policy_id' => 'integer',
            'domain_version' => 'integer',
            'vl_credit_amount' => 'decimal:3',
            'sl_credit_amount' => 'decimal:3',
            'sil_credit_amount' => 'decimal:3',
            'resolved_effectivity_month' => 'integer',
            'calculated_annual_grant_vl' => 'decimal:3',
            'calculated_annual_grant_sl' => 'decimal:3',
            'calculated_annual_grant_sil' => 'decimal:3',
            'vl_carryover_enabled' => 'boolean',
            'vl_carryover_limit' => 'decimal:3',
            'sl_carryover_enabled' => 'boolean',
            'sl_carryover_limit' => 'decimal:3',
            'sil_carryover_enabled' => 'boolean',
            'sil_carryover_limit' => 'decimal:3',
            'monetization_enabled' => 'boolean',
            'monetization_cutoff_month' => 'integer',
            'monetization_cutoff_day' => 'integer',
            'monetization_eligible_vl' => 'boolean',
            'monetization_eligible_sl' => 'boolean',
            'monetization_eligible_sil' => 'boolean',
            'monetization_classification' => 'integer',
            'remaining_value_eligible_vl' => 'boolean',
            'remaining_value_eligible_sl' => 'boolean',
            'remaining_value_eligible_sil' => 'boolean',
            'dtr_leave_credit_conversion_enabled' => 'boolean',
            'dtr_leave_credit_conversion_eligible_vl' => 'boolean',
            'dtr_leave_credit_conversion_eligible_sl' => 'boolean',
            'dtr_leave_credit_conversion_eligible_sil' => 'boolean',
            'monetization_payroll_cutoff' => 'integer',
            'opening_vl' => 'decimal:3',
            'opening_sl' => 'decimal:3',
            'opening_sil' => 'decimal:3',
            'carryover_vl' => 'decimal:3',
            'carryover_sl' => 'decimal:3',
            'carryover_sil' => 'decimal:3',
            'manual_opening_adjustment_vl' => 'decimal:3',
            'manual_opening_adjustment_sl' => 'decimal:3',
            'manual_opening_adjustment_sil' => 'decimal:3',
            'initialized_by' => 'integer',
            'initialized_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function leaveCreditRecord(): BelongsTo
    {
        return $this->belongsTo(Emleaverec::class, 'emleaverec_id', 'id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(LeaveCreditPolicy::class, 'policy_id', 'id');
    }

    public function initializer(): BelongsTo
    {
        return $this->belongsTo(MUser::class, 'initialized_by', 'id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(LeaveCreditAdjustment::class, 'snapshot_id', 'id');
    }
}
