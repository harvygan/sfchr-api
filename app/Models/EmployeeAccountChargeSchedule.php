<?php

declare(strict_types=1);

namespace App\Models;

use App\ValueObjects\PayrollCutoff;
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
        'installment_sequence',
        'scheduled_deduction_date',
        'payroll_run_key',
        'payroll_coverage_type',
        'payroll_coverage_from',
        'payroll_coverage_to',
        'scheduled_amount',
        'normal_amount',
        'projected_additional_amount',
        'projected_total_amount',
        'carryover_before',
        'deducted_amount',
        'remaining_after',
        'status',
        'skip_reason',
        'due_date',
    ];

    protected $casts = [
        'employee_account_charge_id' => 'integer',
        'payroll_month' => 'integer',
        'payroll_year' => 'integer',
        'payroll_period' => 'integer',
        'installment_sequence' => 'integer',
        'scheduled_deduction_date' => 'date',
        'payroll_run_key' => 'string',
        'payroll_coverage_from' => 'date',
        'payroll_coverage_to' => 'date',
        'scheduled_amount' => 'float',
        'normal_amount' => 'float',
        'projected_additional_amount' => 'float',
        'projected_total_amount' => 'float',
        'carryover_before' => 'float',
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

    public function payrollCutoffLabel(): string
    {
        if ($this->payroll_coverage_type === 'weekly' && $this->payroll_period && (int) $this->payroll_period >= 4 && (int) $this->payroll_period <= 8) {
            $period = (int) $this->payroll_period - 3;
            return sprintf('%d%s Week', $period, match ($period) {
                1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th',
            });
        }

        if ($this->payroll_coverage_type === 'whole_month' && (int) $this->payroll_period === 3) {
            $month = \DateTimeImmutable::createFromFormat('!m', (string) $this->payroll_month)?->format('F') ?? (string) $this->payroll_month;
            return sprintf('%s %d — 15th & 30th of the Month', $month, $this->payroll_year);
        }

        if ($this->payroll_year && $this->payroll_month && in_array((int) $this->payroll_period, [1, 2], true)) {
            return str_replace('Cutoff', 'Cut-off', (new PayrollCutoff(
                (int) $this->payroll_year,
                (int) $this->payroll_month,
                (int) $this->payroll_period
            ))->label());
        }

        return optional($this->scheduled_deduction_date)->format('Y-m-d') ?? '';
    }

    public function displayInstallmentSequence(): ?int
    {
        if ($this->installment_sequence === null) {
            return null;
        }

        return $this->payroll_period !== null
            ? (int) $this->installment_sequence
            : (int) $this->installment_sequence + 1;
    }

    public function employeeStatusDisplay(): string
    {
        if ($this->status === self::STATUS_SKIPPED
            && in_array($this->skip_reason, ['minimum_take_home', 'blocked_by_higher_priority'], true)) {
            return 'Deferred — Minimum Take-Home';
        }

        return match ($this->status) {
            self::STATUS_PENDING => 'Scheduled',
            self::STATUS_DEDUCTED => 'Deducted',
            self::STATUS_PARTIAL => 'Partially Deducted',
            self::STATUS_REVERSED => 'Reversed',
            default => ucwords(str_replace('_', ' ', (string) $this->status)),
        };
    }
}
