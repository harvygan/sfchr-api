<?php

namespace App\Services;

use App\Models\ComBranch;
use App\Models\OvertimePrintSetting;
use App\Models\Ovtimereq;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class OvertimePrintService
{
    private const DEFAULTS = [
        'request_template_type' => 'authority_to_work',
        'request_copy_count' => 1,
        'claim_copy_count' => 2,
        'company_name' => 'St. Ferdinand College',
        'show_logo' => true,
        'auto_print' => false,
    ];

    public function settings(int $branchId): OvertimePrintSetting
    {
        return OvertimePrintSetting::firstOrCreate(['branch_id' => $branchId], self::DEFAULTS);
    }

    public function settingsForPdfDownload(int $branchId): OvertimePrintSetting
    {
        return OvertimePrintSetting::query()->where('branch_id', $branchId)->first()
            ?? (new OvertimePrintSetting())->forceFill(['branch_id' => $branchId, ...self::DEFAULTS]);
    }

    public function settingsForRequest(?int $branchId): OvertimePrintSetting
    {
        if ($branchId !== null && ComBranch::query()->whereKey($branchId)->exists()) {
            $settings = OvertimePrintSetting::query()->where('branch_id', $branchId)->first();
            if ($settings) {
                return $settings;
            }
        }

        return (new OvertimePrintSetting())->forceFill([
            'branch_id' => $branchId,
            ...self::DEFAULTS,
        ]);
    }

    public function save(int $branchId, array $data, ?int $userId): OvertimePrintSetting
    {
        $existing = OvertimePrintSetting::where('branch_id', $branchId)->first();

        return OvertimePrintSetting::updateOrCreate(
            ['branch_id' => $branchId],
            array_merge($data, [
                'created_by' => $existing?->created_by ?: $userId,
                'updated_by' => $userId,
            ])
        );
    }

    public function requestView(Ovtimereq $request, OvertimePrintSetting $settings): string
    {
        if ($request->department_approver_source !== null
            && (int) ($request->hrhead ?? 0) > 0
            && (int) ($request->appro ?? 0) > 0) {
            return 'pages.print.overtime_request_authority_to_work';
        }

        return $settings->request_template_type === 'template_b'
            ? 'pages.print.overtime_request_template_b'
            : 'pages.print.overtime_request_template_a';
    }

    public function requestPayload(Ovtimereq $request): array
    {
        $request->loadMissing([
            'employee.position',
            'employee.branchDetail',
            'employeeByDtr.position',
            'employeeByDtr.branchDetail',
            'branchAtFiling',
            'notedBy.position',
            'hrHeadEmployee.position',
            'approvedBy.position',
            'employee.department',
            'segments',
        ]);
        $employee = $request->employee ?: $request->employeeByDtr;
        abort_if(!$employee, 404, 'Employee record not found.');

        $snapshotBranchId = $request->branch_id_at_filing === null
            ? null
            : (int) $request->branch_id_at_filing;
        $settingsBranchId = $snapshotBranchId ?? ($employee->branch === null ? null : (int) $employee->branch);
        $settings = $this->settingsForRequest($settingsBranchId);
        $rows = $this->requestRows($request);
        [$approver, $approvalHeading, $approvalStatusLabel, $designatedApprover] = $this->resolveRequestApproverDisplay($request);
        $defaultApproverPosition = $request->department_approver_source !== null
            ? 'DEPARTMENT APPROVER'
            : ($settings->request_template_type === 'template_a' ? 'GENERAL MANAGER' : 'OPERATIONS MANAGER');
        $approverPosition = PrintApproverPosition::label($approver ?: $designatedApprover, $defaultApproverPosition);
        $branding = app(BranchBrandingService::class)->resolveForBranchId($snapshotBranchId);
        $employeeDisplayName = app(\App\Support\DisplayHumanName::class)->format($employee->full_name);
        $approverDisplayName = app(\App\Support\DisplayHumanName::class)->format($approver?->full_name);
        $endorsedBy = $request->notedBy;
        $notedBy = $request->hrHeadEmployee;
        $finalApprovedBy = $request->approvedBy;
        $threeStageRequest = $request->department_approver_source !== null
            && (int) ($request->hrhead ?? 0) > 0
            && (int) ($request->appro ?? 0) > 0;
        $endorsedAt = $threeStageRequest && (string) ($request->appnoted ?? '0') === '1'
            ? $this->requestApprovalDate($request, 'Dean/Principal/Head') : null;
        $notedAt = $threeStageRequest && (string) ($request->apphead ?? '0') === '1'
            ? $this->requestApprovalDate($request, 'Vice President for Administration') : null;
        $approvedAt = $threeStageRequest && (string) ($request->appreq ?? '0') === '1'
            ? $this->requestApprovalDate($request, 'President') : null;
        $requestDuration = $request->segments->isNotEmpty()
            ? round($request->segments->sum(fn ($segment) => $segment->ot_start_at && $segment->ot_end_at
                ? $segment->ot_start_at->diffInMinutes($segment->ot_end_at) / 60 : 0), 2)
            : (float) ($request->inchr ?? 0);

        return compact(
            'request',
            'employee',
            'settings',
            'rows',
            'approver',
            'approverPosition',
            'employeeDisplayName',
            'approverDisplayName',
            'approvalHeading',
            'approvalStatusLabel'
        ) + compact('endorsedBy', 'endorsedAt', 'notedBy', 'notedAt', 'finalApprovedBy', 'approvedAt', 'requestDuration') + $branding;
    }

    private function requestApprovalDate(Ovtimereq $request, string $stage): ?string
    {
        $loggedAt = DB::table('ulog')
            ->where('module_key', 'overtime_request_approval')
            ->where('action_key', 'approve')
            ->where('activity', 'like', 'Approved employee overtime request: id=' . (int) $request->id . ', stage=' . $stage . ',%')
            ->orderByDesc('logid')
            ->value('logged_at');

        return $loggedAt ? Carbon::parse($loggedAt)->format('F j, Y') : null;
    }

    /**
     * Resolve only the current Overtime Request approval state. Overtime Claim
     * deliberately continues using resolveApprover()/resolveClaimApprover().
     *
     * @return array{0: ?object, 1: string, 2: string, 3: ?object}
     */
    private function resolveRequestApproverDisplay(Ovtimereq $request): array
    {
        $designatedApprover = $request->department_approver_source !== null
            ? $request->notedBy
            : $request->approvedBy;

        if ($request->isDeleted()) {
            return [null, 'APPROVED BY:', 'DISAPPROVED', $designatedApprover];
        }

        if ($request->isFullyApproved()) {
            if ($request->department_approver_source !== null && $request->approvedBy) {
                return [$request->approvedBy, 'APPROVED BY:', '', $designatedApprover];
            }

            // Legacy rows do not persist the actual approver in `appro`; it is
            // the selected approver. Their audit rows have no approval-cycle
            // identifier, so latestActor() alone cannot rule out a prior cycle.
            return [null, 'APPROVED BY:', 'APPROVER NOT RECORDED', $designatedApprover];
        }

        if ($request->isPendingImmediateSuperior()
            || $request->isPendingHrad()
            || $request->isPendingApprovingAuthority()) {
            return [$designatedApprover, 'FOR APPROVAL BY:', '', $designatedApprover];
        }

        return [null, 'APPROVED BY:', 'APPROVAL STATUS UNAVAILABLE', $designatedApprover];
    }

    public function claimPayload(Ovtimereq $request): array
    {
        $request->loadMissing(['employee.position', 'employee.branchDetail', 'employeeByDtr.position', 'employeeByDtr.branchDetail', 'overtimeRecords', 'notedBy.position', 'approvedBy.position']);
        $employee = $request->employee ?: $request->employeeByDtr;
        abort_if(!$employee, 404, 'Employee record not found.');
        $settings = $this->settings((int) $employee->branch);
        $rows = $request->overtimeRecords->map(fn ($row) => [
            'date' => $this->date($row->ddate),
            'particulars' => $request->accomplish ?: $request->purpose,
            'time_out' => $this->time($row->outpm ?: $row->outam),
            'hours' => number_format((float) ($row->nohrs ?? 0), 2),
        ])->values();
        $totalHours = number_format((float) $request->overtimeRecords->sum('nohrs'), 2);
        $approver = $this->resolveClaimApprover($request);
        $defaultApproverPosition = $request->department_approver_source !== null
            ? 'DEPARTMENT APPROVER'
            : ($settings->request_template_type === 'template_a' ? 'GENERAL MANAGER' : 'OPERATIONS MANAGER');
        $approverPosition = PrintApproverPosition::label($approver, $defaultApproverPosition);

        return compact('request', 'employee', 'settings', 'rows', 'totalHours', 'approver', 'approverPosition');
    }

    private function resolveApprover(Ovtimereq $request): ?object
    {
        if ($request->department_approver_source !== null) {
            return $this->loggedApprover($request)
                ?: $request->approvedBy
                ?: $request->notedBy;
        }

        return $this->loggedApprover($request) ?: $request->approvedBy;
    }

    private function loggedApprover(Ovtimereq $request): ?object
    {
        return app(FilingApproverAuditResolver::class)->latestActor(
            'overtime_request_approval',
            'approve',
            'Approved employee overtime request: id=' . (int) $request->id . ',%'
        );
    }

    private function resolveClaimApprover(Ovtimereq $request): ?object
    {
        if ((string) ($request->hrrecclaim ?? '0') === '1') {
            return app(FilingApproverAuditResolver::class)->latestActor(
                'overtime_claim_approval',
                'approve',
                'Approved overtime claim: claim_id=' . (int) $request->id . ',%'
            ) ?: $this->resolveApprover($request);
        }

        return $this->resolveApprover($request);
    }

    private function requestRows(Ovtimereq $request): array
    {
        if ($request->segments->isNotEmpty()) {
            return $request->segments
                ->map(fn ($segment) => [
                    'date' => $this->date($segment->ot_start_at),
                    'particulars' => $request->purpose,
                    'time_out' => $this->time($segment->ot_end_at),
                    'hours' => number_format(
                        round($segment->ot_start_at->diffInMinutes($segment->ot_end_at) / 60, 2),
                        2
                    ),
                ])
                ->values()
                ->all();
        }

        $from = $request->dincfdate ?: $request->datefiling;
        $to = $request->dinctdate ?: $from;
        $hours = $this->requestedHours($request);

        return collect(CarbonPeriod::create($from, $to))->map(fn (Carbon $date) => [
            'date' => $date->format('m/d/Y'),
            'particulars' => $request->purpose,
            'time_out' => $this->time($request->ot_end_at ?: $request->pmout ?: $request->amout),
            'hours' => number_format($hours, 2),
        ])->all();
    }

    private function requestedHours(Ovtimereq $request): float
    {
        if ($request->ot_start_at && $request->ot_end_at) {
            return round($request->ot_start_at->diffInMinutes($request->ot_end_at) / 60, 2);
        }

        return (float) ($request->inchr ?? 0);
    }

    private function date($value): string
    {
        return $value ? Carbon::parse($value)->format('m/d/Y') : '';
    }

    private function time($value): string
    {
        return $value ? Carbon::parse($value)->format('h:i A') : '';
    }
}
