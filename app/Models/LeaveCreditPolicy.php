<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class LeaveCreditPolicy extends Model
{
    public const CATEGORY_BOTH = 'both';
    public const CATEGORY_ACADEMIC = 'academic';
    public const CATEGORY_NON_ACADEMIC = 'non_academic';
    public const ACCRUAL_MONTHLY = 'monthly';
    public const ACCRUAL_ANNUAL_UPFRONT = 'annual_upfront';

    public const EFFECTIVITY_CALENDAR_YEAR = 'calendar_year';
    public const EFFECTIVITY_HIRE_MONTH = 'hire_month';
    public const EFFECTIVITY_CONFIGURED_MONTH = 'configured_month';

    public const PRORATION_FULL_GRANT = 'full_grant';
    public const PRORATION_REMAINING_MONTHS = 'remaining_months';

    protected $table = 'leave_credit_policies';

    protected $fillable = [
        'name',
        'description',
        'department_category',
        'accrual_method',
        'vl_credit_amount',
        'sl_credit_amount',
        'sil_credit_amount',
        'effectivity_basis',
        'effectivity_month',
        'annual_proration_method',
        'vl_carryover_enabled',
        'vl_carryover_limit',
        'sl_carryover_enabled',
        'sl_carryover_limit',
        'sil_carryover_enabled',
        'sil_carryover_limit',
        'monetization_enabled',
        'monetization_cutoff_month',
        'monetization_cutoff_day',
        'monetization_eligible_vl',
        'monetization_eligible_sl',
        'monetization_eligible_sil',
        'monetization_classification',
        'remaining_value_eligible_vl',
        'remaining_value_eligible_sl',
        'remaining_value_eligible_sil',
        'dtr_leave_credit_conversion_enabled',
        'dtr_leave_credit_conversion_bucket',
        'dtr_leave_credit_conversion_eligible_vl',
        'dtr_leave_credit_conversion_eligible_sl',
        'dtr_leave_credit_conversion_eligible_sil',
        'monetization_payroll_cutoff',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'vl_credit_amount' => 'decimal:3',
            'sl_credit_amount' => 'decimal:3',
            'sil_credit_amount' => 'decimal:3',
            'effectivity_month' => 'integer',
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
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(MUser::class, 'created_by', 'id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(MUser::class, 'updated_by', 'id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeLeaveCreditPolicyAssignment::class, 'policy_id', 'id');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(LeaveCreditYearSnapshot::class, 'policy_id', 'id');
    }
}
