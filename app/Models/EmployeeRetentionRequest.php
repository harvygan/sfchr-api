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
    public const MODE_PAYROLL_DEDUCTION = 'payroll_deduction';

    protected $table = 'employee_retention_requests';

    protected $fillable = [
        'reference_no',
        'employee_id',
        'approved_setting_id',
        'requested_by_user_id',
        'deduction_amount',
        'total_amount',
        'deduction_type',
        'mode_of_payment',
        'payment_schedule',
        'start_month',
        'start_year',
        'start_pay_period',
        'purpose',
        'status',
        'employee_approved_at',
        'employee_rejected_at',
        'employee_rejection_reason',
        'employee_approval_user_id',
        'employee_approval_ip',
        'employee_approval_user_agent',
        'employee_approval_statement',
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
        'approved_setting_id' => 'integer',
        'requested_by_user_id' => 'integer',
        'deduction_amount' => 'float',
        'total_amount' => 'float',
        'start_month' => 'integer',
        'start_year' => 'integer',
        'start_pay_period' => 'integer',
        'employee_approved_at' => 'datetime',
        'employee_rejected_at' => 'datetime',
        'employee_approval_user_id' => 'integer',
        'cancelled_by_user_id' => 'integer',
        'cancelled_at' => 'datetime',
        'completed_at' => 'datetime',
        'date_hired_snapshot' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function approvedSetting()
    {
        return $this->belongsTo(EmployeeRetentionSetting::class, 'approved_setting_id', 'id');
    }

    public function requestedBy()
    {
        return $this->belongsTo(UserModel::class, 'requested_by_user_id', 'id');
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
}
