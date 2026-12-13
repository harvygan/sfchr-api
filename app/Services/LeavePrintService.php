<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LeaveFile;
use App\Models\LeavePrintSetting;
use App\Support\DisplayHumanName;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\UserManagement\UserModel;
use App\Services\Leave\LeaveDurationService;

class LeavePrintService
{
    public function settings(): LeavePrintSetting
    {
        return LeavePrintSetting::query()->orderBy('id')->first()
            ?? new LeavePrintSetting($this->defaultSettings());
    }

    /**
     * Resolve print settings for a read-only document download.
     *
     * Unlike settings(), this method never creates a default settings row.
     */
    public function settingsForPdfDownload(): LeavePrintSetting
    {
        $settings = $this->settings();
        $user = Auth::user();
        if ($user instanceof UserModel) {
            $preferences = app(PersonalPrintSignatoryPreferenceService::class);
            $header = $preferences->get($user, PersonalPrintSignatoryPreferenceService::LEAVE_APPLICATION_MODULE, 'institution_header');
            $options = $preferences->get($user, PersonalPrintSignatoryPreferenceService::LEAVE_APPLICATION_MODULE, 'print_options');
            $settings->institution_name = $header['display_name'] ?: 'St. Ferdinand College';
            $settings->institution_address = $header['display_position'] ?: 'City of Ilagan, Isabela';
            $settings->show_logo = $options['display_name'] !== '' ? $options['display_name'] === '1' : (bool) $settings->show_logo;
            $settings->auto_print = $options['display_position'] !== '' ? $options['display_position'] === '1' : (bool) $settings->auto_print;
            foreach (['prepared', 'checked', 'recommending', 'official_approved'] as $position) {
                $entry = $preferences->get($user, PersonalPrintSignatoryPreferenceService::LEAVE_APPLICATION_MODULE, $position);
                $settings->{$position.'_name'} = $entry['display_name'];
                $settings->{$position.'_title'} = $entry['display_position'];
            }
        }
        $settings->institution_name ??= 'St. Ferdinand College';
        $settings->institution_address ??= 'City of Ilagan, Isabela';
        return $settings;
    }

    public function saveSettings(array $data, ?int $actorUserId = null): LeavePrintSetting
    {
        $actorUserId ??= Auth::id();
        $settings = $this->settings();

        $hasLegacyFields = count(array_intersect(array_keys($data), [
            'company_name', 'company_address', 'company_contact', 'company_email',
            'approved_by_label', 'approved_by_signature_label', 'president_name',
            'president_label', 'president_signature_label', 'footer_notes',
        ])) > 0;
        if ($hasLegacyFields) $settings->fill([
            'company_name' => filled($data['company_name'] ?? null) ? trim((string) $data['company_name']) : null,
            'company_address' => filled($data['company_address'] ?? null) ? trim((string) $data['company_address']) : null,
            'company_contact' => filled($data['company_contact'] ?? null) ? trim((string) $data['company_contact']) : null,
            'company_email' => filled($data['company_email'] ?? null) ? trim((string) $data['company_email']) : null,
            'show_logo' => (bool) ($data['show_logo'] ?? false),
            'auto_print' => (bool) ($data['auto_print'] ?? false),
            'approved_by_label' => $this->labelValue($data['approved_by_label'] ?? null, 'OPERATIONS MANAGER'),
            'approved_by_signature_label' => $this->labelValue($data['approved_by_signature_label'] ?? null, 'Signature Over Printed Name'),
            'president_name' => filled($data['president_name'] ?? null) ? trim((string) $data['president_name']) : null,
            'president_label' => $this->labelValue($data['president_label'] ?? null, 'PRESIDENT / VICE PRESIDENT'),
            'president_signature_label' => $this->labelValue($data['president_signature_label'] ?? null, 'Signature Over Printed Name'),
            'footer_notes' => filled($data['footer_notes'] ?? null) ? trim((string) $data['footer_notes']) : null,
            'updated_by' => $actorUserId,
        ]);
        if (!$settings->created_by) {
            $settings->created_by = $actorUserId;
        }

        return DB::transaction(function () use ($settings, $data, $actorUserId, $hasLegacyFields): LeavePrintSetting {
            if ($hasLegacyFields) $settings->save();
            $user = $actorUserId ? UserModel::query()->find($actorUserId) : null;
            if ($user) {
                $preferences = app(PersonalPrintSignatoryPreferenceService::class);
                if (array_key_exists('institution_name', $data) || array_key_exists('institution_address', $data)) {
                    $preferences->save($user, PersonalPrintSignatoryPreferenceService::LEAVE_APPLICATION_MODULE,
                        'institution_header', $data['institution_name'] ?? null, $data['institution_address'] ?? null);
                }
                if (array_key_exists('show_logo', $data) || array_key_exists('auto_print', $data)) {
                    $preferences->save($user, PersonalPrintSignatoryPreferenceService::LEAVE_APPLICATION_MODULE,
                        'print_options', !empty($data['show_logo']) ? '1' : '0', !empty($data['auto_print']) ? '1' : '0');
                }
                foreach (['prepared', 'checked', 'recommending', 'official_approved'] as $position) {
                    if (array_key_exists($position.'_name', $data) || array_key_exists($position.'_title', $data)) {
                        $preferences->save($user, PersonalPrintSignatoryPreferenceService::LEAVE_APPLICATION_MODULE,
                            $position, $data[$position.'_name'] ?? null, $data[$position.'_title'] ?? null);
                    }
                }
            }
            return $this->settingsForPdfDownload();
        });
    }

    public function buildPrintablePayload(LeaveFile $leave, ?LeavePrintSetting $settings = null): array
    {
        $settings ??= $this->settings();
        $leave->loadMissing([
            'employee.department',
            'employee.position',
            'employee.branchDetail',
            'branchAtFiling.branding',
            'headApprover.position',
            'hrApprover',
            'supervisorApprovalRecord',
            'hrApprovalRecord',
        ]);

        $employee = $leave->employee;
        $leaveType = $this->leaveTypeLabel($leave);
        $departmentApprover = $leave->headApprover;
        $fundingDisplay = app(Leave\LeaveFundingProposalService::class)
            ->displaySummary($leave);
        $fundingForPrint = (int) ($leave->hrrev ?? 0) === 1
            ? ($fundingDisplay['final'] ?? $fundingDisplay['requested'] ?? [])
            : ($fundingDisplay['requested'] ?? []);
        $logo = app(BranchBrandingService::class)->resolveForLeave($leave);

        $apprec = (int) ($leave->apprec ?? 0);
        $approvalHeading = 'APPROVED BY:';
        $approvalStatusLabel = '';

        if ($apprec === 0) {
            $approvalHeading = 'FOR APPROVAL BY:';
        } elseif ($apprec === 2) {
            // headapp is the rejecting actor in this state; it must not be
            // rendered as the person who approved the filing.
            $departmentApprover = null;
            $approvalStatusLabel = 'DISAPPROVED BY DEPARTMENT';
        } elseif ($apprec === 1) {
            // The approval endpoint persists the actor in headapp. For older
            // rows without that relation, retain the existing audit fallback;
            // never fall back to an assigned primary for an approved record.
            $departmentApprover = $leave->headApprover ?: app(FilingApproverAuditResolver::class)->latestActor(
                'leave_approval',
                'approve',
                'Checked by Department Approver leave application: leave_id=' . (int) $leave->id . ',%'
            );
            if (! $departmentApprover) {
                $approvalStatusLabel = 'APPROVER NOT RECORDED';
            } elseif ((int) ($leave->hrrev ?? 0) === 2) {
                // Preserve the completed department approval while making the
                // later HR/Payroll rejection visible as a separate stage.
                $approvalStatusLabel = 'DISAPPROVED BY HR/PAYROLL';
            }
        } else {
            // Unknown legacy status: do not assert that approval is pending or
            // attribute approval to the configured primary.
            $departmentApprover = null;
            $approvalStatusLabel = 'APPROVAL STATUS UNAVAILABLE';
        }

        $nameFormatter = app(DisplayHumanName::class);
        $employeeName = $employee?->full_name ?? '';
        $operationsManagerName = $departmentApprover?->full_name;
        $presidentName = $settings->president_name;

        return [
            'leave' => $leave,
            'settings' => $settings,
            'logo_exists' => $logo['logo_exists'],
            'logo_data_uri' => $settings->show_logo ? $logo['logo_data_uri'] : '',
            'logo_source' => $logo['source'],
            'company' => [
                'name' => $settings->company_name ?: (string) config('app.company_name', 'St. Ferdinand College'),
                'address' => $settings->company_address ?: (string) config('app.company_address', 'Sta. Ana St., City of Ilagan, Isabela'),
                'contact' => $settings->company_contact ?: (string) config('app.company_contact', ''),
                'email' => $settings->company_email ?: (string) config('app.company_email', ''),
            ],
            'employee' => [
                'name' => $employeeName,
                'display_name' => $nameFormatter->format($employeeName),
                'company' => $employee?->branchDetail?->name ?? ($settings->company_name ?: config('app.company_name', 'St. Ferdinand College')),
                'position' => $employee?->displayPositionTitle() ?? '—',
                'department' => $employee?->department?->name ?? '',
            ],
            'dates' => [
                'filed' => $this->formatDate($leave->filingdate),
                'start' => $this->formatDate($leave->dincfdate),
                'end' => $this->formatDate($leave->dinctdate),
            ],
            'duration' => app(LeaveDurationService::class)->displayForLeave($leave),
            'leave_type' => [
                'label' => $leaveType,
                'sick' => (int) ($leave->modleave ?? 0) === 2,
                'vacation' => (int) ($leave->modleave ?? 0) === 1,
                'others' => !in_array((int) ($leave->modleave ?? 0), [1, 2], true),
                'other_text' => !in_array((int) ($leave->modleave ?? 0), [1, 2], true) ? $leaveType : '',
                'paid' => (float) ($fundingForPrint['paid_total'] ?? 0) > 0,
                'unpaid' => (float) ($fundingForPrint['unpaid'] ?? 0) > 0,
            ],
            'purpose' => $leave->purpose ?? '',
            'remaining' => [
                'sick' => (float) ($leave->remslnoday ?? 0),
                'vacation' => (float) ($leave->remvlnoday ?? 0),
            ],
            'signatories' => [
                'employee' => $employeeName,
                'employee_display_name' => $nameFormatter->format($employeeName),
                // The approver's name comes from the leave workflow, not print settings.
                'approved_by' => $leave->hrApprover?->full_name,
                'operations_manager' => $operationsManagerName,
                'operations_manager_display_name' => $nameFormatter->format($operationsManagerName),
                'operations_manager_approval_heading' => $approvalHeading,
                'operations_manager_approval_status' => $approvalStatusLabel,
                'operations_manager_label' => $this->labelValue(
                    PrintApproverPosition::label(
                        $departmentApprover,
                        $this->labelValue($settings->approved_by_label ?: $settings->approved_by_position, 'OPERATIONS MANAGER')
                    ),
                    'OPERATIONS MANAGER'
                ),
                'operations_manager_signature_label' => $this->labelValue(
                    $settings->approved_by_signature_label,
                    'Signature Over Printed Name'
                ),
                'president' => $presidentName,
                'president_display_name' => $nameFormatter->format($presidentName),
                'president_label' => $this->labelValue(
                    $settings->president_label ?: $settings->president_position,
                    'PRESIDENT / VICE PRESIDENT'
                ),
                'president_signature_label' => $this->labelValue(
                    $settings->president_signature_label,
                    'Signature Over Printed Name'
                ),
            ],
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
            'show_logo' => true,
            'auto_print' => false,
            'approved_by_label' => 'OPERATIONS MANAGER',
            'approved_by_signature_label' => 'Signature Over Printed Name',
            'president_name' => null,
            'president_label' => 'PRESIDENT / VICE PRESIDENT',
            'president_signature_label' => 'Signature Over Printed Name',
            'footer_notes' => null,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ];
    }

    private function leaveTypeLabel(LeaveFile $leave): string
    {
        return match ((int) ($leave->modleave ?? 0)) {
            1 => 'Vacation Leave',
            2 => 'Sick Leave',
            default => (string) ($leave->modname ?: 'Others'),
        };
    }

    private function formatDate(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return Carbon::parse($value)->format('F d, Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function labelValue(mixed $value, string $fallback): string
    {
        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : $fallback;
    }

    private function optionalName(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        return $value === '' ? null : $value;
    }
}
