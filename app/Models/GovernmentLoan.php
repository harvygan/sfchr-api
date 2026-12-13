<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

final class GovernmentLoan extends Model
{
    public const STATUS_PENDING_DEPARTMENT_APPROVAL = 'pending_department_approval';
    public const STATUS_PENDING_ADMIN = 'pending_admin';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const AGENCY_PENDING = 'pending';
    public const AGENCY_APPROVED = 'approved';
    public const AGENCY_DECLINED = 'declined';

    protected $fillable = [
        'employee_id', 'branch_id_at_filing', 'government_loan_agency_id', 'government_loan_type_id', 'application_reference',
        'application_date', 'requested_principal', 'employee_remarks', 'filed_at', 'status', 'agency_status',
        'department_approved_at', 'rejected_at', 'rejection_reason', 'cancelled_at', 'cancellation_reason',
        'department_approver_employee_id', 'department_approver_source', 'employee_name_snapshot', 'department_snapshot',
        'employer_certified_by_user_id', 'employer_certified_at', 'certification_reference', 'certification_remarks',
        'agency_approved_at', 'official_loan_reference', 'approved_principal', 'interest_rate_percent', 'interest_amount',
        'fees', 'penalties', 'prior_balance', 'official_total_payable', 'official_monthly_amortization', 'frequency',
        'start_year', 'start_month', 'start_cutoff', 'planned_end_year', 'planned_end_month', 'planned_end_cutoff',
        'coverage_type', 'official_term_months', 'start_payroll_period', 'planned_end_payroll_period',
        'planned_end_mode',
        'original_month_count', 'original_cutoff_count', 'activated_at', 'activated_by_user_id', 'completed_at',
    ];

    protected $casts = [
        'application_date' => 'date', 'filed_at' => 'datetime', 'department_approved_at' => 'datetime',
        'rejected_at' => 'datetime', 'cancelled_at' => 'datetime', 'employer_certified_at' => 'datetime',
        'agency_approved_at' => 'datetime', 'activated_at' => 'datetime', 'completed_at' => 'datetime',
        'employee_id' => 'integer', 'branch_id_at_filing' => 'integer', 'government_loan_agency_id' => 'integer', 'government_loan_type_id' => 'integer',
        'department_approver_employee_id' => 'integer', 'employer_certified_by_user_id' => 'integer', 'activated_by_user_id' => 'integer',
        'requested_principal' => 'decimal:2', 'approved_principal' => 'decimal:2', 'interest_rate_percent' => 'decimal:4',
        'interest_amount' => 'decimal:2', 'fees' => 'decimal:2', 'penalties' => 'decimal:2', 'prior_balance' => 'decimal:2',
        'official_total_payable' => 'decimal:2', 'official_monthly_amortization' => 'decimal:2',
        'official_term_months' => 'integer', 'start_payroll_period' => 'integer', 'planned_end_payroll_period' => 'integer',
        'planned_end_mode' => 'string',
    ];

    public function employee() { return $this->belongsTo(EmployeeModel::class, 'employee_id'); }
    public function branchAtFiling() { return $this->belongsTo(ComBranch::class, 'branch_id_at_filing', 'id'); }
    public function agency() { return $this->belongsTo(GovernmentLoanAgency::class, 'government_loan_agency_id'); }
    public function loanType() { return $this->belongsTo(GovernmentLoanType::class, 'government_loan_type_id'); }
    public function departmentApprover() { return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id'); }
    public function employerCertifier() { return $this->belongsTo(UserModel::class, 'employer_certified_by_user_id'); }
    public function activatedByUser() { return $this->belongsTo(UserModel::class, 'activated_by_user_id'); }
    public function schedules() { return $this->hasMany(GovernmentLoanSchedule::class); }
    public function transactions() { return $this->hasMany(GovernmentLoanTransaction::class); }
    public function attachments() { return $this->hasMany(GovernmentLoanAttachment::class); }
    public function periodSelections() { return $this->hasMany(GovernmentLoanPeriodSelection::class, 'government_loan_id'); }
}
