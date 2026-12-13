<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeRetentionRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_COMPLETED = 'completed';

    public const TYPE_FIXED_AMOUNT = 'fixed_amount';
    public const TYPE_PERCENTAGE = 'percentage';
    public const MODE_PAYROLL_DEDUCTION = 'payroll_deduction';
    public const ORIGIN_ADMIN_CREATED = 'admin_created';
    public const ORIGIN_EMPLOYEE_FILED = 'employee_filed';
    public const RETENTION_TYPE_MANDATORY = 'mandatory';
    public const RETENTION_TYPE_DISCRETIONARY = 'discretionary';

    protected $table = 'employee_retention_requests';

    protected $fillable = [
        'reference_no',
        'employee_id',
        'branch_id_at_filing',
        'approved_setting_id',
        'requested_by_user_id',
        'request_origin',
        'deduction_amount',
        'deduction_percentage',
        'retention_type',
        'total_amount',
        'deduction_type',
        'deduction_method',
        'mode_of_payment',
        'payment_schedule',
        'start_month',
        'start_year',
        'start_pay_period',
        'start_period_mode',
        'end_month',
        'end_year',
        'end_pay_period',
        'scheduled_installment_count',
        'deduction_start_date',
        'deduction_end_date',
        'deduction_frequency',
        'payroll_coverage_type',
        'policy_branch_id',
        'policy_department_id',
        'policy_minimum_percentage',
        'policy_source',
        'policy_id',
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
        'purpose',
        'status',
        'employee_approved_at',
        'employee_rejected_at',
        'employee_rejection_reason',
        'employee_approval_user_id',
        'employee_approval_ip',
        'employee_approval_user_agent',
        'employee_approval_statement',
        'employee_acknowledgment_status',
        'employee_acknowledged_at',
        'employee_acknowledgment_user_id',
        'activation_at',
        'cancelled_by_user_id',
        'cancelled_at',
        'cancelled_reason',
        'completed_at',
        'company_name_snapshot',
        'company_address_snapshot',
        'company_contact_snapshot',
        'company_email_snapshot',
        'employee_name_snapshot',
        'employee_code_snapshot',
        'department_snapshot',
        'position_snapshot',
        'date_hired_snapshot',
        'noted_by_snapshot',
        'operations_manager_snapshot',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_id' => 'integer',
        'branch_id_at_filing' => 'integer',
        'approved_setting_id' => 'integer',
        'requested_by_user_id' => 'integer',
        'operations_manager_employee_id' => 'integer',
        'department_approver_employee_id' => 'integer',
        'operations_manager_action_user_id' => 'integer',
        'deduction_amount' => 'float',
        'deduction_percentage' => 'float',
        'total_amount' => 'float',
        'start_month' => 'integer',
        'start_year' => 'integer',
        'start_pay_period' => 'integer',
        'start_period_mode' => 'string',
        'end_month' => 'integer',
        'end_year' => 'integer',
        'end_pay_period' => 'integer',
        'scheduled_installment_count' => 'integer',
        'deduction_start_date' => 'date',
        'deduction_end_date' => 'date',
        'deduction_frequency' => 'string',
        'payroll_coverage_type' => 'string',
        'policy_branch_id' => 'integer',
        'policy_department_id' => 'integer',
        'policy_minimum_percentage' => 'float',
        'policy_id' => 'integer',
        'operations_manager_approved_at' => 'datetime',
        'operations_manager_rejected_at' => 'datetime',
        'employee_approved_at' => 'datetime',
        'employee_rejected_at' => 'datetime',
        'employee_approval_user_id' => 'integer',
        'employee_acknowledged_at' => 'datetime',
        'employee_acknowledgment_user_id' => 'integer',
        'activation_at' => 'datetime',
        'cancelled_by_user_id' => 'integer',
        'cancelled_at' => 'datetime',
        'completed_at' => 'datetime',
        'date_hired_snapshot' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function branchAtFiling()
    {
        return $this->belongsTo(ComBranch::class, 'branch_id_at_filing', 'id');
    }

    public function approvedSetting()
    {
        return $this->belongsTo(EmployeeRetentionSetting::class, 'approved_setting_id', 'id');
    }

    public function schedules()
    {
        return $this->hasMany(EmployeeRetentionSchedule::class, 'employee_retention_request_id');
    }

    public function periodSelections()
    {
        return $this->hasMany(EmployeeRetentionPeriodSelection::class, 'employee_retention_request_id');
    }

    public function requestedBy()
    {
        return $this->belongsTo(UserModel::class, 'requested_by_user_id', 'id');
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

    public function employeeApprovalUser()
    {
        return $this->belongsTo(UserModel::class, 'employee_approval_user_id', 'id');
    }

    public function cancelledBy()
    {
        return $this->belongsTo(UserModel::class, 'cancelled_by_user_id', 'id');
    }

    public function histories()
    {
        return $this->hasMany(EmployeeRetentionRequestHistory::class, 'employee_retention_request_id', 'id')
            ->latest('created_at');
    }

    public function scopeEmployeeOwnedBy($query, int $employeeId)
    {
        return $query
            ->where('employee_id', $employeeId)
            ->where('request_origin', self::ORIGIN_ADMIN_CREATED);
    }

    public function scopeEmployeeActionable($query, int $employeeId)
    {
        return $query
            ->employeeOwnedBy($employeeId)
            ->where('status', self::STATUS_PENDING)
            ->where('operations_manager_status', 'approved')
            ->where('employee_acknowledgment_status', 'pending');
    }

    public function isEmployeeAcknowledgmentActionable(): bool
    {
        return $this->request_origin === self::ORIGIN_ADMIN_CREATED
            && $this->status === self::STATUS_PENDING
            && $this->operations_manager_status === 'approved'
            && $this->employee_acknowledgment_status === 'pending';
    }
}
