<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CompanyLoanPrintSetting;
use App\Models\CompanyLoanRequest;
use App\Models\EmployeeAccountCharge;
use App\Support\DisplayHumanName;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class CompanyLoanPrintService
{
    public function settings(): CompanyLoanPrintSetting
    {
        return CompanyLoanPrintSetting::query()->orderBy('id')->first()
            ?? (new CompanyLoanPrintSetting())->forceFill($this->defaultSettings());
    }

    public function settingsForPdfDownload(): CompanyLoanPrintSetting
    {
        return CompanyLoanPrintSetting::query()->orderBy('id')->first()
            ?? (new CompanyLoanPrintSetting())->forceFill($this->defaultSettings());
    }

    public function saveSettings(array $data, ?int $actorUserId = null): CompanyLoanPrintSetting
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
            'verified_by_label' => $this->labelValue($data['verified_by_label'] ?? null, 'HR/PAYROLL TEAM'),
            'verified_by_signature_label' => $this->labelValue($data['verified_by_signature_label'] ?? null, 'Signature Over Printed Name'),
            'approved_by_label' => $this->labelValue($data['approved_by_label'] ?? null, 'DEPARTMENT APPROVER'),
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

    public function buildPrintablePayload(CompanyLoanRequest $loan, ?CompanyLoanPrintSetting $settings = null): array
    {
        $loan->loadMissing([
            'employee.position',
            'branchAtFiling.branding',
            'departmentApprover',
            'departmentApprovedBy',
            'approvedByUser',
        ]);

        $settings ??= $this->settings();
        $employee = $loan->employee;
        $branchAtFiling = $loan->branchAtFiling;
        $brandingService = app(BranchBrandingService::class);
        $branding = $branchAtFiling
            ? $brandingService->resolveForBranch($branchAtFiling)
            : $brandingService->resolveForBranchId(null);
        $nameFormatter = app(DisplayHumanName::class);
        $payrollCharge = EmployeeAccountCharge::query()
            ->where('source_type', EmployeeAccountCharge::SOURCE_COMPANY_LOAN)
            ->where('source_id', (int) $loan->id)
            ->first();
        $existingBalance = (float) ($employee?->employeeAccountCharges()
            ->where('source_type', EmployeeAccountCharge::SOURCE_COMPANY_LOAN)
            ->where('source_id', '!=', (int) $loan->id)
            ->whereIn('status', ['approved', 'active', 'ongoing'])
            ->sum('remaining_balance') ?? 0);

        $approvalHeading = 'APPROVED BY:';
        $approvalStatusLabel = '';
        $signingApprover = null;

        if ($loan->department_approval_status === 'approved' || $loan->status === 'approved') {
            // departmentApprovedBy is set by the department approval action,
            // including when a backup/delegated approver performs it.
            $signingApprover = $loan->departmentApprovedBy;
            if (! $signingApprover) {
                $approvalStatusLabel = 'APPROVER NOT RECORDED';
            } elseif ($loan->status === 'rejected') {
                // HR can reject after department approval; retain the real
                // completed department actor and identify the later outcome.
                $approvalStatusLabel = 'COMPANY LOAN REJECTED BY HR/PAYROLL';
            }
        } elseif ($loan->department_approval_status === 'rejected') {
            $approvalStatusLabel = 'COMPANY LOAN DISAPPROVED BY DEPARTMENT';
        } elseif ($loan->status === 'rejected') {
            $approvalStatusLabel = 'COMPANY LOAN REJECTED';
        } elseif ($loan->status === 'pending'
            && ($loan->department_approval_status === 'pending' || blank($loan->department_approval_status))) {
            $signingApprover = $loan->departmentApprover;
            $approvalHeading = 'FOR APPROVAL BY:';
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
            'loan' => $loan,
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
                'position' => $employee?->displayPositionTitle() ?? '',
                'hired_date' => $this->formatDate($employee?->entrydate),
            ],
            'existing_balance' => $existingBalance,
            'payroll_charge' => $payrollCharge,
            'verified_by' => $nameFormatter->format($loan->approvedByUser?->fullname),
            'approved_by' => $nameFormatter->format($signingApprover?->full_name),
            'approval_heading' => $approvalHeading,
            'approval_status_label' => $approvalStatusLabel,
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
            'verified_by_label' => 'HR/PAYROLL TEAM',
            'verified_by_signature_label' => 'Signature Over Printed Name',
            'approved_by_label' => 'DEPARTMENT APPROVER',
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
