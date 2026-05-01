<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeAccountCharge extends Model
{
    public const SOURCE_CASH_ADVANCE = 'cash_advance';
    public const SOURCE_LOAN = 'loan';
    public const SOURCE_OTHER = 'other';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ONGOING = 'ongoing';
    public const STATUS_FULLY_PAID = 'fully_paid';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REVERSED = 'reversed';

    protected $table = 'employee_account_charges';

    protected $fillable = [
        'employee_id',
        'source_type',
        'source_id',
        'deduction_id',
        'original_amount',
        'approved_amount',
        'paid_amount',
        'remaining_balance',
        'deduction_per_payroll',
        'number_of_payments',
        'retention_amount',
        'start_month',
        'start_year',
        'start_pay_period',
        'end_month',
        'end_year',
        'end_pay_period',
        'status',
        'authorized_for_deduction',
        'authorized_at',
        'authorized_by_user_id',
        'approved_by_user_id',
        'approved_at',
        'rejected_by_user_id',
        'rejected_at',
        'rejected_reason',
        'remarks',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'source_id' => 'integer',
        'deduction_id' => 'integer',
        'original_amount' => 'float',
        'approved_amount' => 'float',
        'paid_amount' => 'float',
        'remaining_balance' => 'float',
        'deduction_per_payroll' => 'float',
        'number_of_payments' => 'integer',
        'retention_amount' => 'float',
        'start_month' => 'integer',
        'start_year' => 'integer',
        'start_pay_period' => 'integer',
        'end_month' => 'integer',
        'end_year' => 'integer',
        'end_pay_period' => 'integer',
        'authorized_for_deduction' => 'boolean',
        'authorized_at' => 'datetime',
        'authorized_by_user_id' => 'integer',
        'approved_by_user_id' => 'integer',
        'approved_at' => 'datetime',
        'rejected_by_user_id' => 'integer',
        'rejected_at' => 'datetime',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deduction_id', 'id');
    }

    public function schedules()
    {
        return $this->hasMany(EmployeeAccountChargeSchedule::class, 'employee_account_charge_id', 'id');
    }

    public function deductions()
    {
        return $this->hasMany(EmployeeAccountChargeDeduction::class, 'employee_account_charge_id', 'id');
    }

    public function histories()
    {
        return $this->hasMany(EmployeeAccountChargeHistory::class, 'employee_account_charge_id', 'id');
    }

    public function authorizedBy()
    {
        return $this->belongsTo(UserModel::class, 'authorized_by_user_id', 'id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(UserModel::class, 'approved_by_user_id', 'id');
    }

    public function rejectedBy()
    {
        return $this->belongsTo(UserModel::class, 'rejected_by_user_id', 'id');
    }

    public function cashAdvance()
    {
        return $this->belongsTo(CashAdvance::class, 'source_id', 'id')
            ->where('source_type', self::SOURCE_CASH_ADVANCE);
    }
}
