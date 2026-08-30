<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\RetentionWithdrawalPrintSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class RetentionWithdrawalPrintService
{
    public function settings(): RetentionWithdrawalPrintSetting
    {
        return RetentionWithdrawalPrintSetting::query()->orderBy('id')->first()
            ?? RetentionWithdrawalPrintSetting::create($this->defaultSettings());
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

    public function buildPrintablePayload(EmployeeRetentionWithdrawalRequest $withdrawal): array
    {
        $withdrawal->loadMissing([
            'employee.position',
            'employee.branchDetail',
            'operationsManager',
            'departmentApprover',
            'approver',
        ]);

        $settings = $this->settings();

        return [
            'withdrawal' => $withdrawal,
            'settings' => $settings,
            'logo_exists' => file_exists(public_path('images/company-logo/dgi logo.png')),
            'company' => [
                'name' => $settings->company_name ?: 'A&D GROUP INC.',
                'address' => $settings->company_address ?: 'Office: No.11, Purok 1, Buenavista, Santiago City, Isabela 3311',
                'contact' => $settings->company_contact ?: '0998-995-4423',
                'email' => $settings->company_email ?: 'hrsupport@adgi.ph',
            ],
            'employee' => [
                'name' => $withdrawal->employee?->full_name ?? '',
                'company' => $withdrawal->employee?->branchDetail?->name ?? '',
                'position' => $withdrawal->employee?->position?->title ?? $withdrawal->employee?->designation ?? '',
            ],
            'dates' => [
                'requested' => $this->dateText($withdrawal->created_at),
                'deduction_start' => $this->cutoffText(
                    $withdrawal->snapshot_start_year,
                    $withdrawal->snapshot_start_month,
                    $withdrawal->snapshot_start_pay_period,
                    $withdrawal->snapshot_deduction_start_date
                ),
                'deduction_end' => $this->cutoffText(
                    $withdrawal->snapshot_end_year,
                    $withdrawal->snapshot_end_month,
                    $withdrawal->snapshot_end_pay_period,
                    $withdrawal->snapshot_deduction_end_date
                ),
                'effective_end' => $this->dateText($withdrawal->effective_retention_end_date),
            ],
            'verified_by' => $withdrawal->approver?->fullname ?? '',
            'operations_manager' => $withdrawal->departmentApprover?->full_name ?? $withdrawal->operationsManager?->full_name ?? '',
            'noted_by' => 'AR. ARMANDO S. TAN / EDINA L. TAN',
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

    private function cutoffText(mixed $year, mixed $month, mixed $period, mixed $legacyDate): string
    {
        if ($year && $month && in_array((int) $period, [1, 2], true)) {
            return (new \App\ValueObjects\PayrollCutoff((int) $year, (int) $month, (int) $period))->label();
        }

        return $this->dateText($legacyDate);
    }
}
