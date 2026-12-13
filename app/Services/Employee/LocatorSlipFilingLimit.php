<?php

declare(strict_types=1);

namespace App\Services\Employee;

use App\Models\EmployeeLocatorSlip;
use App\Services\Report\ReportExportSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class LocatorSlipFilingLimit
{
    public function __construct(private readonly ReportExportSettingsService $settings) {}

    /** Call while holding the employee row lock so concurrent approvals share the same quota. */
    public function ensureAvailable(int $employeeId, string $filingDate): void
    {
        $settings = $this->settings->storedScopeSettings(ReportExportSettingsService::LOCATOR_SLIP, null);
        $limit = (int) ($settings['monthly_limit'] ?? 0);
        if ($limit < 1) {
            return;
        }

        $month = CarbonImmutable::parse($filingDate)->startOfMonth();
        $used = EmployeeLocatorSlip::query()
            ->where('employee_id', $employeeId)
            ->whereBetween('date_applied', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->where(fn ($query) => $query
                ->where('status', EmployeeLocatorSlip::STATUS_APPROVED)
                ->orWhereNotNull('processed_at'))
            ->count();

        if ($used >= $limit) {
            throw ValidationException::withMessages([
                'monthly_limit' => sprintf(
                    'The Locator Slip limit for %s has been reached (%d of %d approved or processed).',
                    $month->format('F Y'),
                    $used,
                    $limit,
                ),
            ]);
        }
    }
}
