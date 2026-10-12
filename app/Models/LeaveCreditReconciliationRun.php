<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveCreditReconciliationRun extends Model
{
    protected $table = 'leave_credit_reconciliation_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'employee_id' => 'integer',
            'credit_year' => 'integer',
            'authority_revision_id' => 'integer',
            'before_state' => 'array',
            'after_state' => 'array',
            'payroll_state' => 'array',
            'actor_user_id' => 'integer',
            'completed_at' => 'datetime',
        ];
    }
}
