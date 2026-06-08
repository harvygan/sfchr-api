<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LeaveFile;
use App\Models\LeavePrintSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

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
            'approved_by_name' => filled($data['approved_by_name'] ?? null) ? trim((string) $data['approved_by_name']) : null,
            'approved_by_position' => filled($data['approved_by_position'] ?? null) ? trim((string) $data['approved_by_position']) : null,
            'president_name' => filled($data['president_name'] ?? null) ? trim((string) $data['president_name']) : null,
            'president_position' => filled($data['president_position'] ?? null) ? trim((string) $data['president_position']) : null,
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
            'headApprover',
            'hrApprover',
            'supervisorApprovalRecord',
            'hrApprovalRecord',
        ]);

        $employee = $leave->employee;
        $leaveType = $this->leaveTypeLabel($leave);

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
                'position' => $employee?->position?->title ?? $employee?->designation ?? '',
                'department' => $employee?->department?->name ?? '',
            ],
            'dates' => [
                'filed' => $this->formatDate($leave->filingdate),
                'start' => $this->formatDate($leave->dincfdate),
                'end' => $this->formatDate($leave->dinctdate),
            ],
            'leave_type' => [
                'label' => $leaveType,
                'sick' => (int) ($leave->modleave ?? 0) === 2,
                'vacation' => (int) ($leave->modleave ?? 0) === 1,
                'others' => !in_array((int) ($leave->modleave ?? 0), [1, 2], true),
                'other_text' => !in_array((int) ($leave->modleave ?? 0), [1, 2], true) ? $leaveType : '',
                'paid' => (float) ($leave->appday ?? 0) > 0
                    || ((float) ($leave->appwpay ?? 0) <= 0 && (float) ($leave->leavenoday ?? 0) > 0),
                'unpaid' => (float) ($leave->appwpay ?? 0) > 0,
            ],
            'purpose' => $leave->purpose ?? '',
            'remaining' => [
                'sick' => (float) ($leave->remslnoday ?? 0),
                'vacation' => (float) ($leave->remvlnoday ?? 0),
            ],
            'signatories' => [
                'employee' => $employee?->full_name ?? '',
                'approved_by' => $settings->approved_by_name ?: $leave->hrApprover?->full_name,
                'approved_by_position' => $settings->approved_by_position ?: 'Approved By Manager / GM',
                'operations_manager' => $leave->headApprover?->full_name,
                'operations_manager_position' => 'Checked By Department Head',
                'president' => $settings->president_name,
                'president_position' => $settings->president_position ?: 'President / Vice President',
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
            'approved_by_name' => null,
            'approved_by_position' => 'Approved By',
            'president_name' => null,
            'president_position' => 'President / Vice President',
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
}
