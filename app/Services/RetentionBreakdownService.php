<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSchedule;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionStopRequest;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\PayrollDeductionArrear;
use Illuminate\Support\Facades\Schema;

class RetentionBreakdownService
{
    public function __construct(
        private readonly RetentionScheduleCalculator $scheduleCalculator,
        private readonly EmployeeRetentionService $retentionService
    ) {
    }

    public function forEmployee(int $employeeId): array
    {
        $settings = $this->retentionService->activeSettings($employeeId);
        $scheduleRelations = [
            'retentionRequest.periodSelections',
            'periodSelections',
            'stopRequest',
            'schedules.arrears',
            'transactions',
        ];
        if (Schema::hasTable('employee_retention_withdrawal_requests')
            && Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id')) {
            $scheduleRelations[] = 'withdrawalRequests';
        }
        $scheduleSettings = EmployeeRetentionSetting::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', [
                EmployeeRetentionSetting::STATUS_ACTIVE,
                EmployeeRetentionSetting::STATUS_COMPLETED,
                EmployeeRetentionSetting::STATUS_STOPPED,
                EmployeeRetentionSetting::STATUS_ENDED,
                EmployeeRetentionSetting::STATUS_CANCELLED,
                EmployeeRetentionSetting::STATUS_INACTIVE,
            ])
            ->with($scheduleRelations)
            ->orderBy('id')
            ->get();
        $requests = EmployeeRetentionRequest::query()
            ->with(['periodSelections', 'approvedSetting.stopRequest', 'approvedSetting.periodSelections'])
            ->where('employee_id', $employeeId)
            ->orderByDesc('id')
            ->get();
        return [
            'summary' => $this->summary($employeeId, $settings),
            'authorizations' => $requests->map(fn ($request) => $this->authorizationRow($request))->values(),
            'projected' => $this->aggregateProjection($scheduleSettings),
        ];
    }

    public function forSetting(EmployeeRetentionSetting $setting): array
    {
        $setting->loadMissing(['retentionRequest.periodSelections', 'periodSelections', 'employee', 'stopRequest', 'schedules.arrears']);
        $request = $setting->retentionRequest;
        if ($request) $request->setRelation('approvedSetting', $setting);
        $transactions = $this->transactionsForSetting($setting);
        $withdrawals = EmployeeRetentionWithdrawalRequest::query()
            ->where('employee_id', $setting->employee_id)
            ->when(
                Schema::hasTable('employee_retention_withdrawal_requests')
                    && Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id'),
                fn ($query) => $query->where('retention_setting_id', (int) $setting->id)
            )
            ->latest('id')
            ->get();
        $authorized = $request?->deduction_method === EmployeeRetentionRequest::TYPE_PERCENTAGE
            ? null
            : round((float) ($request?->total_amount ?? 0), 2);
        $contributed = round((float) $transactions->sum('amount'), 2);
        $successful = $this->effectivePayrollDeductions($transactions)->count();
        $projection = $this->reconcileProjection($setting, $request, $transactions);
        return [
            'authorization' => $this->authorizationRow($request),
            'progress' => [
                'authorized_amount' => $authorized,
                'total_contributed' => $contributed,
                'remaining_authorized' => $authorized === null ? null : max(0, round($authorized - $contributed, 2)),
                'successful_deductions' => $successful,
                'last_successful_deduction' => optional($this->effectivePayrollDeductions($transactions)->sortByDesc('id')->first()?->created_at)->format('Y-m-d H:i:s'),
                'employee_available_balance' => $this->retentionService->currentBalance((int) $setting->employee_id),
            ],
            'projected' => $projection,
            'actual' => $transactions->map(fn ($transaction) => [
                'id' => (int) $transaction->id, 'date' => optional($transaction->created_at)->format('Y-m-d H:i:s'),
                'amount' => (float) $transaction->amount, 'type' => $transaction->transaction_type,
                'running_balance' => (float) $transaction->running_balance, 'payroll_run_key' => $transaction->payroll_run_key,
                'payroll_month' => $transaction->payroll_month ? (int) $transaction->payroll_month : null,
                'payroll_year' => $transaction->payroll_year ? (int) $transaction->payroll_year : null,
                'payroll_period' => $transaction->payroll_period ? (int) $transaction->payroll_period : null,
                'coverage_type' => $transaction->payroll_coverage_type,
                'coverage_from' => optional($transaction->payroll_coverage_from)->format('Y-m-d'),
                'coverage_to' => optional($transaction->payroll_coverage_to)->format('Y-m-d'), 'reference_no' => $transaction->reference_no,
            ])->values(),
            'withdrawals' => $withdrawals->map(fn ($withdrawal) => ['id'=>(int)$withdrawal->id,'amount'=>(float)$withdrawal->requested_amount,'status'=>$withdrawal->status,'created_at'=>optional($withdrawal->created_at)->format('Y-m-d H:i:s')])->values(),
            'history' => $request?->histories()->with('actorUser')->get()->map(fn ($history) => ['date'=>optional($history->created_at)->format('Y-m-d H:i:s'),'stage'=>$history->action,'description'=>$history->description,'actor'=>$history->actorUser?->fullname])->values() ?? collect(),
        ];
    }

    public function forRequest(EmployeeRetentionRequest $request): array
    {
        $request->loadMissing([
            'periodSelections',
            'approvedSetting.stopRequest',
            'approvedSetting.periodSelections',
            'histories.actorUser',
        ]);

        if ($request->approvedSetting) {
            return $this->forSetting($request->approvedSetting);
        }

        $authorized = $request->deduction_method === EmployeeRetentionRequest::TYPE_PERCENTAGE
            ? null
            : round((float) ($request->total_amount ?? 0), 2);

        return [
            'authorization' => $this->authorizationRow($request),
            'progress' => [
                'authorized_amount' => $authorized,
                'total_contributed' => 0.0,
                'remaining_authorized' => $authorized,
                'successful_deductions' => 0,
                'last_successful_deduction' => null,
                'employee_available_balance' => $this->retentionService->currentBalance((int) $request->employee_id),
            ],
            'projected' => [],
            'actual' => [],
            'withdrawals' => collect(),
            'history' => $request->histories->map(fn ($history) => [
                'date' => optional($history->created_at)->format('Y-m-d H:i:s'),
                'stage' => $history->action,
                'description' => $history->description,
                'actor' => $history->actorUser?->fullname,
            ])->values(),
        ];
    }

    private function summary(int $employeeId, $settings): array
    {
        $eligible = $this->eligibleSettings($settings);
        $configured = $this->configuredTotals($eligible);

        return [
            'available_balance' => $this->retentionService->currentBalance($employeeId),
            'configured_15th_amount' => $configured['configured_15th_amount'],
            'configured_month_end_amount' => $configured['configured_month_end_amount'],
            // Compatibility aliases for older consumers; these are configured totals,
            // not next-cutoff predictions.
            'expected_15th' => $configured['configured_15th_amount'],
            'expected_month_end' => $configured['configured_month_end_amount'],
            'active_authorizations' => $eligible->count(),
            'pending_requests' => EmployeeRetentionRequest::where('employee_id', $employeeId)->where('status', EmployeeRetentionRequest::STATUS_PENDING)->count(),
            'total_withdrawn' => abs((float) EmployeeRetentionTransaction::where('employee_id', $employeeId)->where('transaction_type', EmployeeRetentionTransaction::TYPE_WITHDRAWAL)->sum('amount')),
        ];
    }

    private function authorizationRow(?EmployeeRetentionRequest $request): array
    {
        $setting = $request?->approvedSetting;
        $transactions = $setting ? $this->transactionsForSetting($setting) : collect();
        $percentage = $request?->deduction_method === EmployeeRetentionRequest::TYPE_PERCENTAGE;
        $authorized = $percentage ? null : (float) ($request?->total_amount ?? 0);
        $contributed = (float) $transactions->sum('amount');
        $coverageType = (string) ($request?->payroll_coverage_type ?: ($request?->deduction_frequency === RetentionScheduleCalculator::FREQUENCY_WEEKLY ? 'weekly' : 'cutoff'));
        $selections = $setting && $setting->relationLoaded('periodSelections') && $setting->periodSelections->isNotEmpty()
            ? $setting->periodSelections
            : ($request && $request->relationLoaded('periodSelections') ? $request->periodSelections : collect());
        $selectedLabels = $this->scheduleCalculator->selectedPeriodLabels(
            $selections,
            $coverageType,
            $request?->deduction_frequency
        );
        $selectedDisplay = $coverageType === 'weekly'
            ? implode(', ', $selectedLabels)
            : ($coverageType === 'whole_month'
                ? '15th & 30th of the Month'
                : (count($selectedLabels) > 1 ? '15th & 30th of the Month' : ($selectedLabels[0] ?? '')));
        $start = $request?->start_year && $request?->start_month && $request?->start_pay_period
            ? $this->scheduleCalculator->periodLabel(
                (int) $request->start_year,
                (int) $request->start_month,
                (int) $request->start_pay_period,
                $coverageType
            )
            : optional($request?->deduction_start_date)->format('Y-m-d');

        $status = $setting?->status ?? $request?->status;
        if ($setting && $this->retentionService->isExplicitlyEnded($setting)) {
            $status = EmployeeRetentionSetting::STATUS_ENDED;
        }

        return [
            'id' => (int) ($request?->id ?? 0),
            'setting_id' => (int) ($setting?->id ?? 0),
            'reference_no' => $request?->reference_no,
            'request_origin' => $request?->request_origin,
            'employee_id' => (int) ($request?->employee_id ?? 0),
            'employee_name' => $request?->employee_name_snapshot ?: $request?->employee?->full_name,
            'authorized_amount' => $authorized,
            'deduction_amount' => (float) ($request?->deduction_amount ?? 0),
            'deduction_percentage' => $request?->deduction_percentage,
            'deduction_method' => $request?->deduction_method,
            'deduction_frequency' => $request?->deduction_frequency,
            'deduction_frequency_label' => $this->scheduleCalculator->label($request?->deduction_frequency),
            'coverage_type' => $coverageType,
            'coverage_label' => $this->scheduleCalculator->coverageLabel($coverageType),
            'selected_period_labels' => $selectedLabels,
            'deduction_weeks' => $coverageType === 'weekly' ? $selectedDisplay : '',
            'deduction_period_label' => $coverageType === 'weekly' ? '' : $selectedDisplay,
            'deduction_start_date' => $start,
            'start_period_mode' => $request?->start_period_mode ?: 'automatic',
            'total_contributed' => round($contributed, 2),
            'remaining_authorized' => $authorized === null ? null : max(0, round($authorized - $contributed, 2)),
            'status' => $status,
            'operations_manager' => $request?->operations_manager_snapshot,
            'operations_manager_status' => $request?->operations_manager_status,
            'stop_status' => $setting?->stopRequest?->status,
        ];
    }

    private function remainingInstallment(EmployeeRetentionSetting $setting): float
    {
        $request = $setting->retentionRequest;
        $remaining = (float) ($request?->total_amount ?? 0) - (float) $this->transactionsForSetting($setting)->sum('amount');
        return max(0, min((float) $setting->deduction_amount, $remaining));
    }

    private function aggregateProjection($settings): array
    {
        $rows = [];
        foreach ($this->eligibleSettings($settings) as $setting) {
            foreach ($this->reconcileProjection($setting, $setting->retentionRequest, $this->transactionsForSetting($setting)) as $row) {
                $key = $row['scheduled_date'] . '|' . $row['payroll_cutoff'];
                $rows[$key] ??= [
                    'payroll_date' => $row['scheduled_date'],
                    'cutoff_label' => $row['payroll_cutoff'],
                    'semi_monthly_amount' => 0.0,
                    'monthly_amount' => 0.0,
                    'projected_total' => 0.0,
                    'authorization_count' => 0,
                    'semi_monthly_percentage_rates' => [],
                    'monthly_percentage_rates' => [],
                    'percentage_rates' => [],
                    'deferred_amount' => 0.0,
                    'status' => 'posted',
                ];
                $frequency = $this->scheduleCalculator->normalize($setting->deduction_frequency);
                $amountKey = $frequency === RetentionScheduleCalculator::FREQUENCY_MONTHLY_MONTH_END
                    ? 'monthly_amount'
                    : 'semi_monthly_amount';
                if ($row['deduction_method'] === EmployeeRetentionRequest::TYPE_PERCENTAGE) {
                    $rows[$key][$amountKey.'_percentage_rates'][] = (float) $row['deduction_percentage'];
                    $rows[$key]['percentage_rates'][] = (float) $row['deduction_percentage'];
                    $knownAmount = $row['actual_amount'] ?? (($row['deferred_amount'] ?? 0) > 0 ? $row['deferred_amount'] : null);
                    if ($knownAmount !== null) {
                        $rows[$key][$amountKey] = round($rows[$key][$amountKey] + (float) $knownAmount, 2);
                        $rows[$key]['projected_total'] = round($rows[$key]['projected_total'] + (float) $knownAmount, 2);
                    }
                } else {
                    $rows[$key][$amountKey] = round($rows[$key][$amountKey] + (float) $row['amount'], 2);
                    $rows[$key]['projected_total'] = round($rows[$key]['projected_total'] + (float) $row['amount'], 2);
                }
                $rows[$key]['authorization_count']++;
                $rows[$key]['deferred_amount'] = round(
                    $rows[$key]['deferred_amount'] + (float) ($row['deferred_amount'] ?? 0),
                    2
                );
                if ($row['status'] === 'deferred_minimum_take_home') {
                    $rows[$key]['status'] = 'deferred_minimum_take_home';
                } elseif ($row['status'] !== 'posted' && $rows[$key]['status'] !== 'deferred_minimum_take_home') {
                    $rows[$key]['status'] = in_array($row['status'], ['stopped', 'reversed'], true)
                        ? $row['status']
                        : 'projected';
                }
            }
        }

        return collect($rows)->map(function (array $row): array {
            foreach (['semi_monthly', 'monthly', ''] as $prefix) {
                $key = $prefix === '' ? 'percentage_rates' : $prefix.'_percentage_rates';
                $rates = array_values(array_unique($row[$key]));
                $displayKey = $prefix === '' ? 'percentage_display' : $prefix.'_percentage_display';
                $row[$displayKey] = $rates === []
                    ? ''
                    : implode(' + ', array_map(fn (float $rate): string => rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.').'%', $rates)).' of Gross Income';
                unset($row[$key]);
            }

            $row['status_display'] = match ($row['status']) {
                'posted' => 'Deducted',
                'deferred_minimum_take_home' => 'Deferred — Minimum Take-Home',
                'reversed' => 'Reversed',
                'cancelled' => 'Cancelled',
                'stopped' => 'Stopped',
                default => 'Scheduled',
            };

            return $row;
        })->values()->all();
    }

    private function eligibleSettings($settings)
    {
        return $settings->filter(fn (EmployeeRetentionSetting $setting) => $setting->relationLoaded('schedules')
            ? $setting->schedules->whereIn('status', ['pending', 'reversed', 'deducted'])->isNotEmpty()
            : $setting->schedules()->whereIn('status', ['pending', 'reversed', 'deducted'])->exists());
    }

    private function configuredTotals($settings): array
    {
        $fixed = $settings->filter(fn ($setting) => ($setting->deduction_method ?: $setting->deduction_type) === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT);
        $configured15th = $fixed
            ->filter(fn ($setting) => in_array($this->scheduleCalculator->normalize($setting->deduction_frequency), [RetentionScheduleCalculator::FREQUENCY_SEMI_MONTHLY, RetentionScheduleCalculator::FREQUENCY_MONTHLY_FIRST_CUTOFF], true))
            ->sum(fn ($setting) => $this->remainingInstallment($setting));

        return [
            'configured_15th_amount' => round((float) $configured15th, 2),
            'configured_month_end_amount' => round((float) $fixed->filter(fn ($setting) => in_array($this->scheduleCalculator->normalize($setting->deduction_frequency), [RetentionScheduleCalculator::FREQUENCY_SEMI_MONTHLY, RetentionScheduleCalculator::FREQUENCY_MONTHLY_MONTH_END], true))->sum(fn ($setting) => $this->remainingInstallment($setting)), 2),
        ];
    }

    private function transactionsForSetting(EmployeeRetentionSetting $setting)
    {
        return $setting->relationLoaded('transactions')
            ? $setting->getRelation('transactions')
            : EmployeeRetentionTransaction::query()->where('retention_setting_id', $setting->id)->orderByDesc('id')->get();
    }

    private function reconcileProjection(EmployeeRetentionSetting $setting, ?EmployeeRetentionRequest $request, $transactions): array
    {
        $setting->loadMissing('schedules.arrears');
        $rows = $this->scheduleCalculator->projected($setting, $request);
        $posted = $this->effectivePayrollDeductions($transactions);
        $schedules = $setting->schedules->keyBy(fn (EmployeeRetentionSchedule $schedule): int => (int) $schedule->id);
        foreach ($rows as &$row) {
            $postedTransaction = $posted->first(fn ($transaction) =>
                ($row['schedule_id'] !== null && (int) $transaction->employee_retention_schedule_id === $row['schedule_id'])
                || (
                    (int) $transaction->payroll_year === $row['year']
                    && (int) $transaction->payroll_month === $row['month']
                    && (int) $transaction->payroll_period === $row['cutoff']
                )
            );
            $schedule = $row['schedule_id'] === null ? null : $schedules->get($row['schedule_id']);
            $openArrears = $schedule?->arrears
                ?->where('source_type', PayrollDeductionArrear::SOURCE_RETENTION)
                ->where('status', PayrollDeductionArrear::STATUS_OPEN)
                ?? collect();
            $deferredAmount = round((float) $openArrears->sum('remaining_amount'), 2);
            $storedStatus = (string) $row['status'];
            $row['actual_amount'] = $postedTransaction ? (float) $postedTransaction->amount : null;
            $row['deferred_amount'] = $deferredAmount;
            $row['arrears_reason'] = $openArrears->pluck('reason_code')->filter()->unique()->values()->all();
            $row['status'] = $postedTransaction
                ? 'posted'
                : ($deferredAmount > 0
                    ? 'deferred_minimum_take_home'
                    : match ($storedStatus) {
                    EmployeeRetentionSchedule::STATUS_REVERSED => 'reversed',
                    EmployeeRetentionSchedule::STATUS_CANCELLED => 'cancelled',
                    default => 'projected',
                });
            $row['status_display'] = match ($row['status']) {
                'posted' => 'Deducted',
                'deferred_minimum_take_home' => 'Deferred — Minimum Take-Home',
                'reversed' => 'Reversed',
                'cancelled' => 'Cancelled',
                'stopped' => 'Stopped',
                default => 'Scheduled',
            };
        }
        return $rows;
    }

    private function effectivePayrollDeductions($transactions)
    {
        $reversedIds = $transactions
            ->where('transaction_type', EmployeeRetentionTransaction::TYPE_REVERSAL)
            ->pluck('reference_no')
            ->map(fn ($reference) => preg_match('/^reversal:(\d+)$/', (string) $reference, $matches) ? (int) $matches[1] : 0)
            ->filter()
            ->all();

        return $transactions
            ->where('transaction_type', EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION)
            ->reject(fn ($transaction) => in_array((int) $transaction->id, $reversedIds, true));
    }
}
