<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CompanyLoanAdditionalDeductionRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $table = 'company_loan_additional_deduction_requests';

    protected $fillable = [
        'company_loan_request_id',
        'emloan_id',
        'employee_id',
        'requested_amount',
        'requested_effective_period',
        'authorization_confirmed',
        'employee_reason',
        'status',
        'approved_amount',
        'approved_effective_period',
        'rejection_reason',
        'reviewer_remarks',
        'reviewed_by_user_id',
        'reviewed_at',
    ];

    protected $casts = [
        'company_loan_request_id' => 'integer',
        'emloan_id' => 'integer',
        'employee_id' => 'integer',
        'requested_amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'authorization_confirmed' => 'boolean',
        'reviewed_by_user_id' => 'integer',
        'reviewed_at' => 'datetime',
    ];

    public function companyLoan()
    {
        return $this->belongsTo(CompanyLoanRequest::class, 'company_loan_request_id');
    }

    public function payrollLoan()
    {
        return $this->belongsTo(EmLoanModel::class, 'emloan_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }
}
