<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use Carbon\Carbon;

class EmployeeRetentionFilingPrintService
{
    public function __construct(
        private readonly RetentionPrintService $retentionPrintService
    ) {
    }

    public function buildPayload(EmployeeRetentionRequest $request): array
    {
        $request->loadMissing(['employee.branchDetail', 'employee.position', 'operationsManager.position', 'departmentApprover.position', 'operationsManagerActionUser.employee.position', 'periodSelections', 'approvedSetting.periodSelections']);
        $settings = $this->retentionPrintService->settings();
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
        $actualDepartmentApprover = $request->operations_manager_status === 'approved'
            ? app(FilingApproverAuditResolver::class)->employeeForUser($request->operationsManagerActionUser)
            : null;
        $signingApprover = $actualDepartmentApprover
            ?: $request->departmentApprover
            ?: (blank($request->operations_manager_snapshot) ? $request->operationsManager : null);
        $approverName = $actualDepartmentApprover?->full_name
            ?: $request->departmentApprover?->full_name
            ?: ($request->operations_manager_snapshot ?: ($request->operationsManager?->full_name ?: 'Department Approver'));

        return [
            'request' => $request,
            'settings' => $settings,
            'logo_exists' => file_exists(public_path('images/company-logo/dgi logo.png')),
            'company' => [
                'name' => $request->company_name_snapshot ?: (string) config('app.company_name', 'A&D GROUP INC.'),
                'address' => $request->company_address_snapshot ?: (string) config('app.company_address', 'Office: No.11, Purok 1, Buenavista, Santiago City, Isabela 3311'),
                'contact' => $request->company_contact_snapshot ?: (string) config('app.company_contact', '0998-995-4423'),
                'email' => $request->company_email_snapshot ?: (string) config('app.company_email', 'hrsupport@adgi.ph'),
            ],
            'employee' => [
                'name' => $request->employee_name_snapshot ?: $request->employee?->full_name,
                'company' => $request->employee?->branchDetail?->name ?: $request->company_name_snapshot,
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
