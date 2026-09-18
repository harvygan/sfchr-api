<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class EmployeeLeaveCreditPolicyAssignment extends Model
{
    protected $table = 'employee_leave_credit_policy_assignments';

    protected $fillable = [
        'employee_id',
        'policy_id',
        'effective_from_year',
        'assigned_by',
        'assigned_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'employee_id' => 'integer',
            'policy_id' => 'integer',
            'effective_from_year' => 'integer',
            'assigned_by' => 'integer',
            'assigned_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(LeaveCreditPolicy::class, 'policy_id', 'id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(MUser::class, 'assigned_by', 'id');
    }
}
