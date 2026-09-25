<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GovernmentLoanSchedule extends Model
{
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_DEDUCTED = 'deducted';
    protected $fillable = ['government_loan_id', 'year', 'month', 'cutoff', 'coverage_type', 'scheduled_amount', 'monthly_sequence', 'cutoff_sequence', 'status'];
    protected $casts = ['government_loan_id' => 'integer', 'year' => 'integer', 'month' => 'integer', 'cutoff' => 'integer', 'scheduled_amount' => 'decimal:2', 'monthly_sequence' => 'integer', 'cutoff_sequence' => 'integer'];
    public function loan() { return $this->belongsTo(GovernmentLoan::class, 'government_loan_id'); }
    public function transactions() { return $this->hasMany(GovernmentLoanTransaction::class, 'government_loan_schedule_id'); }
    public function payrollArrears() { return $this->hasMany(PayrollDeductionArrear::class, 'government_loan_schedule_id'); }
}
