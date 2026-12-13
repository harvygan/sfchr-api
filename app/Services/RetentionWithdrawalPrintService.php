<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\EmployeeRetentionSetting;
use App\Models\RetentionWithdrawalPrintSetting;
use App\Support\DisplayHumanName;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class RetentionWithdrawalPrintService
{
    public function __construct(
        private readonly RetentionScheduleCalculator $scheduleCalculator,
        private readonly EmployeeRetentionService $retentionService
    )
    {
    }

    public function settings(): RetentionWithdrawalPrintSetting
    {
        return RetentionWithdrawalPrintSetting::query()->orderBy('id')->first()
            ?? (new RetentionWithdrawalPrintSetting())->forceFill($this->defaultSettings());
    }

    public function settingsForPdfDownload(): RetentionWithdrawalPrintSetting
    {
        return RetentionWithdrawalPrintSetting::query()->orderBy('id')->first()
            ?? (new RetentionWithdrawalPrintSetting())->forceFill($this->defaultSettings());
    }

    public function saveSettings(array $data, ?int $actorUserId = null): RetentionWithdrawalPrintSetting
    {
        $actorUserId ??= Auth::id();
        $settings = $this->settings();
        $settings->fill([
            'company_name' => filled($data['company_name'] ?? null) ? trim((string) $data['company_name']) : null,
            'company_address' => filled($data['company_address'] ?? null) ? trim((string) $data['company_address']) : null,
            'company_contact' => filled($data['company_contact'] ?? null) ? trim((string) $data['company_contact']) : null,
            'company_email' => filled($data['company_email'] ?? null) ? trim((string) $data['company_email']) : null,
            'show_logo' => (bool) ($data['show_logo'] ?? false),
            'auto_print' => (bool) ($data['auto_print'] ?? false),
            'footer_notes' => filled($data['footer_notes'] ?? null) ? trim((string) $data['footer_notes']) : null,
            'updated_by' => $actorUserId,
        ]);
        $settings->created_by ??= $actorUserId;
        $settings->save();

        return $settings->fresh();
    }

    public function buildPrintablePayload(EmployeeRetentionWithdrawalRequest $withdrawal, ?RetentionWithdrawalPrintSetting $settings = null): array
    {
        $relations = [
            'employee.position',
            'branchAtFiling.branding',
            'operationsManager.position',
            'departmentApprover.position',
            'operationsManagerActionUser.employee.position',
            'approver',
        ];
        $hasSourceColumn = Schema::hasTable('employee_retention_withdrawal_requests')
            && Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id');
        if ($hasSourceColumn) {
            $relations[] = 'retentionSetting.retentionRequest.periodSelections';
            $relations[] = 'retentionSetting.periodSelections';
            $relations[] = 'retentionSetting.schedules';
        }
        $withdrawal->loadMissing($relations);

        $settings ??= $this->settings();
        $branchAtFiling = $withdrawal->branchAtFiling;
        $brandingService = app(BranchBrandingService::class);
        $branding = $branchAtFiling
            ? $brandingService->resolveForBranch($branchAtFiling)
            : $brandingService->resolveForBranchId(null);
        $nameFormatter = app(DisplayHumanName::class);
        $retentionSetting = $hasSourceColumn ? $withdrawal->retentionSetting : null;
        $retentionRequest = $retentionSetting?->retentionRequest;
        $coverageType = (string) ($retentionRequest?->payroll_coverage_type
            ?: ($retentionSetting?->payroll_coverage_type
                ?: ($retentionSetting?->deduction_frequency === 'weekly' ? 'weekly' : 'cutoff')));
        $periodSelections = $retentionSetting?->periodSelections?->isNotEmpty()
            ? $retentionSetting->periodSelections
            : ($retentionRequest?->periodSelections ?? collect());
        $selectedPeriods = $this->scheduleCalculator->selectedPeriodLabels(
            $periodSelections,
            $coverageType,
            $retentionSetting?->deduction_frequency
        );
        $schedules = $retentionSetting?->schedules?->sortBy('installment_sequence')->values() ?? collect();
        $firstSchedule = $schedules->first();
        $lastSchedule = $schedules->last();
        $durationEndSchedule = $lastSchedule;
        if ($retentionSetting && $withdrawal->withdrawal_type === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION) {
            $durationEndSchedule = $this->retentionService->scheduleForEffectiveEndDate(
                $retentionSetting,
                optional($withdrawal->effective_retention_end_date)->toDateString(),
                $schedules,
                $coverageType
            ) ?: $lastSchedule;
        } elseif ($retentionSetting && $withdrawal->withdrawal_type === EmployeeRetentionWithdrawalRequest::TYPE_BALANCE_ONLY) {
            $durationEndSchedule = $this->retentionService->effectiveEndSchedule($retentionSetting);
            if (!$durationEndSchedule && $retentionSetting->status === EmployeeRetentionSetting::STATUS_STOPPED) {
                $durationEndSchedule = $schedules->where('status', 'deducted')->last();
            }
            if (!$durationEndSchedule && $retentionSetting->status === EmployeeRetentionSetting::STATUS_COMPLETED) {
                // Natural completion has no explicit end boundary. Use the
                // final actual canonical schedule, not a fabricated future
                // end date or a planned end snapshot.
                $durationEndSchedule = $schedules->where('status', 'deducted')->last() ?: $lastSchedule;
            }
            $durationEndSchedule ??= $lastSchedule;
        }
        $deductionStart = $firstSchedule
            ? $this->schedulePeriodLabel($firstSchedule, $coverageType)
            : $this->cutoffText($withdrawal->snapshot_start_year, $withdrawal->snapshot_start_month, $withdrawal->snapshot_start_pay_period, $withdrawal->snapshot_deduction_start_date, $coverageType);
        $deductionEnd = $durationEndSchedule
            ? $this->schedulePeriodLabel($durationEndSchedule, $coverageType)
            : $this->cutoffText($withdrawal->snapshot_end_year, $withdrawal->snapshot_end_month, $withdrawal->snapshot_end_pay_period, $withdrawal->snapshot_deduction_end_date, $coverageType);
        $deductionMethod = $retentionSetting?->deduction_method ?: $retentionSetting?->deduction_type;
        $deductionLabel = $deductionMethod === \App\Models\EmployeeRetentionRequest::TYPE_PERCENTAGE
            ? number_format((float) $retentionSetting?->deduction_percentage, 2) . '% of Gross Income'
            : ($retentionSetting ? number_format((float) $retentionSetting->deduction_amount, 2) : '');

        $designatedApprover = $withdrawal->departmentApprover ?: $withdrawal->operationsManager;
        $approvalHeading = 'APPROVED BY:';
        $approvalStatusLabel = '';
        $signingApprover = null;

        if ($withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_REJECTED
            || $withdrawal->operations_manager_status === EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_REJECTED) {
            $approvalStatusLabel = 'RETENTION WITHDRAWAL REJECTED';
        } elseif ($withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_PENDING
            && ($withdrawal->operations_manager_status === EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING
                || blank($withdrawal->operations_manager_status))) {
            $signingApprover = $designatedApprover;
            $approvalHeading = 'FOR APPROVAL BY:';
        } elseif ($withdrawal->operations_manager_status === EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_APPROVED) {
            $signingApprover = app(FilingApproverAuditResolver::class)->employeeForUser($withdrawal->operationsManagerActionUser);
            if ($withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_APPROVED
                || $withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_RELEASED) {
                if (! $signingApprover) {
                    $approvalStatusLabel = 'APPROVER NOT RECORDED';
                }
            } elseif ($withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_PENDING) {
                $approvalStatusLabel = $signingApprover ? '' : 'APPROVER NOT RECORDED';
            } else {
                $approvalStatusLabel = 'APPROVAL STATUS UNAVAILABLE';
            }
        } elseif ($withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_APPROVED
            || $withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_RELEASED) {
            $approvalStatusLabel = 'APPROVER NOT RECORDED';
        } else {
            $approvalStatusLabel = 'APPROVAL STATUS UNAVAILABLE';
        }

        $company = [
            'name' => $settings->company_name ?: 'St. Ferdinand College',
            'address' => $settings->company_address ?: 'Sta. Ana St., City of Ilagan, Isabela',
            'contact' => $settings->company_contact ?: '',
            'email' => $settings->company_email ?: '',
        ];

        return [
            'withdrawal' => $withdrawal,
            'settings' => $settings,
            'logo_exists' => $branding['logo_exists'],
            'logo_data_uri' => $branding['logo_data_uri'],
            'company' => $company,
            'employee' => [
                'name' => $nameFormatter->format($withdrawal->employee?->full_name),
                'company' => filled($branchAtFiling?->name)
                    ? (string) $branchAtFiling->name
                    : (filled($company['name']) ? $company['name'] : ''),
                'position' => $withdrawal->employee?->displayPositionTitle() ?? '—',
            ],
            'dates' => [
                'requested' => $this->dateText($withdrawal->created_at),
                'deduction_start' => $deductionStart ?: $this->cutoffText(
                    $withdrawal->snapshot_start_year,
                    $withdrawal->snapshot_start_month,
                    $withdrawal->snapshot_start_pay_period,
                    $withdrawal->snapshot_deduction_start_date,
                    $coverageType
                ),
                'deduction_end' => $deductionEnd ?: $this->cutoffText(
                    $withdrawal->snapshot_end_year,
                    $withdrawal->snapshot_end_month,
                    $withdrawal->snapshot_end_pay_period,
                    $withdrawal->snapshot_deduction_end_date,
                    $coverageType
                ),
                'effective_end' => $this->dateText($withdrawal->effective_retention_end_date),
                'effective_end_label' => $durationEndSchedule
                    ? $this->schedulePeriodLabel($durationEndSchedule, $coverageType)
                    : '',
                'coverage' => $this->scheduleCalculator->coverageLabel($coverageType),
                'periods' => $coverageType === 'whole_month'
                    ? '15th & 30th of the Month'
                    : implode(', ', $selectedPeriods),
            ],
            'retention_source' => [
                'reference' => $retentionRequest?->reference_no ?? ($retentionSetting ? 'Retention #' . $retentionSetting->id : ''),
                'balance' => (float) $withdrawal->current_balance_at_request,
                'deduction' => $deductionLabel,
            ],
            'verified_by' => $nameFormatter->format($withdrawal->approver?->fullname),
            'operations_manager' => $nameFormatter->format($signingApprover?->full_name),
            'operations_manager_position' => PrintApproverPosition::label(
                $approvalHeading === 'FOR APPROVAL BY:' ? $designatedApprover : $signingApprover,
                'DEPARTMENT APPROVER'
            ),
            'approval_heading' => $approvalHeading,
            'approval_status_label' => $approvalStatusLabel,
            'noted_by' => 'AR. ARMANDO S. TAN / EDINA L. TAN',
        ];
    }

    private function defaultSettings(): array
    {
        return [
            'company_name' => 'St. Ferdinand College',
            'company_address' => 'Sta. Ana St., City of Ilagan, Isabela',
            'company_contact' => '',
            'company_email' => '',
            'show_logo' => true,
            'auto_print' => false,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ];
    }

    private function dateText(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return Carbon::parse((string) $value)->format('F d, Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function cutoffText(mixed $year, mixed $month, mixed $period, mixed $legacyDate, string $coverageType = 'cutoff'): string
    {
        if ($year && $month && in_array((int) $period, [1, 2], true)) {
            return $this->scheduleCalculator->periodLabel((int) $year, (int) $month, (int) $period, $coverageType);
        }

        if ($year && $month && $period && in_array($coverageType, ['weekly', 'whole_month'], true)) {
            return $this->scheduleCalculator->periodLabel((int) $year, (int) $month, (int) $period, $coverageType);
        }

        return $this->dateText($legacyDate);
    }

    private function effectiveEndLabel(mixed $value, string $coverageType): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            $date = Carbon::parse((string) $value);
            $monthYear = $date->format('F Y');

            if ($coverageType === 'weekly') {
                $day = (int) $date->day;
                $week = $day === $date->daysInMonth && $day >= 28 ? 5 : min(4, (int) ceil($day / 7));
                $ordinal = match ($week) {
                    1 => '1st',
                    2 => '2nd',
                    3 => '3rd',
                    default => '4th',
                };

                return $monthYear . ' — ' . $ordinal . ' Week';
            }

            if ($coverageType === 'whole_month') {
                return $monthYear . ' — 15th & 30th of the Month';
            }

            return $monthYear . ' — ' . ((int) $date->day <= 15 ? '15th' : '30th') . ' Cut-off';
        } catch (\Throwable) {
            return $this->dateText($value);
        }
    }

    private function schedulePeriodLabel(object $schedule, string $fallbackCoverage): string
    {
        $coverageType = $schedule->payroll_coverage_type ?: $fallbackCoverage;
        return $this->cutoffText(
            $schedule->payroll_year,
            $schedule->payroll_month,
            $schedule->payroll_period,
            null,
            $coverageType
        );
    }
}
