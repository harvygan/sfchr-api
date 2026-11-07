<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\Ovtime;
use App\Models\Ovtimerec;
use App\Models\Ovtimereq;
use App\Services\DTR\OvertimeBenefitSuggestionService;
use App\Services\DTR\OvertimeRegularScheduleService;
use App\Services\Payroll\OvertimeComputationService;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OvertimeRequestController extends Controller
{
    private const MODULE_KEY = 'dtr_filling_overtime_request';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly OvertimeBenefitSuggestionService $overtimeBenefitSuggestionService,
        private readonly OvertimeRegularScheduleService $overtimeRegularScheduleService,
        private readonly OvertimeComputationService $overtimeComputationService
    ) {
        $this->middleware('permission:view overtime request transaction')
            ->only([
                'index',
                'load',
                'approved',
                'showProcessModal',
                'benefitOptions',
                'holidayRates',
            ]);

        $this->middleware('permission:process overtime request transaction')
            ->only([
                'process',
            ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed overtime request processing page for pending and processed overtime requests.'
        );

        return view('pages.transaction.dtr_filling.overtime_request', [
            'branches' => ComBranch::query()->orderBy('name')->get(['id', 'name']),
            'departments' => DepartmentModel::query()->orderBy('name')->get(['id', 'combranch', 'name']),
        ]);
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from'       => ['nullable', 'date'],
            'to'         => ['nullable', 'date', 'after_or_equal:from'],
            'status'     => ['nullable', 'in:department_approver,selected_approver,approved,deleted'],
            'branch'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department' => ['nullable', 'integer', 'exists:comoffice,id'],
        ]);

        $list = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
                'employeeByDtr:id,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
                'notedBy:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'segments',
            ])
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->when(($validated['status'] ?? null) !== null, function ($query) use ($validated): void {
                $this->applyStatusFilter($query, $validated['status']);
            })
            ->when(($validated['status'] ?? null) === null, function ($query): void {
                // The unified list includes both ready and already processed rows.
                // Existing process authorization is still enforced by process().
            })
            ->when(! empty($validated['branch']) || ! empty($validated['department']), function ($query) use ($validated): void {
                $query->whereHas('employee', function ($employeeQuery) use ($validated): void {
                    if (! empty($validated['branch'])) {
                        $employeeQuery->where('branch', (int) $validated['branch']);
                    }
                    if (! empty($validated['department'])) {
                        $employeeQuery->where('dept', (int) $validated['department']);
                    }
                });
            })
            ->when(! empty($validated['from']), function ($query) use ($validated) {
                $query->where('datefiling', '>=', $validated['from']);
            })
            ->when(! empty($validated['to']), function ($query) use ($validated) {
                $query->where('datefiling', '<=', $validated['to']);
            })
            ->orderByDesc('datefiling')
            ->orderByDesc('id')
            ->get()
            ->map(function (Ovtimereq $row) {
                return [
                    'id'             => (int) $row->id,
                    'name'           => $row->employeeByDtr?->full_name ?: $row->employee?->full_name ?: '',
                    'filing_date'    => $row->datefiling,
                    'inclusive_from' => $row->dincfdate,
                    'inclusive_to'   => $row->dinctdate,
                    'inclusive_date' => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                    'purpose'        => $row->purpose ?? '',
                    'target'         => $row->targetacc ?? '',
                    'approver'       => $row->department_approver_source !== null
                        ? ($row->notedBy?->full_name ?? '')
                        : ($row->approvedBy?->full_name ?? ''),
                    'am_in'          => $this->normalizeTime($row->amin),
                    'am_out'         => $this->normalizeTime($row->amout),
                    'pm_in'          => $this->normalizeTime($row->pmin),
                    'pm_out'         => $this->normalizeTime($row->pmout),
                    'inclusive_hrs'  => $this->resolveInclusiveHours($row),
                    'ot_start_at'    => optional($row->ot_start_at)?->format('Y-m-d\TH:i'),
                    'ot_end_at'      => optional($row->ot_end_at)?->format('Y-m-d\TH:i'),
                    'segments'       => $this->formatSegments($row),
                    'approved_payable_start_at' => optional($row->approved_payable_start_at)?->format('Y-m-d\TH:i'),
                    'approved_payable_end_at' => optional($row->approved_payable_end_at)?->format('Y-m-d\TH:i'),
                    'status'         => $this->resolveStatus($row),
                    'processing_status' => $this->processingStatus($row),
                    'can_process'    => $this->canProcess($row),
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => ['list' => $list],
        ]);
    }

    public function approved(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $list = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
                'employeeByDtr:id,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
                'notedBy:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'segments',
            ])
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->where('hrrec', '1')
            ->when(! empty($validated['from']), function ($query) use ($validated) {
                $query->where('datefiling', '>=', $validated['from']);
            })
            ->when(! empty($validated['to']), function ($query) use ($validated) {
                $query->where('datefiling', '<=', $validated['to']);
            })
            ->orderByDesc('datefiling')
            ->orderByDesc('id')
            ->get()
            ->map(function (Ovtimereq $row) {
                return [
                    'id'             => (int) $row->id,
                    'name'           => $row->employeeByDtr?->full_name ?: $row->employee?->full_name ?: '',
                    'filing_date'    => $row->datefiling,
                    'inclusive_from' => $row->dincfdate,
                    'inclusive_to'   => $row->dinctdate,
                    'inclusive_date' => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                    'purpose'        => $row->purpose ?? '',
                    'target'         => $row->targetacc ?? '',
                    'approver'       => $row->department_approver_source !== null
                        ? ($row->notedBy?->full_name ?? '')
                        : ($row->approvedBy?->full_name ?? ''),
                    'am_in'          => $this->normalizeTime($row->amin),
                    'am_out'         => $this->normalizeTime($row->amout),
                    'pm_in'          => $this->normalizeTime($row->pmin),
                    'pm_out'         => $this->normalizeTime($row->pmout),
                    'inclusive_hrs'  => $this->resolveInclusiveHours($row),
                    'ot_start_at'    => optional($row->ot_start_at)?->format('Y-m-d\TH:i'),
                    'ot_end_at'      => optional($row->ot_end_at)?->format('Y-m-d\TH:i'),
                    'segments'       => $this->formatSegments($row),
                    'approved_payable_start_at' => optional($row->approved_payable_start_at)?->format('Y-m-d\TH:i'),
                    'approved_payable_end_at' => optional($row->approved_payable_end_at)?->format('Y-m-d\TH:i'),
                    'can_process'    => false,
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => ['list' => $list],
        ]);
    }

    private function applyStatusFilter($query, string $status): void
    {
        match ($status) {
            'deleted' => $query->where('delclaim', '1'),
            'approved' => $this->whereNotOne($query, 'delclaim')->where('appreq', '1'),
            'department_approver' => $this->whereNotOne(
                $this->whereNotOne($query, 'delclaim'),
                'appreq'
            )->whereNotNull('department_approver_source'),
            'selected_approver' => $this->whereNotOne(
                $this->whereNotOne($query, 'delclaim'),
                'appreq'
            )->whereNull('department_approver_source'),
            default => null,
        };
    }

    private function whereNotOne($query, string $column)
    {
        return $query->where(function ($valueQuery) use ($column): void {
            $valueQuery->whereNull($column)->orWhere($column, '!=', '1');
        });
    }

    private function resolveStatus(Ovtimereq $row): string
    {
        if ((int) ($row->delclaim ?? 0) === 1) {
            return 'Deleted';
        }

        if ((int) ($row->appreq ?? 0) === 1) {
            return 'Approved';
        }

        return $row->department_approver_source !== null
            ? 'For approval of Department Approver'
            : 'For approval of selected approver';
    }

    private function processingStatus(Ovtimereq $row): string
    {
        if ((int) ($row->delclaim ?? 0) === 1) {
            return 'Deleted';
        }

        if ((int) ($row->hrrec ?? 0) === 1) {
            return 'Processed';
        }

        return $this->canProcess($row) ? 'Ready for processing' : 'Awaiting approval';
    }

    private function canProcess(Ovtimereq $row): bool
    {
        return (int) ($row->appreq ?? 0) === 1
            && (int) ($row->delclaim ?? 0) !== 1
            && (int) ($row->hrrec ?? 0) !== 1;
    }

    public function showProcessModal(int $id): JsonResponse
    {
        $row = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
                'employeeByDtr:id,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
                'segments',
            ])
            ->where('id', $id)
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->where(function ($query) {
                $query->whereNull('hrrec')
                    ->orWhere('hrrec', '0');
            })
            ->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already processed.',
            ], 404);
        }

        $employee = $row->employeeByDtr ?: $row->employee;
        $benefitSuggestion = $employee
            ? $this->overtimeBenefitSuggestionService->suggest(
                $employee,
                $this->requestRanges($row),
                $row->dincfdate,
                $row->dinctdate
            )
            : null;

        return response()->json([
            'status' => true,
            'data'   => [
                'id'             => (int) $row->id,
                'employee_name'  => $row->employeeByDtr?->full_name ?: $row->employee?->full_name ?: '',
                'purpose'        => $row->purpose ?? '',
                'date_from'      => $row->dincfdate,
                'date_to'        => $row->dinctdate,
                'am_in'          => $this->normalizeTime($row->amin),
                'am_out'         => $this->normalizeTime($row->amout),
                'pm_in'          => $this->normalizeTime($row->pmin),
                'pm_out'         => $this->normalizeTime($row->pmout),
                'inclusive_hrs'  => $this->resolveInclusiveHours($row),
                'emdtrid'        => $row->emdtrid,
                'ot_start_at'    => optional($row->ot_start_at)?->format('Y-m-d\TH:i'),
                'ot_end_at'      => optional($row->ot_end_at)?->format('Y-m-d\TH:i'),
                'segments'       => $this->formatSegments($row),
                'approved_payable_start_at' => optional($row->approved_payable_start_at ?? $row->ot_start_at)?->format('Y-m-d\TH:i'),
                'approved_payable_end_at' => optional($row->approved_payable_end_at ?? $row->ot_end_at)?->format('Y-m-d\TH:i'),
                'manual_adjustment_reason' => $row->manual_adjustment_reason,
                'benefit_suggestion' => $benefitSuggestion,
            ],
        ]);
    }

    public function benefitOptions(): JsonResponse
    {
        $rows = BenefitModel::query()
            ->where('typebeni', 2)
            ->orderBy('name')
            ->get()
            ->map(function (BenefitModel $benefit) {
                return [
                    'id'       => (int) $benefit->id,
                    'name'     => $benefit->name ?? '',
                    'ratebeni' => $benefit->ratebeni ?? '',
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function holidayRates(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'request_id' => ['required', 'integer', 'exists:ovtimereq,id'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
        ]);

        $row = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
                'employeeByDtr:id,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
            ])
            ->whereKey((int) $validated['request_id'])
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->first();

        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Overtime request not found.'], 404);
        }

        $employee = $row->employeeByDtr ?: $row->employee;
        if (! $employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found.'], 404);
        }

        $holidays = collect();
        $cursor = Carbon::parse($validated['date_from'])->startOfDay();
        $end = Carbon::parse($validated['date_to'])->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $details = $this->overtimeComputationService->holidayRateDetails(
                $employee,
                $cursor->toDateString()
            );

            if ($details !== null) {
                $holidays->push([
                    'date' => $cursor->toDateString(),
                    'name' => $details['holiday_name'] ?? 'Holiday',
                    'type' => $details['holiday_type'] ?? null,
                    'rate_percent' => (float) ($details['rate_percent'] ?? 0),
                    'holiday_percentage' => (float) ($details['holiday_percentage'] ?? 0),
                    'rest_day_percentage' => (float) ($details['rest_day_percentage'] ?? 0),
                ]);
            }

            $cursor->addDay();
        }

        $rates = $holidays->pluck('rate_percent')->unique()->values();

        return response()->json([
            'status' => true,
            'data' => [
                'holidays' => $holidays->values(),
                'holiday_rate_percent' => $rates->count() === 1 ? (float) $rates->first() : null,
                'can_use_holiday_rate' => $holidays->isNotEmpty() && $rates->count() === 1,
            ],
        ]);
    }

    public function process(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'benefit_id' => ['required', 'integer', 'exists:benefit,id'],
            'rate_per_hour' => ['required', 'numeric', 'min:0'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'use_holiday_rate' => ['nullable', 'boolean'],
            'approved_payable_segments' => ['required', 'array', 'min:1'],
            'approved_payable_segments.*.start' => ['required', 'date'],
            'approved_payable_segments.*.end' => ['required', 'date'],
            'manual_adjustment_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $row = Ovtimereq::query()
            ->with([
                'employee:id,ecode,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
                'employeeByDtr:id,ecode,fname,mname,lname,dtrid,branch,work_category,holiday_pay_eligible',
                'segments',
            ])
            ->where('id', $id)
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->where(function ($query) {
                $query->whereNull('hrrec')
                    ->orWhere('hrrec', '0');
            })
            ->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already processed.',
            ], 404);
        }

        $benefit = BenefitModel::query()
            ->select('id', 'code', 'name')
            ->findOrFail($validated['benefit_id']);

        $employee = $row->employeeByDtr ?: $row->employee;

        if ($request->boolean('use_holiday_rate')) {
            $holidayRate = $this->resolveHolidayRateForRange(
                $employee,
                $validated['date_from'],
                $validated['date_to']
            );

            if ($holidayRate === null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'use_holiday_rate' => 'A single usable holiday rate could not be found for the selected date range.',
                ]);
            }

            $validated['rate_per_hour'] = $holidayRate;
        }

        $payableRanges = $this->validatedPayableRanges($validated['approved_payable_segments'] ?? []);
        if ($employee) {
            $payableRanges = $this->overtimeRegularScheduleService->clipRangesOutsideRegularSchedule($employee, $payableRanges);
        }

        if ($payableRanges === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'approved_payable_segments' => 'The approved payable OT time is within the employee regular schedule. Regular paytime cannot be processed as overtime.',
            ]);
        }

        $filedRanges = $this->requestRanges($row);
        $filedPayableRanges = $employee
            ? $this->overtimeRegularScheduleService->clipRangesOutsideRegularSchedule($employee, $filedRanges)
            : $filedRanges;
        $approvedDiffers = $this->rangeSummary($payableRanges) !== $this->rangeSummary($filedPayableRanges);
        if ($approvedDiffers && blank($validated['manual_adjustment_reason'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'manual_adjustment_reason' => 'Adjustment reason is required when approved payable OT time differs from filed OT time.',
            ]);
        }

        $inclusiveHours = $this->rangeHours($payableRanges);
        $activity = '';

        DB::transaction(function () use ($row, $validated, $inclusiveHours, $benefit, $employee, $approvedDiffers, $payableRanges, &$activity) {
            $firstRange = $payableRanges[0];

            $ovtime = Ovtime::query()->create([
                'dtremid' => $row->emdtrid,
                'dfdate'  => $validated['date_from'],
                'dtdate'  => $validated['date_to'],
                'lpurpos' => $row->purpose,
                'inam'    => null,
                'outam'   => null,
                'inpm'    => $firstRange['start']->format('H:i:s'),
                'outpm'   => $firstRange['end']->format('H:i:s'),
                'ratehr'  => $validated['rate_per_hour'],
                'benifid' => $validated['benefit_id'],
                'otreq'   => $row->id,
            ]);

            $overtimeRecordIds = [];
            foreach ($payableRanges as $range) {
                $overtimeRecord = Ovtimerec::query()->create([
                    'dtremid'  => $row->emdtrid,
                    'ovtimeid' => $ovtime->id,
                    'ddate'    => $range['start']->toDateString(),
                    'ftime'    => $range['start']->format('H:i:s'),
                    'ratehr'   => $validated['rate_per_hour'],
                    'benifid'  => $validated['benefit_id'],
                    'nohrs'    => round($range['start']->diffInMinutes($range['end']) / 60, 3),
                    'inam'     => null,
                    'outam'    => null,
                    'inpm'     => $range['start']->format('H:i:s'),
                    'outpm'    => $range['end']->format('H:i:s'),
                    'otreq'    => $row->id,
                ]);

                $overtimeRecordIds[] = (int) $overtimeRecord->id;
            }

            $row->inchr = number_format($inclusiveHours, 3, '.', '');
            $row->amin = null;
            $row->amout = null;
            $row->pmin = null;
            $row->pmout = null;
            $row->approved_payable_start_at = $firstRange['start'];
            $row->approved_payable_end_at = $firstRange['end'];
            if ($approvedDiffers) {
                $row->manual_adjustment_reason = trim((string) $validated['manual_adjustment_reason']);
                $row->manually_adjusted_by = auth()->user()?->employee_id;
                $row->manually_adjusted_at = now();
            }
            $row->hrrec = '1';
            $row->save();

            $activity = sprintf(
                'Processed overtime request: request_id=%d, employee=%s, benefit=%s, filing_date=%s, inclusive_date=%s, purpose=%s, target=%s, rate_per_hour=%s, inclusive_hours=%s, payable_start=%s, payable_end=%s, adjustment_reason=%s, overtime_id=%d, overtime_record_ids=%s.',
                (int) $row->id,
                $this->formatEmployeeReference($employee, $row->emdtrid),
                $this->formatBenefitReference($benefit),
                $this->formatAuditValue($row->datefiling),
                $this->formatInclusiveDate($validated['date_from'], $validated['date_to']),
                $this->formatAuditValue($row->purpose),
                $this->formatAuditValue($row->targetacc),
                $this->formatDecimal((float) $validated['rate_per_hour']),
                $this->formatDecimal($inclusiveHours, 3),
                $this->formatAuditValue($firstRange['start']->format('Y-m-d H:i:s')),
                $this->formatAuditValue($firstRange['end']->format('Y-m-d H:i:s')),
                $this->formatAuditValue($validated['manual_adjustment_reason'] ?? null),
                (int) $ovtime->id,
                implode(',', $overtimeRecordIds)
            );
        });

        $this->logActivity(
            actionKey: 'update',
            activity: $activity,
            employeeId: $employee?->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Overtime request processed successfully.',
        ]);
    }

    private function resolveHolidayRateForRange(?object $employee, string $dateFrom, string $dateTo): ?float
    {
        if (! $employee) {
            return null;
        }

        $rates = collect();
        $cursor = Carbon::parse($dateFrom)->startOfDay();
        $end = Carbon::parse($dateTo)->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $details = $this->overtimeComputationService->holidayRateDetails(
                $employee,
                $cursor->toDateString()
            );

            if ($details !== null) {
                $rates->push((float) ($details['rate_percent'] ?? 0));
            }

            $cursor->addDay();
        }

        $rates = $rates->unique()->values();

        return $rates->count() === 1 ? (float) $rates->first() : null;
    }

    private function formatInclusiveDate(?string $from, ?string $to): string
    {
        if (blank($from) && blank($to)) {
            return '';
        }

        if ($from === $to || blank($to)) {
            return (string) $from;
        }

        return $from . ' - ' . $to;
    }

    private function formatSegments(Ovtimereq $request): array
    {
        $segments = $request->relationLoaded('segments') ? $request->segments : collect();

        if ($segments->isNotEmpty()) {
            return $segments
                ->map(fn ($segment) => [
                    'start' => optional($segment->ot_start_at)?->format('Y-m-d\TH:i'),
                    'end' => optional($segment->ot_end_at)?->format('Y-m-d\TH:i'),
                ])
                ->filter(fn ($segment) => ! empty($segment['start']) && ! empty($segment['end']))
                ->values()
                ->all();
        }

        if ($request->ot_start_at && $request->ot_end_at) {
            return [[
                'start' => $request->ot_start_at->format('Y-m-d\TH:i'),
                'end' => $request->ot_end_at->format('Y-m-d\TH:i'),
            ]];
        }

        return [];
    }

    private function requestRanges(Ovtimereq $request): array
    {
        $segments = $request->relationLoaded('segments') ? $request->segments : collect();

        if ($segments->isNotEmpty()) {
            return $segments
                ->map(function ($segment) {
                    if (empty($segment->ot_start_at) || empty($segment->ot_end_at)) {
                        return null;
                    }

                    return [
                        'start' => Carbon::parse($segment->ot_start_at),
                        'end' => Carbon::parse($segment->ot_end_at),
                    ];
                })
                ->filter()
                ->values()
                ->all();
        }

        if ($request->ot_start_at && $request->ot_end_at) {
            return [[
                'start' => Carbon::parse($request->ot_start_at),
                'end' => Carbon::parse($request->ot_end_at),
            ]];
        }

        return [];
    }

    private function validatedPayableRanges(array $rows): array
    {
        $ranges = [];

        foreach (array_values($rows) as $index => $row) {
            $start = Carbon::parse($row['start'] ?? null);
            $end = Carbon::parse($row['end'] ?? null);

            if ($end->lessThanOrEqualTo($start)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "approved_payable_segments.$index.end" => 'Approved payable end must be after the start date/time.',
                ]);
            }

            $ranges[] = [
                'start' => $start,
                'end' => $end,
            ];
        }

        if ($ranges === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'approved_payable_segments' => 'At least one approved payable OT time range is required.',
            ]);
        }

        return $ranges;
    }

    private function rangeHours(array $ranges): float
    {
        $minutes = 0;

        foreach ($ranges as $range) {
            $minutes += $range['start']->diffInMinutes($range['end']);
        }

        return round($minutes / 60, 3);
    }

    private function rangeSummary(array $ranges): string
    {
        return collect($ranges)
            ->map(fn ($range) => $range['start']->format('Y-m-d H:i:s') . ' to ' . $range['end']->format('Y-m-d H:i:s'))
            ->implode('; ');
    }

    private function resolveInclusiveHours(Ovtimereq $row): string
    {
        if (! empty($row->inchr) && (float) $row->inchr > 0) {
            return number_format((float) $row->inchr, 3, '.', '');
        }

        $hours = $this->rangeHours($this->requestRanges($row));
        if ($hours > 0) {
            return number_format($hours, 3, '.', '');
        }

        $hours = $this->calculateInclusiveHours(
            $this->normalizeTime($row->amin),
            $this->normalizeTime($row->amout),
            $this->normalizeTime($row->pmin),
            $this->normalizeTime($row->pmout)
        );

        return number_format($hours, 3, '.', '');
    }

    private function calculateInclusiveHours(
        ?string $amIn,
        ?string $amOut,
        ?string $pmIn,
        ?string $pmOut
    ): float {
        $totalMinutes = 0;
        $totalMinutes += $this->timeDiffInMinutes($amIn, $amOut);
        $totalMinutes += $this->timeDiffInMinutes($pmIn, $pmOut);

        return $totalMinutes > 0 ? round($totalMinutes / 60, 3) : 0.000;
    }

    private function timeDiffInMinutes(?string $start, ?string $end): int
    {
        if (blank($start) || blank($end)) {
            return 0;
        }

        try {
            [$startHour, $startMinute] = array_map('intval', explode(':', substr($start, 0, 5)));
            [$endHour, $endMinute] = array_map('intval', explode(':', substr($end, 0, 5)));

            $startTotal = ($startHour * 60) + $startMinute;
            $endTotal = ($endHour * 60) + $endMinute;

            return max(0, $endTotal - $startTotal);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function normalizeTime(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return substr((string) $value, 0, 5);
    }

    private function formatEmployeeReference(?object $employee, ?int $fallbackDtrId = null): string
    {
        if ($employee === null) {
            return sprintf(
                'id=null, dtrid=%s, ecode=Unknown, name=Unknown',
                $this->formatAuditValue($fallbackDtrId)
            );
        }

        return sprintf(
            'id=%d, dtrid=%s, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->dtrid ?? null),
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($employee->full_name ?? $this->buildEmployeeName($employee))
        );
    }

    private function buildEmployeeName(object $employee): string
    {
        $last = trim((string) ($employee->lname ?? ''));
        $first = trim((string) ($employee->fname ?? ''));
        $middle = trim((string) ($employee->mname ?? ''));

        $given = trim($first . ' ' . $middle);

        if ($last !== '' && $given !== '') {
            return $last . ', ' . $given;
        }

        return trim($last . ' ' . $given);
    }

    private function formatBenefitReference(BenefitModel $benefit): string
    {
        return sprintf(
            'id=%d, code=%s, name=%s',
            (int) $benefit->id,
            $this->formatAuditValue($benefit->code),
            $this->formatAuditValue($benefit->name)
        );
    }

    private function formatDecimal(float $value, int $precision = 2): string
    {
        return number_format($value, $precision, '.', '');
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so overtime request actions still work.
        }
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
