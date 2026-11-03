<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\CashAdvancePrintSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class CashAdvancePrintService
{
    public function __construct(private readonly CashAdvanceAdditionalDeductionResolver $additionalDeductions)
    {
    }

    public function settings(): CashAdvancePrintSetting
    {
        return CashAdvancePrintSetting::query()->orderBy('id')->first()
            ?? CashAdvancePrintSetting::create($this->defaultSettings());
    }

    public function saveSettings(array $data, ?int $actorUserId = null): CashAdvancePrintSetting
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
            'verified_by_label' => $this->labelValue($data['verified_by_label'] ?? null, 'HR/PAYROLL-TEAM LEAD'),
            'verified_by_signature_label' => $this->labelValue($data['verified_by_signature_label'] ?? null, 'Signature Over Printed Name'),
            'approved_by_label' => $this->labelValue($data['approved_by_label'] ?? null, 'OPERATIONS MANAGER'),
            'approved_by_signature_label' => $this->labelValue($data['approved_by_signature_label'] ?? null, 'Signature Over Printed Name'),
            'noted_by_name' => $this->labelValue($data['noted_by_name'] ?? null, 'AR. ARMANDO S. TAN / EDINA L. TAN'),
            'noted_by_label' => $this->labelValue($data['noted_by_label'] ?? null, 'PRESIDENT/VICE PRESIDENT'),
            'noted_by_signature_label' => $this->labelValue($data['noted_by_signature_label'] ?? null, 'Signature Over Printed Name'),
            'updated_by' => $actorUserId,
        ]);
        $settings->created_by ??= $actorUserId;
        $settings->save();

        return $settings->fresh();
    }

    public function buildPrintablePayload(CashAdvance $cashAdvance): array
    {
        $cashAdvance->loadMissing([
            'employee.position',
            'employee.branchDetail',
            'operationsManager.position',
            'approvedByEmployee.position',
            'departmentApprover.position',
            'operationsManagerActionUser.employee.position',
            'approvedBy',
            'employeeAccountCharge',
            'employeeAccountCharge.schedules',
        ]);

        $settings = $this->settings();
        $employee = $cashAdvance->employee;
        $actualDepartmentApprover = $cashAdvance->operations_manager_status === CashAdvance::MANAGER_STATUS_APPROVED
            ? app(FilingApproverAuditResolver::class)->employeeForUser($cashAdvance->operationsManagerActionUser)
            : null;
        $signingApprover = $actualDepartmentApprover
            ?: $cashAdvance->departmentApprover
            ?: ($cashAdvance->operationsManager ?: $cashAdvance->approvedByEmployee);
        $existingBalance = $cashAdvance->existing_balance_amount;

        if ($existingBalance === null) {
            $existingBalance = (float) $employee?->employeeAccountCharges()
                ->where('source_type', 'cash_advance')
                ->where('source_id', '!=', (int) $cashAdvance->id)
                ->whereIn('status', ['approved', 'active', 'ongoing'])
                ->sum('remaining_balance');
        }

        return [
            'cashAdvance' => $cashAdvance,
            'settings' => $settings,
            'logo_exists' => file_exists(public_path('images/company-logo/dgi logo.png')),
            'company' => [
                'name' => $settings->company_name ?: 'A&D GROUP INC.',
                'address' => $settings->company_address ?: 'Office: No.11, Purok 1, Buenavista, Santiago City, Isabela 3311',
                'contact' => $settings->company_contact ?: '0998-995-4423',
                'email' => $settings->company_email ?: 'hrsupport@adgi.ph',
            ],
            'employee' => [
                'name' => $employee?->full_name ?? '',
                'company' => $employee?->branchDetail?->name ?? '',
                'position' => $employee?->displayPositionTitle() ?? '—',
                'hired_date' => $this->formatDate($employee?->entrydate),
            ],
            'existing_balance' => (float) $existingBalance,
            'charge' => $cashAdvance->employeeAccountCharge,
            'additionalEffectiveCutoffLabel' => $this->additionalDeductions->displayForDate(
                $cashAdvance->employeeAccountCharge?->additional_deduction_effective_date
            ),
            'verified_by' => $cashAdvance->approvedBy?->fullname ?? '',
            'operations_manager' => $cashAdvance->operationsManager?->full_name ?? '',
            'checked_by' => $cashAdvance->operationsManager?->full_name ?? '',
            'approved_by_manager_gm' => $cashAdvance->approvedByEmployee?->full_name ?? '',
            'approved_by_department' => $signingApprover?->full_name ?? '',
            'approved_by' => $signingApprover?->full_name
                ?: ($cashAdvance->operationsManager?->full_name ?? $cashAdvance->approvedByEmployee?->full_name ?? ''),
            'approved_by_position' => PrintApproverPosition::label(
                $signingApprover,
                $settings->approved_by_label ?: 'OPERATIONS MANAGER'
            ),
            'noted_by' => 'AR. ARMANDO S. TAN / EDINA L. TAN',
            'employee_signature_url' => $cashAdvance->employee_signature_path
                ? asset('storage/' . ltrim($cashAdvance->employee_signature_path, '/'))
                : null,
        ];
    }

    private function defaultSettings(): array
    {
        return [
            'company_name' => 'A&D GROUP INC.',
            'company_address' => 'Office: No.11, Purok 1, Buenavista, Santiago City, Isabela 3311',
            'company_contact' => '0998-995-4423',
            'company_email' => 'hrsupport@adgi.ph',
            'show_logo' => true,
            'auto_print' => false,
            'verified_by_label' => 'HR/PAYROLL-TEAM LEAD',
            'verified_by_signature_label' => 'Signature Over Printed Name',
            'approved_by_label' => 'OPERATIONS MANAGER',
            'approved_by_signature_label' => 'Signature Over Printed Name',
            'noted_by_name' => 'AR. ARMANDO S. TAN / EDINA L. TAN',
            'noted_by_label' => 'PRESIDENT/VICE PRESIDENT',
            'noted_by_signature_label' => 'Signature Over Printed Name',
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ];
    }

    private function formatDate(mixed $value): string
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

    private function labelValue(mixed $value, string $fallback): string
    {
        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : $fallback;
    }
}
