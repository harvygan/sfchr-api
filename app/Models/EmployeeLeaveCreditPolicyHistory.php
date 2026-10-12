<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class EmployeeLeaveCreditPolicyHistory extends Model
{
    protected $table = 'employee_leave_credit_policy_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'assignment_id' => 'integer',
            'employee_id' => 'integer',
            'policy_id' => 'integer',
            'effective_from_year' => 'integer',
            'authority_revision_id' => 'integer',
            'actor_user_id' => 'integer',
        ];
    }
}
