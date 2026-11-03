<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\OBTime;
use App\Models\OfficialBusinessPrintSetting;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Auth;

class OfficialBusinessPrintService
{
    public function settings(): OfficialBusinessPrintSetting
    {
        $settings = OfficialBusinessPrintSetting::query()->orderBy('id')->first();

        if ($settings) {
            return $settings;
        }

        return OfficialBusinessPrintSetting::create($this->defaultSettings());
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

    public function buildPrintablePayload(OBTime $officialBusiness): array
    {
        $settings = $this->settings();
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
        $approver = $officialBusiness->isApprovedOfficialBusiness()
            ? ($officialBusiness->departmentApprovedBy ?: app(FilingApproverAuditResolver::class)->latestActor(
                'official_business_approval',
                'approve',
                'Approved official business request: id=' . (int) $officialBusiness->id . ',%'
            ))
            : null;
        $approver ??= $officialBusiness->notedEmployee;
        $approvedByRoleLabel = PrintApproverPosition::label(
            $approver,
            filled($settings->operations_manager_name) ? $settings->operations_manager_name : 'OPERATIONS MANAGER'
        );
        $approvedBySignatureCaption = $settings->operations_manager_signature_label
            ?: 'Signature Over Printed Name';

        return [
            'officialBusiness' => $officialBusiness,
            'settings' => $settings,
            'logo_exists' => file_exists(public_path('images/company-logo/dgi logo.png')),
            'company' => [
                'name' => $settings->company_name ?: (string) config('app.company_name', 'A&D GROUP INC.'),
                'address' => $settings->company_address ?: (string) config('app.company_address', 'Office: No.11, Purok 1, Buenavista, Santiago City, Isabela 3311'),
                'contact' => $settings->company_contact,
                'email' => $settings->company_email,
            ],
            'employee' => [
                'name' => $employee?->full_name ?? '',
                'department' => $employee?->department?->name ?? '',
                'position' => $employee?->displayPositionTitle() ?? '—',
                'company' => $employee?->branchDetail?->name ?? ($settings->company_name ?: config('app.company_name', 'A&D GROUP INC.')),
            ],
            'rows' => $this->fieldWorkRows($officialBusiness),
            'approved_by' => $approver?->full_name,
            'operations_manager' => $approver?->full_name,
            'approved_by_role_label' => $approvedByRoleLabel,
            'approved_by_signature_caption' => $approvedBySignatureCaption,
            'footer_notes' => $settings->footer_notes,
        ];
    }

    public function defaultSettings(): array
    {
        return [
            'company_name' => (string) config('app.company_name', 'A&D GROUP INC.'),
            'company_address' => config('app.company_address', 'Office: No.11, Purok 1, Buenavista, Santiago City, Isabela 3311'),
            'company_contact' => config('app.company_contact', '0998-995-4423'),
            'company_email' => config('app.company_email', 'hrsupport@adgi.ph'),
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
