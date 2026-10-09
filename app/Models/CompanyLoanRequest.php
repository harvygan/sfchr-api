<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyLoanRequest extends Model
{
    protected $table = 'company_loan_requests';

    protected $fillable = [
        'employee_id',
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
    ];

    protected $casts = [
        'employee_id' => 'integer',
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
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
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
}
