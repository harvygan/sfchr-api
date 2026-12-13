<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class CompanyLoanRequest extends Model
{
    protected $table = 'company_loan_requests';

    public const FILING_GATE_ACTIONABLE = 'actionable';
    public const FILING_GATE_HELD = 'held';

    protected $fillable = [
        'employee_id',
        'branch_id_at_filing',
        'requested_amount',
        'requested_term_months',
        'purpose',
        'authorized_for_deduction',
        'authorized_at',
        'status',
        'approved_amount',
        'approved_term_months',
        'deduction_id',
        'monthly_amortization',
        'coverage_type',
        'selected_periods',
        'start_month',
        'emloan_id',
        'approved_by_user_id',
        'approved_at',
        'rejected_by_user_id',
        'rejected_at',
        'rejected_reason',
        'remarks',
        'department_approver_employee_id',
        'department_approver_assignment_id',
        'department_approver_source',
        'department_approval_status',
        'department_approved_by_employee_id',
        'department_approved_at',
        'department_approval_remarks',
        'purpose_id',
        'purpose_name_snapshot',
        'purpose_is_priority_snapshot',
        'purpose_specify',
        'filing_gate_status',
        'held_at',
        'released_at',
        'hold_reason',
        'released_by_user_id',
        'company_loan_letter_path',
        'company_loan_letter_original_name',
        'company_loan_letter_mime_type',
        'company_loan_letter_size_bytes',
        'company_loan_letter_checksum_sha256',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'branch_id_at_filing' => 'integer',
        'requested_amount' => 'decimal:2',
        'requested_term_months' => 'integer',
        'authorized_for_deduction' => 'boolean',
        'authorized_at' => 'datetime',
        'approved_amount' => 'decimal:2',
        'approved_term_months' => 'integer',
        'deduction_id' => 'integer',
        'monthly_amortization' => 'decimal:2',
        'selected_periods' => 'array',
        'emloan_id' => 'integer',
        'approved_by_user_id' => 'integer',
        'approved_at' => 'datetime',
        'rejected_by_user_id' => 'integer',
        'rejected_at' => 'datetime',
        'department_approver_employee_id' => 'integer',
        'department_approver_assignment_id' => 'integer',
        'department_approved_by_employee_id' => 'integer',
        'department_approved_at' => 'datetime',
        'purpose_id' => 'integer',
        'purpose_is_priority_snapshot' => 'boolean',
        'held_at' => 'datetime',
        'released_at' => 'datetime',
        'released_by_user_id' => 'integer',
        'company_loan_letter_size_bytes' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function branchAtFiling()
    {
        return $this->belongsTo(ComBranch::class, 'branch_id_at_filing', 'id');
    }

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deduction_id', 'id');
    }

    public function payrollLoan()
    {
        return $this->belongsTo(EmLoanModel::class, 'emloan_id', 'id');
    }

    public function departmentApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id', 'id');
    }

    public function departmentApprovedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approved_by_employee_id', 'id');
    }

    public function approvedByUser()
    {
        return $this->belongsTo(UserModel::class, 'approved_by_user_id', 'id');
    }

    public function purposeRecord()
    {
        return $this->belongsTo(CompanyLoanPurpose::class, 'purpose_id');
    }

    public function histories()
    {
        return $this->hasMany(CompanyLoanRequestHistory::class, 'company_loan_request_id')->orderBy('created_at');
    }

    public function additionalDeductionRequests()
    {
        return $this->hasMany(CompanyLoanAdditionalDeductionRequest::class, 'company_loan_request_id')->latest('id');
    }

    public function filingGateLabel(): string
    {
        return ($this->filing_gate_status ?: self::FILING_GATE_ACTIONABLE) === self::FILING_GATE_HELD
            ? 'Held until the approval queue reopens'
            : 'Sent to department approver';
    }
}
