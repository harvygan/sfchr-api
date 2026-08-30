<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PayrollDeductionPolicy extends Model
{
    public const KEY_MINIMUM_TAKE_HOME_AFTER_PROTECTED_DEDUCTIONS = 'minimum_take_home_after_protected_deductions';

    protected $table = 'payroll_deduction_policies';

    protected $fillable = [
        'policy_key',
        'minimum_take_home',
        'enabled',
    ];

    protected $casts = [
        'minimum_take_home' => 'decimal:2',
        'enabled' => 'boolean',
    ];
}
