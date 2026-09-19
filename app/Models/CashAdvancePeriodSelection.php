<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashAdvancePeriodSelection extends Model
{
    use HasFactory;

    protected $table = 'cash_advance_period_selections';

    protected $fillable = [
        'employee_account_charge_id',
        'coverage_type',
        'payroll_period',
    ];

    protected $casts = [
        'payroll_period' => 'integer',
    ];

    public function employeeAccountCharge()
    {
        return $this->belongsTo(EmployeeAccountCharge::class);
    }
}
