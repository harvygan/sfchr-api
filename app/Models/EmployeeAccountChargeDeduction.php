<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeAccountChargeDeduction extends Model
{
    public const STATUS_POSTED = 'posted';
    public const STATUS_REVERSED = 'reversed';
    public const STATUS_VOIDED = 'voided';

    protected $table = 'employee_account_charge_deductions';

    protected $fillable = [
        'employee_account_charge_id',
        'employee_account_charge_schedule_id',
        'employee_id',
        'payroll_month',
        'payroll_year',
        'payroll_period',
        'payroll_run_key',
        'payroll_coverage_type',
        'payroll_coverage_from',
        'payroll_coverage_to',
        'base_due_amount',
        'additional_due_amount',
        'carryover_amount',
        'attempted_amount',
        'deduction_id',
        'amount',
        'payrelease_emid',
        'payrelease_payid',
        'payrelease_paytype',
        'status',
        'posted_at',
        'reversed_at',
        'created_by',
    ];

    protected $casts = [
        'employee_account_charge_id' => 'integer',
        'employee_account_charge_schedule_id' => 'integer',
        'employee_id' => 'integer',
        'payroll_month' => 'integer',
        'payroll_year' => 'integer',
        'payroll_period' => 'integer',
        'payroll_coverage_from' => 'date',
        'payroll_coverage_to' => 'date',
        'base_due_amount' => 'float',
        'additional_due_amount' => 'float',
        'carryover_amount' => 'float',
        'attempted_amount' => 'float',
        'deduction_id' => 'integer',
        'amount' => 'float',
        'payrelease_emid' => 'integer',
        'payrelease_payid' => 'integer',
        'payrelease_paytype' => 'integer',
        'posted_at' => 'datetime',
        'reversed_at' => 'datetime',
        'created_by' => 'integer',
    ];

    public function accountCharge()
    {
        return $this->belongsTo(EmployeeAccountCharge::class, 'employee_account_charge_id', 'id');
    }

    public function schedule()
    {
        return $this->belongsTo(EmployeeAccountChargeSchedule::class, 'employee_account_charge_schedule_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deduction_id', 'id');
    }
}
