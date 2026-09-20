<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GovernmentLoanPeriodSelection extends Model
{
    protected $fillable = ['government_loan_id', 'coverage_type', 'payroll_period'];

    protected $casts = [
        'government_loan_id' => 'integer',
        'payroll_period' => 'integer',
    ];

    public function loan()
    {
        return $this->belongsTo(GovernmentLoan::class, 'government_loan_id');
    }
}
