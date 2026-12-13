<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Models\ReportExportSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ReportExportSettingsService
{
    public const LEAVE = 'leave';
    public const PAYROLL_LETTER = 'payroll_letter';
    public const RETENTION_SUMMARY = 'retention_summary';
    public const LOCATOR_SLIP = 'locator_slip';

    public function resolve(string $reportKey, ?int $branchId = null): array
    {
        $defaults = $this->defaults($reportKey);
        if (!class_exists(ReportExportSetting::class)) {
            return $defaults;
        }

        $global = ReportExportSetting::query()->where('scope_key', $reportKey . ':global')->first();
        $branch = $branchId ? ReportExportSetting::query()
            ->where('scope_key', $reportKey . ':branch:' . $branchId)->first() : null;

        $merged = array_merge($defaults, (array) ($global?->settings ?? []), (array) ($branch?->settings ?? []));
        $merged['logo_path'] = $branch?->logo_path ?: ($global?->logo_path ?: ($defaults['logo_path'] ?? null));
        $merged['logo_url'] = $this->logoUrl($merged['logo_path']);
        return $merged;
    }

    public function storedScopeSettings(string $reportKey, ?int $branchId): array
    {
        $scope = $branchId === null
            ? $reportKey . ':global'
            : $reportKey . ':branch:' . $branchId;
        $setting = ReportExportSetting::query()->where('scope_key', $scope)->first();

        return is_array($setting?->settings) ? $setting->settings : [];
    }

    public function save(string $reportKey, array $values, ?int $branchId, ?int $userId, ?UploadedFile $logo = null): array
    {
        $scope = $branchId ? $reportKey . ':branch:' . $branchId : $reportKey . ':global';
        $setting = ReportExportSetting::query()->firstOrNew(['scope_key' => $scope]);
        $setting->report_key = $reportKey;
        $setting->branch_id = $branchId;
        $setting->settings = array_diff_key($values, ['logo' => true]);
        if ($logo) {
            $setting->logo_path = $logo->store('report-logos', 'public');
        }
        $setting->updated_by = $userId;
        $setting->created_by ??= $userId;
        $setting->save();
        return $this->resolve($reportKey, $branchId);
    }

    public function interpolate(?string $text, array $values): string
    {
        return strtr((string) $text, collect($values)->mapWithKeys(
            static fn ($value, $key) => ['{' . $key . '}' => (string) $value]
        )->all());
    }

    public function logoUrl(?string $path): ?string
    {
        return $path && Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : null;
    }

    public function defaults(string $key): array
    {
        return match ($key) {
            self::LEAVE => ['company_name' => 'A&D GROUP INCORPORATED - CORPORATE HEAD OFFICE', 'report_title' => '', 'subtitle' => '', 'footer_notes' => '', 'address' => '', 'email' => '', 'contact_number' => '', 'show_logo' => false, 'show_address' => false, 'show_email' => false, 'show_contact_number' => false],
            self::PAYROLL_LETTER => ['company_name' => 'A&D GROUP INCORPORATED', 'report_title' => 'Approval to credit salary through Union Bank ATM Payroll', 'recipient' => 'Treasury & Finance', 'subject' => 'Approval to credit salary through Union Bank ATM Payroll ({period}) {company_name}', 'body' => 'The purpose of this letter is to seek your approval to credit the payroll salary of the following employees.', 'closing' => 'Thank you.', 'bank_payment_label' => 'ATM', 'payment_channel' => 'Union Bank ATM Payroll', 'prepared_by_label' => 'Prepared by:', 'prepared_by_name' => '', 'prepared_by_position' => '', 'reviewed_by_label' => 'Reviewed by:', 'reviewed_by_name' => '', 'reviewed_by_position' => '', 'approved_by_label' => 'Approved by:', 'approved_by_name' => '', 'approved_by_position' => '', 'footer_notes' => '', 'address' => '', 'email' => '', 'contact_number' => '', 'show_address' => false, 'show_email' => false, 'show_contact_number' => false, 'show_logo' => true],
            self::RETENTION_SUMMARY => ['company_name' => 'A&D GROUP INCORPORATED', 'report_title' => 'Retention Payroll Deduction Summary', 'subtitle' => 'Actual posted retention payroll deductions', 'address' => '', 'email' => '', 'contact_number' => '', 'footer_notes' => '', 'show_logo' => false, 'prepared_label' => 'Prepared by:', 'prepared_name' => '', 'prepared_position' => '', 'checked_label' => 'Checked by:', 'checked_name' => '', 'checked_position' => '', 'reviewed_label' => 'Reviewed by:', 'reviewed_name' => '', 'reviewed_position' => '', 'approved_label' => 'Approved by:', 'approved_name' => '', 'approved_position' => ''],
            self::LOCATOR_SLIP => [
                'company_name' => 'St. Ferdinand College',
                'office_name' => 'Human Resource Management & Development Office',
                'address' => 'Main Bldg., Sta. Ana St., City of Ilagan, Isabela 3300',
                'report_title' => 'Locator Slip Report',
                'show_logo' => true,
                'prepared_name' => '',
                'prepared_position' => '',
                'checked_name' => '',
                'checked_position' => '',
                'approved_name' => '',
                'approved_position' => '',
                'monthly_limit' => null,
            ],
            default => [],
        };
    }
}
