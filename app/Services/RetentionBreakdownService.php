<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionStopRequest;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionWithdrawalRequest;
use Carbon\Carbon;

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
        $requests = EmployeeRetentionRequest::query()->with('approvedSetting.stopRequest')->where('employee_id', $employeeId)->orderByDesc('id')->get();
        return [
            'summary' => $this->summary($employeeId, $settings),
            'authorizations' => $requests->map(fn ($request) => $this->authorizationRow($request))->values(),
            'projected' => $this->aggregateProjection($settings),
        ];
    }

    public function forSetting(EmployeeRetentionSetting $setting): array
    {
        $setting->loadMissing(['retentionRequest', 'employee', 'stopRequest']);
        $request = $setting->retentionRequest;
        if ($request) $request->setRelation('approvedSetting', $setting);
        $transactions = $this->transactionsForSetting($setting);
        $withdrawals = EmployeeRetentionWithdrawalRequest::query()->where('employee_id', $setting->employee_id)->latest('id')->get();
        $authorized = round((float) ($request?->total_amount ?? 0), 2);
        $contributed = round((float) $transactions->sum('amount'), 2);
        $successful = $transactions->where('transaction_type', EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION)->count();
        $projection = $this->reconcileProjection($setting, $request, $transactions);
        return [
            'authorization' => $this->authorizationRow($request),
            'progress' => [
                'authorized_amount' => $authorized,
                'total_contributed' => $contributed,
                'remaining_authorized' => max(0, round($authorized - $contributed, 2)),
                'successful_deductions' => $successful,
                'last_successful_deduction' => optional($transactions->firstWhere('transaction_type', EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION)?->created_at)->format('Y-m-d H:i:s'),
                'employee_available_balance' => $this->retentionService->currentBalance((int) $setting->employee_id),
            ],
            'projected' => $projection,
            'actual' => $transactions->map(fn ($transaction) => [
                'id' => (int) $transaction->id, 'date' => optional($transaction->created_at)->format('Y-m-d H:i:s'),
                'amount' => (float) $transaction->amount, 'type' => $transaction->transaction_type,
                'running_balance' => (float) $transaction->running_balance, 'payroll_run_key' => $transaction->payroll_run_key,
                'coverage_from' => optional($transaction->payroll_coverage_from)->format('Y-m-d'),
                'coverage_to' => optional($transaction->payroll_coverage_to)->format('Y-m-d'), 'reference_no' => $transaction->reference_no,
            ])->values(),
            'withdrawals' => $withdrawals->map(fn ($withdrawal) => ['id'=>(int)$withdrawal->id,'amount'=>(float)$withdrawal->requested_amount,'status'=>$withdrawal->status,'created_at'=>optional($withdrawal->created_at)->format('Y-m-d H:i:s')])->values(),
            'history' => $request?->histories()->with('actorUser')->get()->map(fn ($history) => ['date'=>optional($history->created_at)->format('Y-m-d H:i:s'),'stage'=>$history->action,'description'=>$history->description,'actor'=>$history->actorUser?->fullname])->values() ?? collect(),
        ];
    }

    public function forRequest(EmployeeRetentionRequest $request): array
    {
        return $request->approvedSetting ? $this->forSetting($request->approvedSetting) : ['authorization'=>$this->authorizationRow($request),'projected'=>[],'actual'=>[],'history'=>[]];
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
        $authorized = (float)($request?->total_amount ?? 0); $contributed = (float)$transactions->sum('amount');
        return ['id'=>(int)($request?->id ?? 0),'setting_id'=>(int)($setting?->id ?? 0),'reference_no'=>$request?->reference_no,'request_origin'=>$request?->request_origin,'employee_id'=>(int)($request?->employee_id ?? 0),'authorized_amount'=>$authorized,'deduction_amount'=>(float)($request?->deduction_amount ?? 0),'deduction_frequency'=>$request?->deduction_frequency,'deduction_frequency_label'=>$this->scheduleCalculator->label($request?->deduction_frequency),'deduction_start_date'=>optional($request?->deduction_start_date)->format('Y-m-d'),'total_contributed'=>round($contributed,2),'remaining_authorized'=>max(0,round($authorized-$contributed,2)),'status'=>$setting?->status ?? $request?->status,'operations_manager'=>$request?->operations_manager_snapshot,'operations_manager_status'=>$request?->operations_manager_status,'stop_status'=>$setting?->stopRequest?->status];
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
                    'status' => 'posted',
                ];
                $frequency = $this->scheduleCalculator->normalize($setting->deduction_frequency);
                $amountKey = $frequency === RetentionScheduleCalculator::FREQUENCY_MONTHLY_MONTH_END
                    ? 'monthly_amount'
                    : 'semi_monthly_amount';
                $rows[$key][$amountKey] = round($rows[$key][$amountKey] + (float) $row['amount'], 2);
                $rows[$key]['projected_total'] = round($rows[$key]['projected_total'] + (float) $row['amount'], 2);
                $rows[$key]['authorization_count']++;
                if ($row['status'] !== 'posted') {
                    $rows[$key]['status'] = $row['status'] === 'stopped' ? 'stopped' : 'projected';
                }
            }
        }

        return array_values($rows);
    }

    private function eligibleSettings($settings)
    {
        return $settings->filter(fn (EmployeeRetentionSetting $setting) => $this->remainingInstallment($setting) > 0);
    }

    private function configuredTotals($settings): array
    {
        $configured15th = $settings
            ->filter(fn ($setting) => $this->scheduleCalculator->normalize($setting->deduction_frequency) === RetentionScheduleCalculator::FREQUENCY_SEMI_MONTHLY)
            ->sum(fn ($setting) => $this->remainingInstallment($setting));

        return [
            'configured_15th_amount' => round((float) $configured15th, 2),
            'configured_month_end_amount' => round((float) $settings->sum(fn ($setting) => $this->remainingInstallment($setting)), 2),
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
        $rows=$this->scheduleCalculator->projected($setting,$request); $posted=$transactions->where('transaction_type',EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION); $stoppedAt=$setting->stopped_at;
        foreach($rows as &$row){$date=Carbon::parse($row['scheduled_date']); $period=$row['payroll_cutoff']==='15th Payroll'?1:2; $isPosted=$posted->contains(fn($transaction)=>(int)$transaction->payroll_year===$date->year&&(int)$transaction->payroll_month===$date->month&&(int)$transaction->payroll_period===$period); $row['status']=$isPosted?'posted':($stoppedAt&&$date->gt($stoppedAt)?'stopped':'projected');}
        return $rows;
    }
}
