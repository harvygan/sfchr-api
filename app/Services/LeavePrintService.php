<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LeaveFile;
use App\Models\LeavePrintSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use App\Services\Leave\LeaveDurationService;

class LeavePrintService
{
    public function settings(): LeavePrintSetting
    {
        $settings = LeavePrintSetting::query()->orderBy('id')->first();

        if ($settings) {
            return $settings;
        }

        return LeavePrintSetting::create($this->defaultSettings());
    }

    public function saveSettings(array $data, ?int $actorUserId = null): LeavePrintSetting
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

        $settings->save();

        return $settings->fresh();
    }

    public function buildPrintablePayload(LeaveFile $leave): array
    {
        $settings = $this->settings();
        $leave->loadMissing([
            'employee.department',
            'employee.position',
            'employee.branchDetail',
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

        if ((int) ($leave->apprec ?? 0) === 1) {
            $departmentApprover = app(FilingApproverAuditResolver::class)->latestActor(
                'leave_approval',
                'approve',
                'Checked by Department Approver leave application: leave_id=' . (int) $leave->id . ',%'
            ) ?: $departmentApprover;
        }

        return [
            'leave' => $leave,
            'settings' => $settings,
            'logo_exists' => file_exists(public_path('images/company-logo/dgi logo.png')),
            'company' => [
                'name' => $settings->company_name ?: (string) config('app.company_name', 'A&D GROUP INC.'),
                'address' => $settings->company_address ?: (string) config('app.company_address', 'Office: No.11, Purok 1, Buenavista, Santiago City, Isabela 3311'),
                'contact' => $settings->company_contact ?: (string) config('app.company_contact', '0998-995-4423'),
                'email' => $settings->company_email ?: (string) config('app.company_email', 'hrsupport@adgi.ph'),
            ],
            'employee' => [
                'name' => $employee?->full_name ?? '',
                'company' => $employee?->branchDetail?->name ?? ($settings->company_name ?: config('app.company_name', 'A&D GROUP INC.')),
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
                'employee' => $employee?->full_name ?? '',
                // The approver's name comes from the leave workflow, not print settings.
                'approved_by' => $leave->hrApprover?->full_name,
                'operations_manager' => $departmentApprover?->full_name,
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
                'president' => $settings->president_name,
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
            'company_name' => (string) config('app.company_name', 'A&D GROUP INC.'),
            'company_address' => config('app.company_address', 'Office: No.11, Purok 1, Buenavista, Santiago City, Isabela 3311'),
            'company_contact' => config('app.company_contact', '0998-995-4423'),
            'company_email' => config('app.company_email', 'hrsupport@adgi.ph'),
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
}
