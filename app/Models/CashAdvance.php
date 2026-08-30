<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class CashAdvance extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_ONGOING = 'ongoing';
    public const STATUS_FULLY_PAID = 'fully_paid';
    public const STATUS_CANCELLED = 'cancelled';
    public const MANAGER_STATUS_PENDING = 'pending';
    public const MANAGER_STATUS_APPROVED = 'approved';
    public const MANAGER_STATUS_REJECTED = 'rejected';
    public const WORKFLOW_DEPARTMENT_HEAD_SUBSTITUTE_V1 = 'department_head_substitute_v1';
    public const WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2 = 'branch_department_approver_v2';

    protected $table = 'cash_advances';

    protected $fillable = [
        'employee_id',
        'requested_amount',
        'approved_amount',
        'purpose',
        'preferred_terms',
        'requested_at',
        'authorized_for_deduction',
        'authorized_at',
        'authorized_by_user_id',
        'requires_manager_approval',
        'operations_manager_employee_id',
        'department_approver_employee_id',
        'department_approver_source',
        'workflow_version',
        'approved_by_employee_id',
        'operations_manager_status',
        'operations_manager_approved_at',
        'operations_manager_rejected_at',
        'operations_manager_rejection_reason',
        'operations_manager_action_user_id',
        'operations_manager_action_ip',
        'operations_manager_action_user_agent',
        'employee_signature_path',
        'existing_balance_amount',
        'status',
        'approved_by_user_id',
        'approved_at',
        'rejected_by_user_id',
        'rejected_at',
        'rejected_reason',
        'remarks',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'requested_amount' => 'float',
        'approved_amount' => 'float',
        'requested_at' => 'datetime',
        'authorized_for_deduction' => 'boolean',
        'authorized_at' => 'datetime',
        'authorized_by_user_id' => 'integer',
        'requires_manager_approval' => 'boolean',
        'operations_manager_employee_id' => 'integer',
        'department_approver_employee_id' => 'integer',
        'approved_by_employee_id' => 'integer',
        'operations_manager_approved_at' => 'datetime',
        'operations_manager_rejected_at' => 'datetime',
        'operations_manager_action_user_id' => 'integer',
        'existing_balance_amount' => 'float',
        'approved_by_user_id' => 'integer',
        'approved_at' => 'datetime',
        'rejected_by_user_id' => 'integer',
        'rejected_at' => 'datetime',
    ];

    public function usesDepartmentApproverWorkflow(): bool
    {
        return in_array($this->workflow_version, [
            self::WORKFLOW_DEPARTMENT_HEAD_SUBSTITUTE_V1,
            self::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2,
        ], true);
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function authorizedBy()
    {
        return $this->belongsTo(UserModel::class, 'authorized_by_user_id', 'id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(UserModel::class, 'approved_by_user_id', 'id');
    }

    public function operationsManager()
    {
        return $this->belongsTo(EmployeeModel::class, 'operations_manager_employee_id', 'id');
    }

    public function approvedByEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'approved_by_employee_id', 'id');
    }

    public function departmentApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id', 'id');
    }

    public function operationsManagerActionUser()
    {
        return $this->belongsTo(UserModel::class, 'operations_manager_action_user_id', 'id');
    }

    public function rejectedBy()
    {
        return $this->belongsTo(UserModel::class, 'rejected_by_user_id', 'id');
    }

    public function employeeAccountCharge()
    {
        return $this->hasOne(EmployeeAccountCharge::class, 'source_id', 'id')
            ->where('employee_account_charges.source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE);
    }
}
