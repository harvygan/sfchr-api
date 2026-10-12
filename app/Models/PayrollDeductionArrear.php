<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PayrollDeductionArrear extends Model
{
    public const SOURCE_RETENTION = 'retention';
    public const SOURCE_CASH_ADVANCE = 'cash_advance';
    public const SOURCE_COMPANY_LOAN = 'company_loan';
    public const SOURCE_GOVERNMENT_LOAN = 'government_loan';
    public const SOURCE_GENERAL_CHARGE = 'general_charge';

    public const STATUS_OPEN = 'open';
    public const STATUS_RESOLVED = 'resolved';

    protected $table = 'payroll_deduction_arrears';

    protected $fillable = [
        'employee_id',
        'source_type',
        'employee_retention_schedule_id',
        'employee_account_charge_id',
        'employee_account_charge_schedule_id',
        'government_loan_id',
        'government_loan_schedule_id',
        'original_year',
        'original_month',
        'original_cutoff',
        'amount_deferred',
        'amount_resolved',
        'remaining_amount',
        'reason_code',
        'status',
        'created_payroll_run_key',
        'resolved_payroll_run_key',
        'idempotency_key',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'employee_retention_schedule_id' => 'integer',
        'employee_account_charge_id' => 'integer',
        'employee_account_charge_schedule_id' => 'integer',
        'government_loan_id' => 'integer',
        'government_loan_schedule_id' => 'integer',
        'original_year' => 'integer',
        'original_month' => 'integer',
        'original_cutoff' => 'integer',
        'amount_deferred' => 'decimal:2',
        'amount_resolved' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
    ];

    public function retentionSchedule()
    {
        return $this->belongsTo(EmployeeRetentionSchedule::class, 'employee_retention_schedule_id');
    }

    public function accountCharge()
    {
        return $this->belongsTo(EmployeeAccountCharge::class, 'employee_account_charge_id');
    }

    public function accountChargeSchedule()
    {
        return $this->belongsTo(EmployeeAccountChargeSchedule::class, 'employee_account_charge_schedule_id');
    }

    public function governmentLoan()
    {
        return $this->belongsTo(GovernmentLoan::class, 'government_loan_id');
    }

    public function governmentLoanSchedule()
    {
        return $this->belongsTo(GovernmentLoanSchedule::class, 'government_loan_schedule_id');
    }

    public function resolutions()
    {
        return $this->hasMany(PayrollDeductionArrearResolution::class, 'payroll_deduction_arrear_id');
    }
}
