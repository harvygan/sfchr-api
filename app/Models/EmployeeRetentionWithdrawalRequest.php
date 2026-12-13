<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeRetentionWithdrawalRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_RELEASED = 'released';
    public const TYPE_CONTINUE_RETENTION = 'continue_retention';
    public const TYPE_END_RETENTION = 'end_retention';
    public const TYPE_BALANCE_ONLY = 'balance_only';
    public const MANAGER_STATUS_PENDING = 'pending';
    public const MANAGER_STATUS_APPROVED = 'approved';
    public const MANAGER_STATUS_REJECTED = 'rejected';

    protected $table = 'employee_retention_withdrawal_requests';

    protected $fillable = [
        'employee_id',
        'branch_id_at_filing',
        'retention_setting_id',
        'requested_amount',
        'current_balance_at_request',
        'withdrawal_type',
        'effective_retention_end_date',
        'operations_manager_employee_id',
        'department_approver_employee_id',
        'department_approver_source',
        'operations_manager_status',
        'operations_manager_approved_at',
        'operations_manager_rejected_at',
        'operations_manager_rejection_reason',
        'operations_manager_action_user_id',
        'operations_manager_action_ip',
        'operations_manager_action_user_agent',
        'snapshot_deduction_start_date',
        'snapshot_deduction_end_date',
        'snapshot_start_year',
        'snapshot_start_month',
        'snapshot_start_pay_period',
        'snapshot_end_year',
        'snapshot_end_month',
        'snapshot_end_pay_period',
        'employee_signature_path',
        'status',
        'request_reason',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'released_by',
        'released_at',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_id' => 'integer',
        'branch_id_at_filing' => 'integer',
        'retention_setting_id' => 'integer',
        'requested_amount' => 'float',
        'current_balance_at_request' => 'float',
        'effective_retention_end_date' => 'date',
        'operations_manager_employee_id' => 'integer',
        'department_approver_employee_id' => 'integer',
        'operations_manager_approved_at' => 'datetime',
        'operations_manager_rejected_at' => 'datetime',
        'operations_manager_action_user_id' => 'integer',
        'snapshot_deduction_start_date' => 'date',
        'snapshot_deduction_end_date' => 'date',
        'snapshot_start_year' => 'integer',
        'snapshot_start_month' => 'integer',
        'snapshot_start_pay_period' => 'integer',
        'snapshot_end_year' => 'integer',
        'snapshot_end_month' => 'integer',
        'snapshot_end_pay_period' => 'integer',
        'approved_by' => 'integer',
        'approved_at' => 'datetime',
        'released_by' => 'integer',
        'released_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function branchAtFiling()
    {
        return $this->belongsTo(ComBranch::class, 'branch_id_at_filing', 'id');
    }

    public function retentionSetting()
    {
        return $this->belongsTo(EmployeeRetentionSetting::class, 'retention_setting_id', 'id');
    }

    public function transactions()
    {
        return $this->hasMany(EmployeeRetentionTransaction::class, 'withdrawal_request_id', 'id');
    }

    public function approver()
    {
        return $this->belongsTo(UserModel::class, 'approved_by', 'id');
    }

    public function operationsManager()
    {
        return $this->belongsTo(EmployeeModel::class, 'operations_manager_employee_id', 'id');
    }

    public function departmentApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id', 'id');
    }

    public function operationsManagerActionUser()
    {
        return $this->belongsTo(UserModel::class, 'operations_manager_action_user_id', 'id');
    }

    public function releaser()
    {
        return $this->belongsTo(UserModel::class, 'released_by', 'id');
    }
}
