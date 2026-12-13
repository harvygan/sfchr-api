<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\RetentionPrintSetting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class RetentionPrintService
{
    public function settings(): RetentionPrintSetting
    {
        $settings = RetentionPrintSetting::query()->orderBy('id')->first();

        if ($settings) {
            return $settings;
        }

        return (new RetentionPrintSetting())->forceFill($this->onlyExistingColumns($this->defaultSettings()));
    }

    public function settingsForPdfDownload(): RetentionPrintSetting
    {
        return RetentionPrintSetting::query()->orderBy('id')->first()
            ?? (new RetentionPrintSetting())->forceFill($this->onlyExistingColumns($this->defaultSettings()));
    }

    public function saveSettings(array $data, ?int $actorUserId = null): RetentionPrintSetting
    {
        $actorUserId ??= Auth::id();
        $payload = $this->validatedSettingsPayload($data, $actorUserId);
        $settings = $this->settings();

        $settings->fill($this->onlyExistingColumns($payload));
        $settings->updated_by = $actorUserId;

        if (!$settings->exists) {
            $settings->created_by = $actorUserId;
        }

        $settings->save();

        return $settings->fresh();
    }

    public function snapshotDefaults(): array
    {
        $settings = $this->settings();

        return [
            'company_name_snapshot' => $settings->company_name ?: config('app.company_name'),
            'company_address_snapshot' => $settings->company_address ?: config('app.company_address'),
            'company_contact_snapshot' => $settings->company_contact,
            'company_email_snapshot' => $settings->company_email,
            'noted_by_snapshot' => $settings->rrf_noted_by_name ?: $settings->default_noted_by,
            'operations_manager_snapshot' => $settings->default_noted_by,
        ];
    }

    public function buildPrintablePayload(EmployeeRetentionRequest $request, ?RetentionPrintSetting $settings = null): array
    {
        $settings ??= $this->settings();
        $request->loadMissing(['employee.department', 'employee.position', 'departmentApprover.position', 'operationsManager.position', 'operationsManagerActionUser.employee.position', 'periodSelections', 'approvedSetting.periodSelections']);
        $coverageType = $request->payroll_coverage_type ?: ($request->deduction_frequency === PayrollDeductionScheduleService::FREQUENCY_WEEKLY ? 'weekly' : 'cutoff');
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
        $companyName = trim((string) ($settings->company_name ?: $request->company_name_snapshot ?: (config('app.company_name') ?: 'St. Ferdinand College')));
        if (preg_match('/A&D|ADGI|RAC LPG/i', $companyName)) {
            $companyName = (string) (config('app.company_name') ?: 'St. Ferdinand College');
        }
        $companyAddress = trim((string) ($settings->company_address ?: $request->company_address_snapshot ?: (config('app.company_address') ?: 'Sta. Ana St., City of Ilagan, Isabela')));
        if (preg_match('/Buenavista|Raniag Ramon|No\.11,\s*Purok 1/i', $companyAddress)) {
            $companyAddress = (string) (config('app.company_address') ?: 'Sta. Ana St., City of Ilagan, Isabela');
        }
        $companyContact = trim((string) ($settings->company_contact ?: $request->company_contact_snapshot ?: config('app.company_contact', '')));
        if ($companyContact === '0998-995-4423') {
            $companyContact = '';
        }
        $companyEmail = trim((string) ($settings->company_email ?: $request->company_email_snapshot ?: config('app.company_email', '')));
        if (str_ends_with(strtolower($companyEmail), '@adgi.ph')) {
            $companyEmail = '';
        }

        return [
            'request' => $request,
            'settings' => $settings,
            'logo_path' => public_path('images/company-logo/sfclogo.png'),
            'logo_exists' => file_exists(public_path('images/company-logo/sfclogo.png')),
            'reference_no' => $request->reference_no,
            'print_date' => now()->format('F d, Y'),
            'approval_statement' => $request->employee_approval_statement
                ?: 'I confirm that I reviewed this Authorization to Deduct request and voluntarily authorize the company to deduct the specified retention amount from my salary according to the approved schedule.',
            'company' => [
                'name' => $companyName,
                'address' => $companyAddress,
                'contact' => $companyContact,
                'email' => $companyEmail,
            ],
            'employee' => [
                'name' => $request->employee_name_snapshot ?: $request->employee?->full_name,
                'code' => $request->employee_code_snapshot ?: $request->employee?->ecode,
                'department' => $request->department_snapshot ?: $request->employee?->department?->name,
                'position' => EmployeeModel::displayPositionValue(
                    $request->position_snapshot,
                    $request->employee?->displayPositionTitle()
                ),
                'date_hired' => optional($request->date_hired_snapshot)->format('F d, Y'),
            ],
            'retention' => [
                'particulars' => 'Retention / Employee Savings',
                'total_amount' => $request->total_amount,
                'schedule_of_payment' => $this->formatScheduleText($request),
                'mode_of_payment' => $this->modeLabel((string) $request->mode_of_payment),
                'deduction_amount' => (float) $request->deduction_amount,
                'deduction_percentage' => $request->deduction_percentage,
                'deduction_method' => $request->deduction_method,
                'purpose' => $request->purpose,
                'start_date' => $this->startDateText($request),
                'end_date' => $request->end_year && $request->end_month && $request->end_pay_period
                    ? $calculator->periodLabel((int) $request->end_year, (int) $request->end_month, (int) $request->end_pay_period, $coverageType)
                    : '-',
                'frequency' => $calculator->label($request->deduction_frequency),
                'coverage' => $calculator->coverageLabel($coverageType),
                'selected_period_labels' => $selectedLabels,
                'deduction_weeks' => $coverageType === 'weekly' ? $selectedDisplay : '',
                'deduction_period_label' => $coverageType === 'weekly' ? '' : $selectedDisplay,
                'pay_period' => $this->payPeriodLabel($request->start_year, $request->start_month, $request->start_pay_period, $coverageType),
            ],
            'signatories' => [
                'employee_label' => $settings->atd_employee_label ?: 'Employee',
                'employee_signature_label' => $settings->atd_employee_signature_label ?: 'Signature over Printed Name',
                'noted_by_label' => PrintApproverPosition::label(
                    $signingApprover,
                    $settings->atd_noted_by_label ?: 'OPERATIONS MANAGER'
                ),
                'noted_by_signature_label' => $settings->atd_noted_by_signature_label ?: ($settings->noted_by_signature_label ?: 'Signature over Printed Name'),
                'noted_by' => $approverName,
                'operations_manager' => $approverName,
                'operations_manager_status' => $request->operations_manager_status,
                'employee_acknowledgment_status' => $request->employee_acknowledgment_status,
            ],
        ];
    }

    public function formatScheduleText(EmployeeRetentionRequest $request): string
    {
        if ($request->start_year && $request->start_month && $request->start_pay_period && $request->end_year && $request->end_month && $request->end_pay_period) {
            $coverageType = $request->payroll_coverage_type ?: ($request->deduction_frequency === PayrollDeductionScheduleService::FREQUENCY_WEEKLY ? 'weekly' : 'cutoff');
            $calculator = app(RetentionScheduleCalculator::class);
            $start = $calculator->periodLabel((int) $request->start_year, (int) $request->start_month, (int) $request->start_pay_period, $coverageType);
            $end = $calculator->periodLabel((int) $request->end_year, (int) $request->end_month, (int) $request->end_pay_period, $coverageType);
            return sprintf('%s, from %s through %s (inclusive)', app(RetentionScheduleCalculator::class)->label($request->deduction_frequency), $start, $end);
        }

        return 'Every payroll period';
    }

    public function defaultSettings(): array
    {
        return [
            'company_name' => (string) (config('app.company_name') ?? config('app.name', '')),
            'company_address' => config('app.company_address'),
            'company_contact' => null,
            'company_email' => null,
            'default_noted_by' => null,
            'employee_signature_label' => 'Employee Signature over Printed Name',
            'noted_by_signature_label' => 'Signature over Printed Name',
            'atd_employee_label' => 'Employee',
            'atd_employee_signature_label' => 'Signature over Printed Name',
            'atd_noted_by_label' => 'OPERATIONS MANAGER',
            'atd_noted_by_signature_label' => 'Signature over Printed Name',
            'rrf_employee_label' => 'EMPLOYEE SIGNATURE:',
            'rrf_employee_signature_label' => 'Signature over Printed Name',
            'rrf_approved_by_label' => 'OPERATIONS MANAGER',
            'rrf_approved_by_signature_label' => 'Signature over Printed Name',
            'rrf_noted_by_label' => 'PRESIDENT / VICE PRESIDENT',
            'rrf_noted_by_name' => 'AR. ARMANDO S. TAN / EDINA L. TAN',
            'rrf_noted_by_signature_label' => 'Signature over Printed Name',
            'show_logo' => true,
            'auto_print' => false,
            'show_signature_lines' => true,
            'footer_notes' => null,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ];
    }

    private function validatedSettingsPayload(array $data, ?int $actorUserId): array
    {
        return [
            'company_name' => trim((string) ($data['company_name'] ?? '')),
            'company_address' => filled($data['company_address'] ?? null) ? trim((string) $data['company_address']) : null,
            'company_contact' => filled($data['company_contact'] ?? null) ? trim((string) $data['company_contact']) : null,
            'company_email' => filled($data['company_email'] ?? null) ? trim((string) $data['company_email']) : null,
            'default_noted_by' => filled($data['default_noted_by'] ?? null) ? trim((string) $data['default_noted_by']) : null,
            'employee_signature_label' => trim((string) ($data['employee_signature_label'] ?? 'Employee Signature over Printed Name')),
            'noted_by_signature_label' => trim((string) ($data['noted_by_signature_label'] ?? 'Signature over Printed Name')),
            'atd_employee_label' => trim((string) ($data['atd_employee_label'] ?? 'Employee')),
            'atd_employee_signature_label' => trim((string) ($data['atd_employee_signature_label'] ?? ($data['employee_signature_label'] ?? 'Signature over Printed Name'))),
            'atd_noted_by_label' => trim((string) ($data['atd_noted_by_label'] ?? 'OPERATIONS MANAGER')),
            'atd_noted_by_signature_label' => trim((string) ($data['atd_noted_by_signature_label'] ?? ($data['noted_by_signature_label'] ?? 'Signature over Printed Name'))),
            'rrf_employee_label' => trim((string) ($data['rrf_employee_label'] ?? 'EMPLOYEE SIGNATURE:')),
            'rrf_employee_signature_label' => trim((string) ($data['rrf_employee_signature_label'] ?? ($data['employee_signature_label'] ?? 'Signature over Printed Name'))),
            'rrf_approved_by_label' => trim((string) ($data['rrf_approved_by_label'] ?? 'OPERATIONS MANAGER')),
            'rrf_approved_by_signature_label' => trim((string) ($data['rrf_approved_by_signature_label'] ?? ($data['noted_by_signature_label'] ?? 'Signature over Printed Name'))),
            'rrf_noted_by_label' => trim((string) ($data['rrf_noted_by_label'] ?? 'PRESIDENT / VICE PRESIDENT')),
            'rrf_noted_by_name' => trim((string) ($data['rrf_noted_by_name'] ?? ($data['default_noted_by'] ?? 'AR. ARMANDO S. TAN / EDINA L. TAN'))),
            'rrf_noted_by_signature_label' => trim((string) ($data['rrf_noted_by_signature_label'] ?? ($data['noted_by_signature_label'] ?? 'Signature over Printed Name'))),
            'show_logo' => (bool) ($data['show_logo'] ?? false),
            'auto_print' => (bool) ($data['auto_print'] ?? false),
            'show_signature_lines' => (bool) ($data['show_signature_lines'] ?? false),
            'footer_notes' => filled($data['footer_notes'] ?? null) ? trim((string) $data['footer_notes']) : null,
            'updated_by' => $actorUserId,
        ];
    }

    private function modeLabel(string $mode): string
    {
        return match ($mode) {
            EmployeeRetentionRequest::MODE_PAYROLL_DEDUCTION => 'Payroll Deduction',
            default => str_replace('_', ' ', $mode),
        };
    }

    private function startDateText(EmployeeRetentionRequest $request): string
    {
        if ($request->deduction_start_date) {
            return $request->deduction_start_date->format('F d, Y');
        }
        if (!$request->start_month || !$request->start_year) {
            return '-';
        }

        $coverageType = $request->payroll_coverage_type ?: ($request->deduction_frequency === PayrollDeductionScheduleService::FREQUENCY_WEEKLY ? 'weekly' : 'cutoff');

        return app(RetentionScheduleCalculator::class)->periodLabel(
            (int) $request->start_year,
            (int) $request->start_month,
            (int) $request->start_pay_period,
            $coverageType
        );
    }

    private function payPeriodLabel($year, $month, $period, string $coverageType): string
    {
        if (!$year || !$month || !$period) {
            return '-';
        }

        return app(RetentionScheduleCalculator::class)->periodLabel((int) $year, (int) $month, (int) $period, $coverageType);
    }

    private function onlyExistingColumns(array $payload): array
    {
        if (!Schema::hasTable('retention_print_settings')) {
            return $payload;
        }

        return array_filter(
            $payload,
            static fn (mixed $value, string $column): bool => Schema::hasColumn('retention_print_settings', $column),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
