<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeRetentionTransaction extends Model
{
    public const TYPE_PAYROLL_DEDUCTION = 'payroll_deduction';
    public const TYPE_WITHDRAWAL = 'withdrawal';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_REVERSAL = 'reversal';

    protected $table = 'employee_retention_transactions';

    protected $fillable = [
        'employee_id',
        'retention_setting_id',
        'employee_retention_schedule_id',
        'withdrawal_request_id',
        'payroll_month',
        'payroll_year',
        'payroll_period',
        'payroll_coverage_type',
        'payroll_coverage_from',
        'payroll_coverage_to',
        'transaction_type',
        'amount',
        'running_balance',
        'remarks',
        'source_type',
        'reference_no',
        'payroll_run_key',
        'created_by',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_id' => 'integer',
        'retention_setting_id' => 'integer',
        'employee_retention_schedule_id' => 'integer',
        'withdrawal_request_id' => 'integer',
        'payroll_month' => 'integer',
        'payroll_year' => 'integer',
        'payroll_period' => 'integer',
        'amount' => 'float',
        'running_balance' => 'float',
        'created_by' => 'integer',
        'payroll_coverage_from' => 'date',
        'payroll_coverage_to' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function withdrawalRequest()
    {
        return $this->belongsTo(EmployeeRetentionWithdrawalRequest::class, 'withdrawal_request_id', 'id');
    }

    public function retentionSetting()
    {
        return $this->belongsTo(EmployeeRetentionSetting::class, 'retention_setting_id', 'id');
    }

    public function schedule()
    {
        return $this->belongsTo(EmployeeRetentionSchedule::class, 'employee_retention_schedule_id');
    }
}
