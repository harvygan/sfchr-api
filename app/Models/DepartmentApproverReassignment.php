<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

final class DepartmentApproverReassignment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'workflow_type', 'request_id', 'branch_id', 'department_id',
        'previous_approver_employee_id', 'new_approver_employee_id',
        'reason', 'reassigned_by_user_id',
    ];

    public function previousApprover() { return $this->belongsTo(EmployeeModel::class, 'previous_approver_employee_id'); }
    public function newApprover() { return $this->belongsTo(EmployeeModel::class, 'new_approver_employee_id'); }
    public function reassignedBy() { return $this->belongsTo(UserModel::class, 'reassigned_by_user_id'); }
}
