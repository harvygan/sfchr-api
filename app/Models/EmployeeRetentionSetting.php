<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class EmployeeRetentionSetting extends Model
{
    public const TYPE_FIXED_AMOUNT = 'fixed_amount';
    public const TYPE_PERCENTAGE = 'percentage';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_STOPPED = 'stopped';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_ENDED = 'ended';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'employee_retention_settings';

    protected $fillable = [
        'employee_id',
        'retention_request_id',
        'deduction_amount',
        'deduction_percentage',
        'deduction_frequency',
        'deduction_start_date',
        'deduction_type',
        'deduction_method',
        'payroll_coverage_type',
        'policy_branch_id',
        'policy_department_id',
        'policy_minimum_percentage',
        'policy_source',
        'policy_id',
        'start_month',
        'start_year',
        'start_pay_period',
        'end_month',
        'end_year',
        'end_pay_period',
        'status',
        'started_at',
        'ended_at',
        'stopped_at',
        'stopped_by',
        'stop_request_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_id' => 'integer',
        'retention_request_id' => 'integer',
        'deduction_amount' => 'float',
        'deduction_percentage' => 'float',
        'payroll_coverage_type' => 'string',
        'policy_branch_id' => 'integer',
        'policy_department_id' => 'integer',
        'policy_minimum_percentage' => 'float',
        'policy_id' => 'integer',
        'start_month' => 'integer',
        'start_year' => 'integer',
        'start_pay_period' => 'integer',
        'end_month' => 'integer',
        'end_year' => 'integer',
        'end_pay_period' => 'integer',
        'deduction_start_date' => 'date',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'stopped_at' => 'datetime',
        'stopped_by' => 'integer',
        'stop_request_id' => 'integer',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function retentionRequest()
    {
        return $this->belongsTo(EmployeeRetentionRequest::class, 'retention_request_id', 'id');
    }

    public function createdBy()
    {
        return $this->belongsTo(UserModel::class, 'created_by', 'id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(UserModel::class, 'updated_by', 'id');
    }

    public function stopRequest()
    {
        return $this->hasOne(EmployeeRetentionStopRequest::class, 'retention_setting_id', 'id')->latestOfMany();
    }

    public function withdrawalRequests()
    {
        return $this->hasMany(EmployeeRetentionWithdrawalRequest::class, 'retention_setting_id', 'id');
    }

    public function isExplicitlyEnded(): bool
    {
        if ($this->status === self::STATUS_ENDED) {
            return true;
        }

        if (!Schema::hasTable('employee_retention_withdrawal_requests')
            || !Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id')) {
            return false;
        }

        $withdrawals = $this->relationLoaded('withdrawalRequests')
            ? $this->getRelation('withdrawalRequests')
            : $this->withdrawalRequests();

        return $withdrawals instanceof \Illuminate\Database\Eloquent\Relations\HasMany
            ? $withdrawals->where('withdrawal_type', EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION)
                ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_RELEASED)
                ->exists()
            : $withdrawals->contains(fn ($withdrawal): bool =>
                $withdrawal->withdrawal_type === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION
                && $withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_RELEASED
            );
    }

    public function isPayrollCollectible(): bool
    {
        return $this->status === self::STATUS_ACTIVE && !$this->isExplicitlyEnded();
    }

    public function transactions()
    {
        return $this->hasMany(EmployeeRetentionTransaction::class, 'retention_setting_id', 'id');
    }

    public function schedules()
    {
        return $this->hasMany(EmployeeRetentionSchedule::class, 'employee_retention_setting_id');
    }

    public function periodSelections()
    {
        return $this->hasMany(EmployeeRetentionPeriodSelection::class, 'employee_retention_setting_id');
    }
}
