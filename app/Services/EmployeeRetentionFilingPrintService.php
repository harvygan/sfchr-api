<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\RetentionPrintSetting;
use App\Support\DisplayHumanName;
use Carbon\Carbon;

class EmployeeRetentionFilingPrintService
{
    public function __construct(
        private readonly RetentionPrintService $retentionPrintService
    ) {
    }

    public function buildPayload(EmployeeRetentionRequest $request, ?RetentionPrintSetting $settings = null): array
    {
        $request->loadMissing(['employee.position', 'branchAtFiling.branding', 'operationsManager.position', 'departmentApprover.position', 'operationsManagerActionUser.employee.position', 'periodSelections', 'approvedSetting.periodSelections']);
        $settings ??= $this->retentionPrintService->settings();
        $nameFormatter = app(DisplayHumanName::class);
        $branchAtFiling = $request->branchAtFiling;
        $coverageType = $request->payroll_coverage_type ?: ($request->deduction_frequency === 'weekly' ? 'weekly' : 'cutoff');
        $calculator = app(RetentionScheduleCalculator::class);
        $selections = $request->approvedSetting?->periodSelections?->isNotEmpty()
            ? $request->approvedSetting->periodSelections
            : ($request->periodSelections ?? collect());
        $selectedLabels = $calculator->selectedPeriodLabels($selections, $coverageType, $request->deduction_frequency);
        $selectedDisplay = $coverageType === 'weekly'
            ? implode(', ', $selectedLabels)
            : ($coverageType === 'whole_month'
                ? '15th & 30th of the Month'
                : (count($selectedLabels) > 1 ? '15th & 30th of the Month' : ($selectedLabels[0] ?? '')));
        $designatedApprover = $request->departmentApprover
            ?: (filled($request->operations_manager_snapshot) ? null : $request->operationsManager);
        if (! $designatedApprover && filled($request->operations_manager_snapshot)) {
            $designatedApproverName = $nameFormatter->format(trim((string) $request->operations_manager_snapshot));
        } else {
            $designatedApproverName = $nameFormatter->format($designatedApprover?->full_name);
        }

        $approvalHeading = 'APPROVED BY:';
        $approvalStatusLabel = '';
        $signingApprover = null;
        $approverName = '';
        $managerStatus = (string) ($request->operations_manager_status ?? '');

        if ($request->status === EmployeeRetentionRequest::STATUS_CANCELLED) {
            $approvalStatusLabel = 'RETENTION REQUEST CANCELLED';
        } elseif ($managerStatus === 'rejected') {
            $approvalStatusLabel = 'RETENTION REQUEST DISAPPROVED BY DEPARTMENT';
        } elseif ($managerStatus === 'approved') {
            $signingApprover = app(FilingApproverAuditResolver::class)->employeeForUser($request->operationsManagerActionUser);
            $approverName = $nameFormatter->format($signingApprover?->full_name);
            if (! $signingApprover) {
                $approvalStatusLabel = 'APPROVER NOT RECORDED';
            } elseif ($request->status === EmployeeRetentionRequest::STATUS_REJECTED) {
                $approvalStatusLabel = $request->request_origin === EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED
                    ? 'EMPLOYEE ACKNOWLEDGMENT REJECTED'
                    : 'RETENTION REQUEST REJECTED';
            } elseif ($request->employee_acknowledgment_status === 'pending') {
                $approvalStatusLabel = 'AWAITING EMPLOYEE ACKNOWLEDGMENT';
            } elseif ($request->employee_acknowledgment_status === 'rejected') {
                $approvalStatusLabel = 'EMPLOYEE ACKNOWLEDGMENT REJECTED';
            }
        } elseif ($request->status === EmployeeRetentionRequest::STATUS_REJECTED) {
            $approvalStatusLabel = 'RETENTION REQUEST REJECTED';
        } elseif (in_array($request->status, [
            EmployeeRetentionRequest::STATUS_APPROVED,
            EmployeeRetentionRequest::STATUS_COMPLETED,
        ], true)) {
            $approvalStatusLabel = 'APPROVER NOT RECORDED';
        } elseif ($request->status === EmployeeRetentionRequest::STATUS_PENDING
            && ($managerStatus === 'pending' || $managerStatus === '')) {
            $approverName = $designatedApproverName;
            $signingApprover = $designatedApprover;
            $approvalHeading = 'FOR APPROVAL BY:';
        } else {
            $approvalStatusLabel = 'APPROVAL STATUS UNAVAILABLE';
        }

        $brandingService = app(BranchBrandingService::class);
        $branding = $branchAtFiling
            ? $brandingService->resolveForBranch($branchAtFiling)
            : $brandingService->resolveForBranchId(null);
        $companyName = trim((string) ($request->company_name_snapshot ?: (config('app.company_name') ?: 'St. Ferdinand College')));
        if (preg_match('/A&D|ADGI|RAC LPG/i', $companyName)) {
            $companyName = (string) (config('app.company_name') ?: 'St. Ferdinand College');
        }
        $companyAddress = trim((string) ($request->company_address_snapshot ?: (config('app.company_address') ?: 'Sta. Ana St., City of Ilagan, Isabela')));
        if (preg_match('/Buenavista|Raniag Ramon|No\.11,\s*Purok 1/i', $companyAddress)) {
            $companyAddress = (string) (config('app.company_address') ?: 'Sta. Ana St., City of Ilagan, Isabela');
        }
        $companyContact = trim((string) ($request->company_contact_snapshot ?: config('app.company_contact', '')));
        if ($companyContact === '0998-995-4423') {
            $companyContact = '';
        }
        $companyEmail = trim((string) ($request->company_email_snapshot ?: config('app.company_email', '')));
        if (str_ends_with(strtolower($companyEmail), '@adgi.ph')) {
            $companyEmail = '';
        }
        $company = [
            'name' => $companyName,
            'address' => $companyAddress,
            'contact' => $companyContact,
            'email' => $companyEmail,
        ];

        return [
            'request' => $request,
            'settings' => $settings,
            'logo_exists' => $branding['logo_exists'],
            'logo_data_uri' => $branding['logo_data_uri'],
            'company' => $company,
            'employee' => [
                'name' => $nameFormatter->format($request->employee_name_snapshot ?: $request->employee?->full_name),
                'company' => filled($branchAtFiling?->name) ? (string) $branchAtFiling->name : (filled($company['name']) ? $company['name'] : ''),
                'position' => EmployeeModel::displayPositionValue(
                    $request->position_snapshot,
                    $request->employee?->displayPositionTitle()
                ),
            ],
            'retention' => [
                'amount' => (float) $request->deduction_amount,
                'percentage' => $request->deduction_percentage,
                'method' => $request->deduction_method,
                'type' => $request->retention_type,
                'start_date' => $this->cutoffText($request->start_year, $request->start_month, $request->start_pay_period, $coverageType),
                'end_date' => $this->cutoffText($request->end_year, $request->end_month, $request->end_pay_period, $coverageType),
                'frequency' => $calculator->label($request->deduction_frequency),
                'coverage' => $calculator->coverageLabel($coverageType),
                'selected_period_labels' => $selectedLabels,
                'deduction_weeks' => $coverageType === 'weekly' ? $selectedDisplay : '',
                'deduction_period_label' => $coverageType === 'weekly' ? '' : $selectedDisplay,
                'manager_status' => $request->operations_manager_status,
                'employee_acknowledgment_status' => $request->employee_acknowledgment_status,
                'requested_at' => $this->dateText($request->created_at),
                'approval_heading' => $approvalHeading,
                'approval_status_label' => $approvalStatusLabel,
            ],
            'signatories' => [
                'approved_by' => $approverName,
                'approved_by_label' => PrintApproverPosition::label(
                    $signingApprover,
                    $settings->rrf_approved_by_label ?: 'OPERATIONS MANAGER'
                ),
                'approved_by_signature_label' => $settings->rrf_approved_by_signature_label ?: ($settings->noted_by_signature_label ?: 'Signature over Printed Name'),
                'operations_manager' => $approverName,
                'operations_manager_status' => $request->operations_manager_status,
                'noted_by' => $settings->rrf_noted_by_name ?: ($request->noted_by_snapshot ?: $settings->default_noted_by ?: ''),
                'noted_by_label' => $settings->rrf_noted_by_label ?: 'PRESIDENT / VICE PRESIDENT',
                'noted_by_signature_label' => $settings->rrf_noted_by_signature_label ?: ($settings->noted_by_signature_label ?: 'Signature over Printed Name'),
            ],
        ];
    }

    public function buildPayloadForPdfDownload(EmployeeRetentionRequest $request): array
    {
        return $this->buildPayload($request, $this->retentionPrintService->settingsForPdfDownload());
    }

    private function dateText(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return Carbon::parse($value)->format('F d, Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function cutoffText($year, $month, $cutoff, string $coverageType = 'cutoff'): string
    {
        if (!$year || !$month || !$cutoff) {
            return '';
        }

        return app(RetentionScheduleCalculator::class)->periodLabel(
            (int) $year,
            (int) $month,
            (int) $cutoff,
            $coverageType
        );
    }
}
