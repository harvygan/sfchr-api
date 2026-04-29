<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeAccountChargeSchedule extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_DEDUCTED = 'deducted';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_REVERSED = 'reversed';

    protected $table = 'employee_account_charge_schedules';

    protected $fillable = [
        'employee_account_charge_id',
        'payroll_month',
        'payroll_year',
        'payroll_period',
        'scheduled_amount',
        'deducted_amount',
        'remaining_after',
        'status',
        'due_date',
    ];

    protected $casts = [
        'employee_account_charge_id' => 'integer',
        'payroll_month' => 'integer',
        'payroll_year' => 'integer',
        'payroll_period' => 'integer',
        'scheduled_amount' => 'float',
        'deducted_amount' => 'float',
        'remaining_after' => 'float',
        'due_date' => 'date',
    ];

    public function accountCharge()
    {
        return $this->belongsTo(EmployeeAccountCharge::class, 'employee_account_charge_id', 'id');
    }

    public function deductions()
    {
        return $this->hasMany(EmployeeAccountChargeDeduction::class, 'employee_account_charge_schedule_id', 'id');
    }
}
