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
        'withdrawal_request_id',
        'payroll_month',
        'payroll_year',
        'payroll_period',
        'transaction_type',
        'amount',
        'running_balance',
        'remarks',
        'source_type',
        'reference_no',
        'created_by',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_id' => 'integer',
        'withdrawal_request_id' => 'integer',
        'payroll_month' => 'integer',
        'payroll_year' => 'integer',
        'payroll_period' => 'integer',
        'amount' => 'float',
        'running_balance' => 'float',
        'created_by' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function withdrawalRequest()
    {
        return $this->belongsTo(EmployeeRetentionWithdrawalRequest::class, 'withdrawal_request_id', 'id');
    }
}
