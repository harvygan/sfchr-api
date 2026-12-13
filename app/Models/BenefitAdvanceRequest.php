<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class BenefitAdvanceRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const DEPARTMENT_PENDING = 'pending';
    public const DEPARTMENT_APPROVED = 'approved';
    public const DEPARTMENT_REJECTED = 'rejected';

    public const MONTHS = [
        1 => 'January',
        2 => 'February',
        3 => 'March',
        4 => 'April',
        5 => 'May',
        6 => 'June',
        7 => 'July',
        8 => 'August',
        9 => 'September',
        10 => 'October',
        11 => 'November',
        12 => 'December',
    ];

    public const BENEFIT_TYPES = [
        'thirteenth_month' => '13th Month Pay',
        'bonus' => 'Bonus',
    ];

    protected $table = 'benefit_advance_requests';

    protected $fillable = [
        'employee_id', 'employee_code_snapshot', 'employee_name_snapshot',
        'branch_id_at_filing', 'branch_name_snapshot', 'department_id_at_filing', 'department_name_snapshot',
        'benefit_type', 'payroll_year', 'advance_month', 'requested_amount', 'employee_authorized', 'authorized_at',
        'department_approver_employee_id', 'department_approver_assignment_id', 'department_approver_source',
        'department_approval_status', 'department_approved_by_employee_id', 'department_approved_at',
        'department_rejected_by_employee_id', 'department_rejected_at', 'department_approval_remarks',
        'status', 'monthly_salary', 'expected_half_benefit', 'approved_advance_amount', 'interest_amount', 'net_amount',
        'claimed_at',
        'hr_decided_by_user_id', 'hr_decided_at', 'hr_remarks', 'rejection_reason',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'branch_id_at_filing' => 'integer',
        'department_id_at_filing' => 'integer',
        'payroll_year' => 'integer',
        'advance_month' => 'integer',
        'requested_amount' => 'decimal:2',
        'employee_authorized' => 'boolean',
        'authorized_at' => 'datetime',
        'department_approver_employee_id' => 'integer',
        'department_approver_assignment_id' => 'integer',
        'department_approved_by_employee_id' => 'integer',
        'department_approved_at' => 'datetime',
        'department_rejected_by_employee_id' => 'integer',
        'department_rejected_at' => 'datetime',
        'monthly_salary' => 'decimal:2',
        'expected_half_benefit' => 'decimal:2',
        'approved_advance_amount' => 'decimal:2',
        'interest_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'hr_decided_by_user_id' => 'integer',
        'hr_decided_at' => 'datetime',
        'claimed_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function departmentApprover(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id', 'id');
    }

    public function departmentApprovedBy(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approved_by_employee_id', 'id');
    }

    public function departmentRejectedBy(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'department_rejected_by_employee_id', 'id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(BenefitAdvanceRequestHistory::class, 'benefit_advance_request_id');
    }

    public function benefitTypeLabel(): string
    {
        return self::BENEFIT_TYPES[$this->benefit_type] ?? 'Benefit Advance';
    }

    public function advanceMonthLabel(): string
    {
        return self::MONTHS[(int) $this->advance_month] ?? 'Month not specified';
    }

    public function payrollPeriodLabel(): string
    {
        $month = $this->advanceMonthLabel();
        $year = (int) ($this->payroll_year ?: $this->created_at?->year ?: 0);

        return $year > 0 ? $month.' '.$year : $month;
    }

    public function workflowLabel(): string
    {
        if ($this->claimed_at !== null) {
            return 'Claimed by employee';
        }
        if ($this->status === self::STATUS_APPROVED) {
            return 'Approved by HR';
        }
        if ($this->status === self::STATUS_REJECTED) {
            return 'Disapproved';
        }
        return $this->department_approval_status === self::DEPARTMENT_APPROVED
            ? 'Pending HR review'
            : 'Pending department approver';
    }
}
