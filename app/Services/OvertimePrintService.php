<?php

namespace App\Services;

use App\Models\OvertimePrintSetting;
use App\Models\Ovtimereq;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class OvertimePrintService
{
    private const DEFAULTS = [
        'request_template_type' => 'template_a',
        'request_copy_count' => 4,
        'claim_copy_count' => 2,
        'company_name' => 'A&D GROUP INC.',
        'show_logo' => true,
        'auto_print' => false,
    ];

    public function settings(int $branchId): OvertimePrintSetting
    {
        return OvertimePrintSetting::firstOrCreate(['branch_id' => $branchId], self::DEFAULTS);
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

    public function requestPayload(Ovtimereq $request): array
    {
        $request->loadMissing(['employee.position', 'employee.branchDetail', 'employeeByDtr.position', 'employeeByDtr.branchDetail', 'notedBy.position', 'approvedBy.position', 'segments']);
        $employee = $request->employee ?: $request->employeeByDtr;
        abort_if(!$employee, 404, 'Employee record not found.');
        $settings = $this->settings((int) $employee->branch);
        $rows = $this->requestRows($request);
        $approver = $this->resolveApprover($request);
        $defaultApproverPosition = $request->department_approver_source !== null
            ? 'DEPARTMENT APPROVER'
            : ($settings->request_template_type === 'template_a' ? 'GENERAL MANAGER' : 'OPERATIONS MANAGER');
        $approverPosition = PrintApproverPosition::label($approver, $defaultApproverPosition);

        return compact('request', 'employee', 'settings', 'rows', 'approver', 'approverPosition');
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
