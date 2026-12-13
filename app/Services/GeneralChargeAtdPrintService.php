<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\EmployeeModel;
use App\Models\RetentionPrintSetting;
use Carbon\Carbon;

final class GeneralChargeAtdPrintService
{
    public function __construct(private readonly RetentionPrintService $retentionPrintService) {}

    /** Build the canonical Retention ATD view payload with Account Charge values. */
    public function build(EmployeeChargeAuthorizationRequest $request): array
    {
        return $this->buildWithSettings($request, $this->retentionPrintService->settings());
    }

    /** Build the same printable document without creating default settings rows. */
    public function buildForPdfDownload(EmployeeChargeAuthorizationRequest $request): array
    {
        return $this->buildWithSettings($request, $this->retentionPrintService->settingsForPdfDownload());
    }

    private function buildWithSettings(EmployeeChargeAuthorizationRequest $request, RetentionPrintSetting $settings): array
    {
        $request->loadMissing([
            'employee.department',
            'employee.position',
            'departmentApprover.position',
            'departmentApproverEmployee.position',
            'accountCharge.schedules',
        ]);

        $terms = is_array($request->frozen_terms) ? $request->frozen_terms : [];
        $schedule = $request->accountCharge?->schedules
            ?->sortBy('installment_sequence')
            ->map(fn ($row): array => [
                'period' => $row->payrollCutoffLabel(),
                'amount' => (string) $row->scheduled_amount,
            ])
            ->values()
            ->all() ?? [];

        if ($schedule === []) {
            $schedule = array_map(
                static fn (array $row): array => [
                    'period' => (string) ($row['label'] ?? ''),
                    'amount' => (string) ($row['amount'] ?? '0.00'),
                ],
                is_array($terms['schedule'] ?? null) ? $terms['schedule'] : []
            );
        }

        $firstPeriod = $schedule[0]['period'] ?? $this->periodLabel($terms);
        $lastPeriod = $schedule !== [] ? $schedule[count($schedule) - 1]['period'] : $firstPeriod;
        $frequency = (string) ($terms['frequency'] ?? $request->frequency);
        $weekly = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY;
        $coverage = $weekly ? 'Weekly' : 'Regular Cut-off';
        $selectedPeriods = $weekly
            ? $this->weeklyLabels($terms['weekly_periods'] ?? [])
            : $this->regularLabels($terms['regular_periods'] ?? []);
        $selectedDisplay = implode(', ', $selectedPeriods);
        $deductionAmount = (float) ($schedule[0]['amount'] ?? $terms['installment_amount'] ?? 0);
        $purpose = (string) ($terms['description'] ?? $request->description ?? '');
        $actualDepartmentApprover = $request->department_approval_status === 'approved'
            ? $request->departmentApproverEmployee
            : null;
        $signingApprover = $actualDepartmentApprover ?: $request->departmentApprover;
        $approver = $actualDepartmentApprover?->full_name
            ?: ($request->department_approver_snapshot['name']
            ?? $request->departmentApprover?->full_name
            ?? 'Department Approver');

        return [
            'request' => $request,
            'settings' => $settings,
            'logo_path' => public_path('images/company-logo/sfclogo.png'),
            'logo_exists' => file_exists(public_path('images/company-logo/sfclogo.png')),
            'reference_no' => $request->reference_no,
            'print_date' => now()->format('F d, Y'),
            'company' => [
                'name' => $settings->company_name ?: config('app.company_name'),
                'address' => $settings->company_address ?: config('app.company_address'),
                'contact' => $settings->company_contact ?: config('app.company_contact'),
                'email' => $settings->company_email ?: config('app.company_email'),
            ],
            'employee' => [
                'name' => $request->employee_name_snapshot ?: $request->employee?->full_name,
                'code' => $request->employee_code_snapshot ?: $request->employee?->ecode,
                'department' => $request->department_snapshot ?: $request->employee?->department?->name,
                'position' => EmployeeModel::displayPositionValue(
                    $request->position_snapshot,
                    $request->employee?->displayPositionTitle()
                ),
                'date_hired' => $this->hiredDate($request->employee),
            ],
            'retention' => [
                'particulars' => 'Account Charge — ' . ($terms['category_label'] ?? $request->categoryLabel()),
                'total_amount' => (float) ($terms['total_amount'] ?? $request->total_amount),
                'schedule_of_payment' => sprintf('%s, from %s through %s (inclusive)', $coverage, $firstPeriod, $lastPeriod),
                'mode_of_payment' => 'Payroll Deduction',
                'deduction_amount' => $deductionAmount,
                'deduction_percentage' => null,
                'deduction_method' => 'fixed_installment',
                'purpose' => $purpose,
                'start_date' => $firstPeriod,
                'end_date' => $lastPeriod,
                'frequency' => $coverage,
                'coverage' => $coverage,
                'selected_period_labels' => $selectedPeriods,
                'deduction_weeks' => $weekly ? $selectedDisplay : '',
                'deduction_period_label' => $weekly ? '' : $selectedDisplay,
                'pay_period' => $firstPeriod,
            ],
            'signatories' => [
                'employee_label' => $settings->atd_employee_label ?: 'Employee',
                'employee_signature_label' => $settings->atd_employee_signature_label ?: 'Signature over Printed Name',
                'noted_by_label' => PrintApproverPosition::label(
                    $signingApprover,
                    $settings->atd_noted_by_label ?: 'DEPARTMENT APPROVER'
                ),
                'noted_by_signature_label' => $settings->atd_noted_by_signature_label ?: 'Signature over Printed Name',
                'noted_by' => $approver,
                'operations_manager' => $approver,
            ],
        ];
    }

    private function periodLabel(array $terms): string
    {
        if (($terms['frequency'] ?? null) === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY
            && isset($terms['start_year'], $terms['start_month'], $terms['start_week'])) {
            return (new \App\ValueObjects\WeeklyPayrollPeriod(
                (int) $terms['start_year'],
                (int) $terms['start_month'],
                (int) $terms['start_week']
            ))->label();
        }

        if (isset($terms['start_year'], $terms['start_month'], $terms['start_cutoff'])) {
            return (new \App\ValueObjects\PayrollCutoff(
                (int) $terms['start_year'],
                (int) $terms['start_month'],
                (int) $terms['start_cutoff']
            ))->label();
        }

        return '-';
    }

    /** @return list<string> */
    private function regularLabels(array $periods): array
    {
        $labels = [1 => '15th Cut-off', 2 => '30th Cut-off'];
        return array_values(array_filter(array_map(
            static fn (mixed $period): ?string => $labels[(int) $period] ?? null,
            $periods
        )));
    }

    /** @return list<string> */
    private function weeklyLabels(array $periods): array
    {
        $labels = [1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week', 5 => '5th Week'];
        return array_values(array_filter(array_map(
            static fn (mixed $period): ?string => $labels[(int) $period] ?? null,
            $periods
        )));
    }

    private function hiredDate(?EmployeeModel $employee): string
    {
        foreach ([$employee?->entrydate, $employee?->dateperma, $employee?->dateeffect] as $value) {
            if (!$value || $value === '0000-00-00') {
                continue;
            }

            try {
                return Carbon::parse($value)->format('F d, Y');
            } catch (\Throwable) {
                // Continue to the next canonical employee date field.
            }
        }

        return '-';
    }
}
