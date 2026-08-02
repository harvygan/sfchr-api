<?php

declare(strict_types=1);

use App\Services\CashAdvanceScheduleCalculator;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('employee_account_charges', 'deduction_frequency')) {
            Schema::table('employee_account_charges', function (Blueprint $table): void {
                $table->string('deduction_frequency', 30)->nullable()->after('deduction_interval_days');
            });
        }

        if (!$this->indexExists('employee_account_charges', 'eac_deduction_frequency_idx')) {
            Schema::table('employee_account_charges', function (Blueprint $table): void {
                $table->index('deduction_frequency', 'eac_deduction_frequency_idx');
            });
        }

        DB::table('employee_account_charges')
            ->where('source_type', 'cash_advance')
            ->whereNull('deduction_frequency')
            ->where('deduction_interval_days', 15)
            ->update(['deduction_frequency' => CashAdvanceScheduleCalculator::FREQUENCY_SEMI_MONTHLY]);

        DB::table('employee_account_charges')
            ->where('source_type', 'cash_advance')
            ->whereNull('deduction_frequency')
            ->where('deduction_interval_days', 30)
            ->update(['deduction_frequency' => CashAdvanceScheduleCalculator::FREQUENCY_MONTHLY_MONTH_END]);

        $calculator = new CashAdvanceScheduleCalculator();
        DB::table('employee_account_charges')
            ->where('source_type', 'cash_advance')
            ->whereIn('deduction_frequency', [
                CashAdvanceScheduleCalculator::FREQUENCY_SEMI_MONTHLY,
                CashAdvanceScheduleCalculator::FREQUENCY_MONTHLY_MONTH_END,
            ])
            ->whereNotNull('start_deduction_date')
            ->orderBy('id')
            ->get()
            ->each(fn (object $charge) => $this->repairFutureProjection($charge, $calculator));
    }

    public function down(): void
    {
        if ($this->indexExists('employee_account_charges', 'eac_deduction_frequency_idx')) {
            Schema::table('employee_account_charges', function (Blueprint $table): void {
                $table->dropIndex('eac_deduction_frequency_idx');
            });
        }

        if (Schema::hasColumn('employee_account_charges', 'deduction_frequency')) {
            Schema::table('employee_account_charges', function (Blueprint $table): void {
                $table->dropColumn('deduction_frequency');
            });
        }
    }

    private function repairFutureProjection(object $charge, CashAdvanceScheduleCalculator $calculator): void
    {
        $preserved = DB::table('employee_account_charge_schedules')
            ->where('employee_account_charge_id', $charge->id)
            ->where(function ($query): void {
                $query->where('status', '!=', 'pending')->orWhereNotNull('payroll_run_key');
            })
            ->orderBy('installment_sequence')
            ->get();

        $pending = DB::table('employee_account_charge_schedules')
            ->where('employee_account_charge_id', $charge->id)
            ->where('status', 'pending')
            ->whereNull('payroll_run_key')
            ->orderBy('installment_sequence')
            ->orderBy('id')
            ->get();

        $lastPreservedDate = $preserved
            ->pluck('scheduled_deduction_date')
            ->filter()
            ->map(fn ($date) => Carbon::parse($date))
            ->sort()
            ->last();

        $dateCursor = $lastPreservedDate ?: Carbon::parse($charge->start_deduction_date)->subDay();
        $remaining = round((float) $charge->remaining_balance, 2);
        $base = round((float) $charge->deduction_per_payroll, 2);
        $additional = round((float) ($charge->additional_recurring_deduction ?? 0), 2);
        $effectiveDate = $charge->additional_deduction_effective_date
            ? Carbon::parse($charge->additional_deduction_effective_date)
            : null;
        $sequence = (int) ($preserved->max('installment_sequence') ?? -1) + 1;
        $pendingIndex = 0;

        while ($remaining > 0) {
            $dateCursor = $calculator->nextPayrollDate($dateCursor, (string) $charge->deduction_frequency);
            $basePart = round(min($base, $remaining), 2);
            $additionalPart = $effectiveDate && $dateCursor->gte($effectiveDate)
                ? round(min($additional, max(0, $remaining - $basePart)), 2)
                : 0.0;
            $total = round(min($remaining, $basePart + $additionalPart), 2);
            if ($total <= 0) break;
            $remaining = round($remaining - $total, 2);

            $values = [
                'installment_sequence' => $sequence,
                'scheduled_deduction_date' => $dateCursor->toDateString(),
                'payroll_month' => $dateCursor->month,
                'payroll_year' => $dateCursor->year,
                'payroll_period' => null,
                'scheduled_amount' => $basePart,
                'normal_amount' => $basePart,
                'projected_additional_amount' => $additionalPart,
                'projected_total_amount' => $total,
                'remaining_after' => $remaining,
                'due_date' => $dateCursor->toDateString(),
            ];

            $row = $pending->get($pendingIndex++);
            if ($row) {
                DB::table('employee_account_charge_schedules')->where('id', $row->id)->update($values);
            } else {
                DB::table('employee_account_charge_schedules')->insert(array_merge($values, [
                    'employee_account_charge_id' => $charge->id,
                    'deducted_amount' => 0,
                    'carryover_before' => 0,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
            }
            $sequence++;
        }

        if ($pendingIndex < $pending->count()) {
            DB::table('employee_account_charge_schedules')
                ->whereIn('id', $pending->slice($pendingIndex)->pluck('id')->all())
                ->delete();
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};
