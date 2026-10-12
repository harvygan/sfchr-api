<?php

declare(strict_types=1);

use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SOURCE_CHECK = 'pda_exactly_one_source_chk';

    public function up(): void
    {
        if (Schema::hasTable('employee_account_charges')
            && Schema::hasColumn('employee_account_charges', 'number_of_payments')) {
            Schema::table('employee_account_charges', function (Blueprint $table): void {
                $table->unsignedInteger('number_of_payments')->default(0)->change();
            });
        }

        if (Schema::hasTable('payroll_deduction_arrears') && Schema::hasTable('payroll_deduction_arrear_resolutions')) {
            DB::statement('ALTER TABLE payroll_deduction_arrears DROP CONSTRAINT '.self::SOURCE_CHECK);
            DB::statement(sprintf(
                "ALTER TABLE payroll_deduction_arrears ADD CONSTRAINT %s CHECK ("
                ."(source_type = 'retention' AND employee_retention_schedule_id IS NOT NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type IN ('cash_advance', 'company_loan') AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type = 'government_loan' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NOT NULL AND government_loan_schedule_id IS NOT NULL) OR "
                ."(source_type = 'general_charge' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND employee_account_charge_schedule_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL)"
                .')',
                self::SOURCE_CHECK,
            ));
        }

        $this->backfillApprovedCompanyLoans();
    }

    public function down(): void
    {
        if (Schema::hasTable('payroll_deduction_arrears')
            && DB::table('payroll_deduction_arrears')->where('source_type', 'company_loan')->exists()) {
            throw new RuntimeException('Company Loan payroll arrears exist; this migration cannot be rolled back safely.');
        }

        if (Schema::hasTable('payroll_deduction_arrears') && Schema::hasTable('payroll_deduction_arrear_resolutions')) {
            DB::statement('ALTER TABLE payroll_deduction_arrears DROP CONSTRAINT '.self::SOURCE_CHECK);
            DB::statement(sprintf(
                "ALTER TABLE payroll_deduction_arrears ADD CONSTRAINT %s CHECK ("
                ."(source_type = 'retention' AND employee_retention_schedule_id IS NOT NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type = 'cash_advance' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type = 'general_charge' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND employee_account_charge_schedule_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type = 'government_loan' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NOT NULL AND government_loan_schedule_id IS NOT NULL)"
                .')',
                self::SOURCE_CHECK,
            ));
        }

        if (Schema::hasTable('employee_account_charges')
            && Schema::hasColumn('employee_account_charges', 'number_of_payments')
            && ! DB::table('employee_account_charges')->where('number_of_payments', '>', 65535)->exists()) {
            Schema::table('employee_account_charges', function (Blueprint $table): void {
                $table->unsignedSmallInteger('number_of_payments')->default(0)->change();
            });
        }
    }

    private function backfillApprovedCompanyLoans(): void
    {
        foreach (['company_loan_requests', 'emloan', 'emloansched', 'employee_account_charges', 'employee_account_charge_schedules', 'employee_account_charge_deductions'] as $table) {
            if (! Schema::hasTable($table)) return;
        }

        $hasPayrelease = Schema::hasTable('payrelease');
        $hasPayreleaseFlag = $hasPayrelease && Schema::hasColumn('payrelease', 'payrel');
        $hasPayreleaseChargeRefs = $hasPayrelease
            && Schema::hasColumn('payrelease', 'employee_account_charge_id')
            && Schema::hasColumn('payrelease', 'employee_account_charge_schedule_id')
            && Schema::hasColumn('payrelease', 'charge_source_type');

        DB::table('company_loan_requests')
            ->where('status', 'approved')
            ->whereNotNull('emloan_id')
            ->orderBy('id')
            ->chunkById(100, function ($requests) use ($hasPayrelease, $hasPayreleaseFlag, $hasPayreleaseChargeRefs): void {
                foreach ($requests as $request) {
                    $existingCharge = DB::table('employee_account_charges')
                        ->where('source_type', 'company_loan')
                        ->where('source_id', (int) $request->id)
                        ->first();
                    if ($existingCharge) {
                        $hasSchedules = DB::table('employee_account_charge_schedules')
                            ->where('employee_account_charge_id', (int) $existingCharge->id)->exists();
                        $hasDeductions = DB::table('employee_account_charge_deductions')
                            ->where('employee_account_charge_id', (int) $existingCharge->id)->exists();
                        $hasHistory = Schema::hasTable('employee_account_charge_histories')
                            && DB::table('employee_account_charge_histories')
                                ->where('employee_account_charge_id', (int) $existingCharge->id)->exists();
                        if ($hasSchedules || $hasDeductions || $hasHistory) {
                            continue;
                        }

                        // A prior interrupted run may have inserted the charge
                        // before failing to finish its schedules. Remove only
                        // this empty shell so the idempotent backfill can retry.
                        DB::table('employee_account_charges')->where('id', (int) $existingCharge->id)->delete();
                    }

                    $loan = DB::table('emloan')->where('id', (int) $request->emloan_id)->first();
                    if (! $loan) continue;
                    $legacySchedules = DB::table('emloansched')->where('emloan', (int) $loan->id)
                        ->orderBy('lyr')->orderBy('lmnth')->orderBy('lperiod')->get();
                    if ($legacySchedules->isEmpty()) continue;

                    $coverageType = (string) ($request->coverage_type ?: 'cutoff');
                    $coverageType = $coverageType === 'weekly' ? 'weekly' : 'cutoff';
                    $normalized = [];
                    foreach ($legacySchedules as $schedule) {
                        $year = (int) $schedule->lyr;
                        $month = (int) $schedule->lmnth;
                        $period = (int) $schedule->lperiod;
                        $amount = round((float) ($schedule->base_amortization ?? $schedule->amortization ?? 0), 2);
                        if ($year < 1 || $month < 1 || $month > 12 || $amount <= 0) continue;
                        if ($coverageType === 'weekly' && $period >= 4 && $period <= 7) {
                            $normalized[] = ['year' => $year, 'month' => $month, 'period' => $period, 'amount' => $amount, 'coverage' => 'weekly'];
                        } elseif ($period === 1 || $period === 2) {
                            $normalized[] = ['year' => $year, 'month' => $month, 'period' => $period, 'amount' => $amount, 'coverage' => 'cutoff'];
                        } elseif ($period === 3 && $coverageType === 'cutoff') {
                            $first = round($amount / 2, 2);
                            $normalized[] = ['year' => $year, 'month' => $month, 'period' => 1, 'amount' => $first, 'coverage' => 'cutoff'];
                            $normalized[] = ['year' => $year, 'month' => $month, 'period' => 2, 'amount' => round($amount - $first, 2), 'coverage' => 'cutoff'];
                        }
                    }
                    if ($normalized === []) continue;

                    $periods = collect($normalized)
                        ->groupBy(fn (array $row): string => sprintf('%04d-%02d-%d', $row['year'], $row['month'], $row['period']))
                        ->map(function ($rows): array {
                            $row = $rows->first();
                            $row['amount'] = round((float) $rows->sum('amount'), 2);
                            return $row;
                        })
                        ->sortBy(fn (array $row): string => sprintf('%04d-%02d-%02d', $row['year'], $row['month'], $row['period']))
                        ->values();

                    $releaseRows = collect();
                    $allPayrollRows = collect();
                    if ($hasPayrelease) {
                        $allPayrollRows = DB::table('payrelease')->where('emid', (int) $loan->employee)
                            ->where('lnid', (int) $loan->id)->where('payid', (int) $loan->deduction)->where('paytype', 5)->get();
                        $releaseRows = $allPayrollRows
                            ->when($hasPayreleaseFlag, fn ($rows) => $rows->where('payrel', 1))
                            ->values();
                    }
                    $rowsByPeriod = $allPayrollRows->groupBy(function ($row): string {
                        $coverage = (string) ($row->payroll_coverage_type ?? 'cutoff');
                        $period = (int) $row->payprd;
                        if ($coverage === 'weekly' && $period >= 1 && $period <= 4) $period += 3;
                        return sprintf('%04d-%02d-%d', (int) $row->lyr, (int) $row->lmnth, $period);
                    });
                    $releasedByPeriod = $releaseRows->groupBy(function ($row): string {
                        $coverage = (string) ($row->payroll_coverage_type ?? 'cutoff');
                        $period = (int) $row->payprd;
                        if ($coverage === 'weekly' && $period >= 1 && $period <= 4) $period += 3;
                        return sprintf('%04d-%02d-%d', (int) $row->lyr, (int) $row->lmnth, $period);
                    });
                    $paidTotal = round((float) $releaseRows->sum('eeamt'), 2);
                    $approvedAmount = round((float) ($request->approved_amount ?? $loan->loanamt ?? 0), 2);
                    if ($approvedAmount <= 0) $approvedAmount = round((float) $loan->loanamt, 2);
                    if ($approvedAmount <= 0) continue;
                    $remaining = round(max(0, $approvedAmount - $paidTotal), 2);
                    $selectedPeriods = is_string($request->selected_periods ?? null)
                        ? json_decode((string) $request->selected_periods, true)
                        : ($request->selected_periods ?? []);
                    $frequency = $coverageType === 'weekly'
                        ? 'weekly'
                        : (count((array) $selectedPeriods) === 1 && (int) ($selectedPeriods[0] ?? 0) === 1
                            ? 'monthly_first_cutoff'
                            : (count((array) $selectedPeriods) === 1 && (int) ($selectedPeriods[0] ?? 0) === 2 ? 'monthly_month_end' : 'semi_monthly'));
                    $first = $periods->first();
                    $last = $periods->last();
                    $actorId = $request->approved_by_user_id ?? null;
                    $chargeId = DB::table('employee_account_charges')->insertGetId([
                        'employee_id' => (int) $loan->employee,
                        'source_type' => 'company_loan',
                        'source_id' => (int) $request->id,
                        'deduction_id' => (int) $loan->deduction,
                        'original_amount' => (float) ($request->requested_amount ?? $approvedAmount),
                        'approved_amount' => $approvedAmount,
                        'paid_amount' => $paidTotal,
                        'remaining_balance' => $remaining,
                        'deduction_per_payroll' => (float) $first['amount'],
                        'amortization_basis' => 'canonical_term',
                        'number_of_payments' => $periods->count(),
                        'successful_deduction_count' => $releasedByPeriod->count(),
                        'skipped_payroll_count' => 0,
                        'additional_recurring_deduction' => 0,
                        'carryover_amount' => 0,
                        'deduction_interval_days' => $frequency === 'weekly' ? 7 : 15,
                        'deduction_frequency' => $frequency,
                        'schedule_mode' => 'canonical_cutoff',
                        'start_month' => (int) $first['month'],
                        'start_year' => (int) $first['year'],
                        'start_pay_period' => $frequency === 'weekly' ? (int) $first['period'] - 3 : (int) $first['period'],
                        'end_month' => (int) $last['month'],
                        'end_year' => (int) $last['year'],
                        'end_pay_period' => $frequency === 'weekly' ? (int) $last['period'] - 3 : (int) $last['period'],
                        'status' => $remaining <= 0 ? 'fully_paid' : ($paidTotal > 0 ? 'active' : 'approved'),
                        'authorized_for_deduction' => (bool) ($request->authorized_for_deduction ?? true),
                        'authorized_at' => $request->authorized_at ?? null,
                        'authorized_by_user_id' => $request->authorized_by_user_id ?? null,
                        'approved_by_user_id' => $actorId,
                        'approved_at' => $request->approved_at ?? null,
                        'remarks' => $request->remarks ?? null,
                        'created_by' => $actorId,
                        'updated_by' => $actorId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $remainingSchedule = $approvedAmount;
                    $scheduleIds = [];
                    foreach ($periods as $index => $period) {
                        $key = sprintf('%04d-%02d-%d', $period['year'], $period['month'], $period['period']);
                        $paidRows = $releasedByPeriod->get($key, collect());
                        $payrollRows = $rowsByPeriod->get($key, collect());
                        $paid = round((float) $paidRows->sum('eeamt'), 2);
                        $scheduleAmount = round((float) $period['amount'], 2);
                        $remainingSchedule = round(max(0, $remainingSchedule - $scheduleAmount), 2);
                        $date = $period['coverage'] === 'weekly'
                            ? (new WeeklyPayrollPeriod($period['year'], $period['month'], $period['period'] - 3))->canonicalDate()
                            : (new PayrollCutoff($period['year'], $period['month'], $period['period']))->canonicalDate();
                        $status = $paid <= 0 ? 'pending' : ($paid < $scheduleAmount ? 'partial' : 'deducted');
                        $scheduleId = DB::table('employee_account_charge_schedules')->insertGetId([
                            'employee_account_charge_id' => $chargeId,
                            'payroll_month' => $period['month'],
                            'payroll_year' => $period['year'],
                            'payroll_period' => $period['period'],
                            'installment_sequence' => $index + 1,
                            'scheduled_deduction_date' => $date,
                            'payroll_coverage_type' => $period['coverage'],
                            'scheduled_amount' => $scheduleAmount,
                            'normal_amount' => $scheduleAmount,
                            'projected_additional_amount' => 0,
                            'projected_total_amount' => $scheduleAmount,
                            'carryover_before' => 0,
                            'deducted_amount' => $paid,
                            'remaining_after' => $remainingSchedule,
                            'status' => $status,
                            'due_date' => $date,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $scheduleIds[$key] = $scheduleId;

                        foreach ($payrollRows as $release) {
                            $isReleased = ! $hasPayreleaseFlag || (int) ($release->payrel ?? 0) === 1;
                            $amount = round((float) ($release->eeamt ?? 0), 2);
                            if ($isReleased && $amount > 0) {
                                $runKey = Schema::hasColumn('payrelease', 'payroll_run_key') ? ($release->payroll_run_key ?? null) : null;
                                $additional = round(max(0, $amount - min($amount, $scheduleAmount)), 2);
                                DB::table('employee_account_charge_deductions')->updateOrInsert([
                                    'employee_account_charge_id' => $chargeId,
                                    'payroll_month' => (int) $release->lmnth,
                                    'payroll_year' => (int) $release->lyr,
                                    'payroll_period' => $period['coverage'] === 'weekly' ? (int) $period['period'] - 3 : (int) $period['period'],
                                ], [
                                    'employee_account_charge_schedule_id' => $scheduleId,
                                    'employee_id' => (int) $loan->employee,
                                    'deduction_id' => (int) $loan->deduction,
                                    'amount' => $amount,
                                    'payrelease_emid' => (int) $loan->employee,
                                    'payrelease_payid' => (int) $loan->deduction,
                                    'payrelease_paytype' => 5,
                                    'payroll_run_key' => $runKey,
                                    'payroll_coverage_type' => $period['coverage'],
                                    'base_due_amount' => min($amount, $scheduleAmount),
                                    'additional_due_amount' => $additional,
                                    'carryover_amount' => 0,
                                    'attempted_amount' => $amount,
                                    'status' => 'posted',
                                    'posted_at' => now(),
                                    'created_by' => $actorId,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                            }
                            if ($hasPayreleaseChargeRefs && isset($release->id)) {
                                DB::table('payrelease')->where('id', (int) $release->id)->update([
                                    'employee_account_charge_id' => $chargeId,
                                    'employee_account_charge_schedule_id' => $scheduleId,
                                    'charge_source_type' => 'company_loan',
                                ]);
                            }
                        }
                    }
                }
            });
    }
};
