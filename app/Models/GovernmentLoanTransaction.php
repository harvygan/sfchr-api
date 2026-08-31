<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GovernmentLoanTransaction extends Model
{
    public const TYPE_DEDUCTION = 'deduction';
    public const TYPE_PAYROLL_DEDUCTION = self::TYPE_DEDUCTION;
    public const TYPE_REVERSAL = 'reversal';

    protected $fillable = ['government_loan_id', 'government_loan_schedule_id', 'payroll_deduction_arrear_resolution_id', 'employee_id', 'year', 'month', 'cutoff', 'amount', 'transaction_type', 'payroll_run_key', 'coverage_type', 'coverage_from', 'coverage_to', 'reversal_of_id', 'balance_after', 'remarks', 'idempotency_key'];
    protected $casts = ['amount' => 'decimal:2', 'balance_after' => 'decimal:2', 'coverage_from' => 'date', 'coverage_to' => 'date'];
    public function loan() { return $this->belongsTo(GovernmentLoan::class, 'government_loan_id'); }
    public function schedule() { return $this->belongsTo(GovernmentLoanSchedule::class, 'government_loan_schedule_id'); }
    public function reversedTransaction() { return $this->belongsTo(self::class, 'reversal_of_id'); }
    public function reversals() { return $this->hasMany(self::class, 'reversal_of_id'); }
    public function arrearResolution() { return $this->belongsTo(PayrollDeductionArrearResolution::class, 'payroll_deduction_arrear_resolution_id'); }
}
