<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveCreditPayrollImpact extends Model
{
    protected $table = 'leave_credit_payroll_impacts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'reconciliation_run_id' => 'integer',
            'employee_id' => 'integer',
            'credit_year' => 'integer',
            'payroll_id' => 'integer',
            'old_funded_units' => 'decimal:3',
            'new_funded_units' => 'decimal:3',
            'difference_units' => 'decimal:3',
            'metadata' => 'array',
            'actor_user_id' => 'integer',
        ];
    }
}
