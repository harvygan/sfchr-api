<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class EmployeeRetentionSchedule extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_DEDUCTED = 'deducted';
    public const STATUS_REVERSED = 'reversed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'employee_retention_schedules';

    protected $fillable = [
        'employee_retention_setting_id', 'employee_retention_request_id', 'installment_sequence',
        'payroll_year', 'payroll_month', 'payroll_period', 'deduction_method',
        'payroll_coverage_type',
        'scheduled_amount', 'deducted_amount', 'status', 'payroll_run_key', 'posted_at',
    ];

    protected $casts = [
        'employee_retention_setting_id' => 'integer', 'employee_retention_request_id' => 'integer',
        'installment_sequence' => 'integer', 'payroll_year' => 'integer', 'payroll_month' => 'integer',
        'payroll_period' => 'integer', 'scheduled_amount' => 'float', 'deducted_amount' => 'float',
        'payroll_coverage_type' => 'string',
        'posted_at' => 'datetime',
    ];

    public function setting()
    {
        return $this->belongsTo(EmployeeRetentionSetting::class, 'employee_retention_setting_id');
    }

    public function request()
    {
        return $this->belongsTo(EmployeeRetentionRequest::class, 'employee_retention_request_id');
    }

    public function arrears()
    {
        return $this->hasMany(PayrollDeductionArrear::class, 'employee_retention_schedule_id');
    }
}
