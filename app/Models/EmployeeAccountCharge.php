<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Illuminate\Database\Eloquent\Model;

class EmployeeAccountCharge extends Model
{
    public const FREQUENCY_SEMI_MONTHLY = 'semi_monthly';
    public const FREQUENCY_MONTHLY_FIRST_CUTOFF = 'monthly_first_cutoff';
    public const FREQUENCY_MONTHLY_MONTH_END = 'monthly_month_end';
    public const FREQUENCY_WEEKLY = 'weekly';
    public const SOURCE_CASH_ADVANCE = 'cash_advance';
    public const SOURCE_COMPANY_LOAN = 'company_loan';
    public const SOURCE_LOAN = 'loan';
    public const SOURCE_OTHER = 'other';
    public const SOURCE_GENERAL_CHARGE = 'general_charge';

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
        'amortization_basis',
        'number_of_payments',
        'successful_deduction_count',
        'skipped_payroll_count',
        'additional_recurring_deduction',
        'additional_deduction_effective_date',
        'carryover_amount',
        'last_successful_deduction_date',
        'retention_amount',
        'start_month',
        'start_year',
        'start_pay_period',
        'start_deduction_date',
        'deduction_interval_days',
        'deduction_frequency',
        'schedule_mode',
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
        'cash_advance_coverage_type',
        'cash_advance_payable_term_months',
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
        'amortization_basis' => 'string',
        'number_of_payments' => 'integer',
        'successful_deduction_count' => 'integer',
        'skipped_payroll_count' => 'integer',
        'additional_recurring_deduction' => 'float',
        'additional_deduction_effective_date' => 'date',
        'carryover_amount' => 'float',
        'last_successful_deduction_date' => 'date',
        'retention_amount' => 'float',
        'start_month' => 'integer',
        'start_year' => 'integer',
        'start_pay_period' => 'integer',
        'start_deduction_date' => 'date',
        'deduction_interval_days' => 'integer',
        'deduction_frequency' => 'string',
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
        'cash_advance_payable_term_months' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function resolvedDeductionFrequency(): ?string
    {
        if (in_array($this->deduction_frequency, [self::FREQUENCY_SEMI_MONTHLY, self::FREQUENCY_MONTHLY_FIRST_CUTOFF, self::FREQUENCY_MONTHLY_MONTH_END, self::FREQUENCY_WEEKLY], true)) {
            return $this->deduction_frequency;
        }

        return match ((int) $this->deduction_interval_days) {
            15 => self::FREQUENCY_SEMI_MONTHLY,
            30 => self::FREQUENCY_MONTHLY_MONTH_END,
            default => null,
        };
    }

    public function deductionFrequencyLabel(): string
    {
        if ($this->cash_advance_coverage_type === 'whole_month') {
            return '15th & 30th of the Month';
        }

        return match ($this->resolvedDeductionFrequency()) {
            self::FREQUENCY_SEMI_MONTHLY => 'Every Payroll — 15th and Month-End',
            self::FREQUENCY_MONTHLY_FIRST_CUTOFF => 'Monthly — 15th Cut-off Only',
            self::FREQUENCY_MONTHLY_MONTH_END => 'Monthly — Month-End Only',
            self::FREQUENCY_WEEKLY => 'Weekly — Every Payroll Period',
            default => 'Legacy',
        };
    }

    public function startCutoffLabel(): string
    {
        return $this->periodLabel($this->start_year, $this->start_month, $this->start_pay_period)
            ?: (optional($this->start_deduction_date)->format('Y-m-d') ?? '');
    }

    public function endCutoffLabel(): string
    {
        return $this->periodLabel($this->end_year, $this->end_month, $this->end_pay_period);
    }

    private function periodLabel(mixed $year, mixed $month, mixed $period): string
    {
        if (!$year || !$month) {
            return '';
        }

        if ($this->cash_advance_coverage_type === 'whole_month' && (int) $period === WholeMonthPayrollPeriod::PAYROLL_PERIOD) {
            return (new WholeMonthPayrollPeriod((int) $year, (int) $month))->label();
        }

        if ($this->resolvedDeductionFrequency() === self::FREQUENCY_WEEKLY && in_array((int) $period, [1, 2, 3, 4, 5], true)) {
            return (new WeeklyPayrollPeriod((int) $year, (int) $month, (int) $period))->label();
        }

        if (!in_array((int) $period, [1, 2], true)) return '';

        return str_replace('Cutoff', 'Cut-off', (new PayrollCutoff((int) $year, (int) $month, (int) $period))->label());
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
        // source_type belongs to this model's table and is enforced by the
        // charge queries. A belongsTo relation query runs against cash_advances,
        // so putting source_type here would incorrectly target that table.
        return $this->belongsTo(CashAdvance::class, 'source_id', 'id');
    }

    public function generalChargeAuthorizationRequest()
    {
        return $this->hasOne(EmployeeChargeAuthorizationRequest::class, 'employee_account_charge_id', 'id');
    }

    public function additionalDeductionRequests()
    {
        return $this->hasMany(CashAdvanceAdditionalDeductionRequest::class, 'employee_account_charge_id');
    }

    public function cashAdvancePeriodSelections()
    {
        return $this->hasMany(CashAdvancePeriodSelection::class, 'employee_account_charge_id', 'id');
    }

    public function cashAdvanceCoverageLabel(): string
    {
        return match ($this->cash_advance_coverage_type) {
            'weekly' => 'Weekly',
            'whole_month' => '15th & 30th of the Month',
            default => 'Regular Cut-off',
        };
    }
}
