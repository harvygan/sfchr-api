<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\CashAdvancePrintSetting;
use App\Support\DisplayHumanName;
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
            ?? (new CashAdvancePrintSetting())->forceFill($this->defaultSettings());
    }

    public function settingsForPdfDownload(): CashAdvancePrintSetting
    {
        return CashAdvancePrintSetting::query()->orderBy('id')->first()
            ?? (new CashAdvancePrintSetting())->forceFill($this->defaultSettings());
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

    public function buildPrintablePayload(CashAdvance $cashAdvance, ?CashAdvancePrintSetting $settings = null): array
    {
        $cashAdvance->loadMissing([
            'employee.position',
            'branchAtFiling.branding',
            'operationsManager.position',
            'approvedByEmployee.position',
            'departmentApprover.position',
            'operationsManagerActionUser.employee.position',
            'approvedBy',
            'employeeAccountCharge',
            'employeeAccountCharge.schedules',
        ]);

        $settings ??= $this->settings();
        $employee = $cashAdvance->employee;
        $branchAtFiling = $cashAdvance->branchAtFiling;
        $brandingService = app(BranchBrandingService::class);
        $branding = $branchAtFiling
            ? $brandingService->resolveForBranch($branchAtFiling)
            : $brandingService->resolveForBranchId(null);
        $nameFormatter = app(DisplayHumanName::class);
        $designatedApprover = $cashAdvance->departmentApprover ?: $cashAdvance->operationsManager;
        $approvalHeading = 'APPROVED BY:';
        $approvalStatusLabel = '';
        $signingApprover = null;

        if ($cashAdvance->status === CashAdvance::STATUS_REJECTED) {
            $approvalStatusLabel = 'CASH ADVANCE REJECTED';
        } elseif ($cashAdvance->status === CashAdvance::STATUS_CANCELLED) {
            $approvalStatusLabel = 'CASH ADVANCE CANCELLED';
        } elseif ($cashAdvance->status === CashAdvance::STATUS_PENDING
            && ($cashAdvance->operations_manager_status === CashAdvance::MANAGER_STATUS_PENDING
                || blank($cashAdvance->operations_manager_status))) {
            $signingApprover = $designatedApprover;
            $approvalHeading = 'FOR APPROVAL BY:';
        } elseif ($cashAdvance->operations_manager_status === CashAdvance::MANAGER_STATUS_REJECTED) {
            $approvalStatusLabel = 'CASH ADVANCE DISAPPROVED BY DEPARTMENT';
        } elseif ($cashAdvance->operations_manager_status === CashAdvance::MANAGER_STATUS_APPROVED) {
            // The action user is the authoritative actor for this stage. The
            // persisted approved-by employee is retained for legacy records,
            // but an assigned primary is never substituted after approval.
            $signingApprover = app(FilingApproverAuditResolver::class)->employeeForUser($cashAdvance->operationsManagerActionUser)
                ?: $cashAdvance->approvedByEmployee;
            if (! $signingApprover) {
                $approvalStatusLabel = 'APPROVER NOT RECORDED';
            }
        } elseif (in_array($cashAdvance->status, [
            CashAdvance::STATUS_APPROVED,
            CashAdvance::STATUS_ONGOING,
            CashAdvance::STATUS_FULLY_PAID,
        ], true)) {
            // Legacy rows may have the actual manager employee persisted in
            // approved_by_employee_id without the newer stage status fields.
            $signingApprover = $cashAdvance->approvedByEmployee;
            if (! $signingApprover) {
                $approvalStatusLabel = 'APPROVER NOT RECORDED';
            }
        } else {
            $approvalStatusLabel = 'APPROVAL STATUS UNAVAILABLE';
        }

        $existingBalance = $cashAdvance->existing_balance_amount;

        if ($existingBalance === null) {
            $existingBalance = (float) $employee?->employeeAccountCharges()
                ->where('source_type', 'cash_advance')
                ->where('source_id', '!=', (int) $cashAdvance->id)
                ->whereIn('status', ['approved', 'active', 'ongoing'])
                ->sum('remaining_balance');
        }

        $company = [
            'name' => $settings->company_name ?: 'St. Ferdinand College',
            'address' => $settings->company_address ?: 'Sta. Ana St., City of Ilagan, Isabela',
            'contact' => $settings->company_contact ?: '',
            'email' => $settings->company_email ?: '',
        ];

        return [
            'cashAdvance' => $cashAdvance,
            'settings' => $settings,
            'logo_exists' => $branding['logo_exists'],
            'logo_data_uri' => $settings->show_logo ? $branding['logo_data_uri'] : '',
            'logo_source' => $branding['source'],
            'company' => $company,
            'employee' => [
                'name' => $nameFormatter->format($employee?->full_name),
                'company' => filled($branchAtFiling?->name)
                    ? (string) $branchAtFiling->name
                    : (filled($company['name']) ? $company['name'] : ''),
                'position' => $employee?->displayPositionTitle() ?? '—',
                'hired_date' => $this->formatDate($employee?->entrydate),
            ],
            'existing_balance' => (float) $existingBalance,
            'charge' => $cashAdvance->employeeAccountCharge,
            'additionalEffectiveCutoffLabel' => $this->additionalDeductions->displayForDate(
                $cashAdvance->employeeAccountCharge?->additional_deduction_effective_date
            ),
            'verified_by' => $nameFormatter->format($cashAdvance->approvedBy?->fullname),
            'operations_manager' => $nameFormatter->format($cashAdvance->operationsManager?->full_name),
            'checked_by' => $nameFormatter->format($cashAdvance->operationsManager?->full_name),
            'approved_by_manager_gm' => $nameFormatter->format($cashAdvance->approvedByEmployee?->full_name),
            'approved_by_department' => $nameFormatter->format($signingApprover?->full_name),
            'approved_by' => $nameFormatter->format($signingApprover?->full_name),
            'approval_heading' => $approvalHeading,
            'approval_status_label' => $approvalStatusLabel,
            'approved_by_position' => PrintApproverPosition::label(
                $approvalHeading === 'FOR APPROVAL BY:' ? $designatedApprover : $signingApprover,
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
            'company_name' => 'St. Ferdinand College',
            'company_address' => 'Sta. Ana St., City of Ilagan, Isabela',
            'company_contact' => '',
            'company_email' => '',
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
