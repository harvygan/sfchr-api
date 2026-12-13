<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\OBTime;
use App\Models\OfficialBusinessPrintSetting;
use App\Support\DisplayHumanName;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Auth;

class OfficialBusinessPrintService
{
    public function settings(): OfficialBusinessPrintSetting
    {
        return OfficialBusinessPrintSetting::query()->orderBy('id')->first()
            ?? new OfficialBusinessPrintSetting($this->defaultSettings());
    }

    public function settingsForPdfDownload(): OfficialBusinessPrintSetting
    {
        return OfficialBusinessPrintSetting::query()->orderBy('id')->first()
            ?? (new OfficialBusinessPrintSetting())->forceFill($this->defaultSettings());
    }

    public function saveSettings(array $data, ?int $actorUserId = null): OfficialBusinessPrintSetting
    {
        $actorUserId ??= Auth::id();
        $settings = $this->settings();

        $settings->fill([
            'company_name' => filled($data['company_name'] ?? null) ? trim((string) $data['company_name']) : null,
            'company_address' => filled($data['company_address'] ?? null) ? trim((string) $data['company_address']) : null,
            'company_contact' => filled($data['company_contact'] ?? null) ? trim((string) $data['company_contact']) : null,
            'company_email' => filled($data['company_email'] ?? null) ? trim((string) $data['company_email']) : null,
            'default_approved_by' => filled($data['default_approved_by'] ?? null) ? trim((string) $data['default_approved_by']) : null,
            'operations_manager_name' => filled($data['operations_manager_name'] ?? null) ? trim((string) $data['operations_manager_name']) : null,
            'operations_manager_signature_label' => trim((string) ($data['operations_manager_signature_label'] ?? 'Signature Over Printed Name')),
            'show_logo' => (bool) ($data['show_logo'] ?? false),
            'auto_print' => (bool) ($data['auto_print'] ?? false),
            'footer_notes' => filled($data['footer_notes'] ?? null) ? trim((string) $data['footer_notes']) : null,
            'updated_by' => $actorUserId,
        ]);

        if (!$settings->created_by) {
            $settings->created_by = $actorUserId;
        }

        $settings->save();

        return $settings->fresh();
    }

    public function buildPrintablePayload(OBTime $officialBusiness, ?OfficialBusinessPrintSetting $settings = null): array
    {
        $settings ??= $this->settings();
        $officialBusiness->loadMissing([
            'employee.department',
            'employee.position',
            'employee.branchDetail',
            'notedEmployee.position',
            'departmentApprovedBy.position',
            'dailyRecords',
            'officialBusinessItineraries',
        ]);

        $employee = $officialBusiness->employee;
        $approver = null;
        $approvalHeading = 'APPROVED BY:';
        $approvalStatusLabel = '';

        if ($officialBusiness->isApprovedOfficialBusiness()) {
            // suppapp is written by the approval action. An audit actor is a
            // safe legacy fallback only while the record is currently approved.
            $approver = $officialBusiness->departmentApprovedBy ?: app(FilingApproverAuditResolver::class)->latestActor(
                'official_business_approval',
                'approve',
                'Approved official business request: id=' . (int) $officialBusiness->id . ',%'
            );
            if (! $approver) {
                $approvalStatusLabel = 'APPROVER NOT RECORDED';
            }
        } elseif ($officialBusiness->isDisapprovedOfficialBusiness()) {
            $approvalStatusLabel = 'OFFICIAL BUSINESS DISAPPROVED';
        } elseif ($officialBusiness->isPendingOfficialBusinessApproval()) {
            $approver = $officialBusiness->notedEmployee;
            $approvalHeading = 'FOR APPROVAL BY:';
        } else {
            $approvalStatusLabel = 'APPROVAL STATUS UNAVAILABLE';
        }
        $approvedByRoleLabel = PrintApproverPosition::label(
            $approver,
            filled($settings->operations_manager_name) ? $settings->operations_manager_name : 'OPERATIONS MANAGER'
        );
        $approvedBySignatureCaption = $settings->operations_manager_signature_label
            ?: 'Signature Over Printed Name';
        $logo = app(BranchBrandingService::class)->resolveForBranchId(
            $officialBusiness->branch_id_at_filing === null
                ? null
                : (int) $officialBusiness->branch_id_at_filing
        );
        $employeeName = $employee?->full_name ?? '';
        $approverName = $approver?->full_name;
        $nameFormatter = app(DisplayHumanName::class);

        return [
            'officialBusiness' => $officialBusiness,
            'settings' => $settings,
            'logo_exists' => $logo['logo_exists'],
            'logo_data_uri' => $settings->show_logo ? $logo['logo_data_uri'] : '',
            'logo_source' => $logo['source'],
            'company' => [
                'name' => $settings->company_name ?: (string) config('app.company_name', 'St. Ferdinand College'),
                'address' => $settings->company_address ?: (string) config('app.company_address', 'Sta. Ana St., City of Ilagan, Isabela'),
                'contact' => $settings->company_contact,
                'email' => $settings->company_email,
            ],
            'employee' => [
                'name' => $employeeName,
                'display_name' => $nameFormatter->format($employeeName),
                'department' => $employee?->department?->name ?? '',
                'position' => $employee?->displayPositionTitle() ?? '—',
                'company' => $employee?->branchDetail?->name ?? ($settings->company_name ?: config('app.company_name', 'St. Ferdinand College')),
            ],
            'rows' => $this->fieldWorkRows($officialBusiness),
            'approved_by' => $approverName,
            'approved_by_display_name' => $nameFormatter->format($approverName),
            'approval_heading' => $approvalHeading,
            'approval_status_label' => $approvalStatusLabel,
            'operations_manager' => $approverName,
            'approved_by_role_label' => $approvedByRoleLabel,
            'approved_by_signature_caption' => $approvedBySignatureCaption,
            'footer_notes' => $settings->footer_notes,
        ];
    }

    public function defaultSettings(): array
    {
        return [
            'company_name' => (string) config('app.company_name', 'St. Ferdinand College'),
            'company_address' => config('app.company_address', 'Sta. Ana St., City of Ilagan, Isabela'),
            'company_contact' => config('app.company_contact', ''),
            'company_email' => config('app.company_email', ''),
            'default_approved_by' => null,
            'operations_manager_name' => 'OPERATIONS MANAGER',
            'operations_manager_signature_label' => 'Signature Over Printed Name',
            'show_logo' => true,
            'auto_print' => false,
            'footer_notes' => null,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function fieldWorkRows(OBTime $officialBusiness): array
    {
        $rows = [];
        $from = $officialBusiness->dfdate ?: $officialBusiness->filingdate;
        $to = $officialBusiness->dtdate ?: $from;

        if ($from) {
            $dailyRecords = $officialBusiness->dailyRecords->keyBy(
                fn ($record): string => Carbon::parse($record->ddate)->toDateString()
            );
            $itineraries = $officialBusiness->officialBusinessItineraries->groupBy(
                fn ($route): string => Carbon::parse($route->travel_date)->toDateString()
            );

            foreach (CarbonPeriod::create($from, $to) as $date) {
                $dateKey = $date->toDateString();
                $dailyRecord = $dailyRecords->get($dateKey);
                $routes = $itineraries->get($dateKey);
                $routes = $routes && $routes->isNotEmpty()
                    ? $routes
                    : collect([(object) [
                        'origin' => $officialBusiness->destination_from ?: 'Office',
                        'destination' => $officialBusiness->placevisit ?? '',
                    ]]);

                foreach ($routes as $route) {
                    $rows[] = [
                        'date' => $date->format('m/d/Y'),
                        'destination_from' => (string) ($route->origin ?: 'Office'),
                        'destination_to' => (string) ($route->destination ?? ''),
                        'am_in' => $this->formatTime($dailyRecord ? $dailyRecord->tinam : $officialBusiness->tinam),
                        'am_out' => $this->formatTime($dailyRecord ? $dailyRecord->toutam : $officialBusiness->toutam),
                        'pm_in' => $this->formatTime($dailyRecord ? $dailyRecord->tinpm : $officialBusiness->tinpm),
                        'pm_out' => $this->formatTime($dailyRecord ? $dailyRecord->toutpm : $officialBusiness->toutpm),
                        'remarks' => (string) ($officialBusiness->lpurpos ?? ''),
                    ];
                }
            }
        }

        while (count($rows) < 5) {
            $rows[] = [
                'date' => '',
                'destination_from' => '',
                'destination_to' => '',
                'am_in' => '',
                'am_out' => '',
                'pm_in' => '',
                'pm_out' => '',
                'remarks' => '',
            ];
        }

        return $rows;
    }

    private function formatTime(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return Carbon::parse((string) $value)->format('h:i A');
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}
