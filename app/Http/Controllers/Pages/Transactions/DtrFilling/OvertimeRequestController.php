<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\ComBranch;
use App\Models\Ovtime;
use App\Models\Ovtimerec;
use App\Models\Ovtimereq;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OvertimeRequestController extends Controller
{
    private const MODULE_KEY = 'dtr_filling_overtime_request';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('permission:view overtime request transaction')
            ->only([
                'index',
                'load',
                'approved',
                'showProcessModal',
                'benefitOptions',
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

        return view('pages.transaction.dtr_filling.overtime_request', ['branches' => ComBranch::orderBy('name')->get()]);
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $list = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid',
                'employeeByDtr:id,fname,mname,lname,dtrid',
                'approvedBy:id,fname,mname,lname',
            ])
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
                    'approver'       => $row->approvedBy?->full_name ?? '',
                    'am_in'          => $this->normalizeTime($row->amin),
                    'am_out'         => $this->normalizeTime($row->amout),
                    'pm_in'          => $this->normalizeTime($row->pmin),
                    'pm_out'         => $this->normalizeTime($row->pmout),
                    'inclusive_hrs'  => $this->resolveInclusiveHours($row),
                    'ot_start_at'    => optional($row->ot_start_at)?->format('Y-m-d\TH:i'),
                    'ot_end_at'      => optional($row->ot_end_at)?->format('Y-m-d\TH:i'),
                    'approved_payable_start_at' => optional($row->approved_payable_start_at)?->format('Y-m-d\TH:i'),
                    'approved_payable_end_at' => optional($row->approved_payable_end_at)?->format('Y-m-d\TH:i'),
                    'can_process'    => true,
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
                'employee:id,fname,mname,lname,dtrid',
                'employeeByDtr:id,fname,mname,lname,dtrid',
                'approvedBy:id,fname,mname,lname',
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
                    'approver'       => $row->approvedBy?->full_name ?? '',
                    'am_in'          => $this->normalizeTime($row->amin),
                    'am_out'         => $this->normalizeTime($row->amout),
                    'pm_in'          => $this->normalizeTime($row->pmin),
                    'pm_out'         => $this->normalizeTime($row->pmout),
                    'inclusive_hrs'  => $this->resolveInclusiveHours($row),
                    'ot_start_at'    => optional($row->ot_start_at)?->format('Y-m-d\TH:i'),
                    'ot_end_at'      => optional($row->ot_end_at)?->format('Y-m-d\TH:i'),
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

    public function showProcessModal(int $id): JsonResponse
    {
        $row = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid',
                'employeeByDtr:id,fname,mname,lname,dtrid',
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
                'approved_payable_start_at' => optional($row->approved_payable_start_at ?? $row->ot_start_at)?->format('Y-m-d\TH:i'),
                'approved_payable_end_at' => optional($row->approved_payable_end_at ?? $row->ot_end_at)?->format('Y-m-d\TH:i'),
                'manual_adjustment_reason' => $row->manual_adjustment_reason,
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

    public function process(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'benefit_id' => ['required', 'integer', 'exists:benefit,id'],
            'rate_per_hour' => ['required', 'numeric', 'min:0'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'am_in' => ['nullable', 'date_format:H:i'],
            'am_out' => ['nullable', 'date_format:H:i'],
            'pm_in' => ['nullable', 'date_format:H:i'],
            'pm_out' => ['nullable', 'date_format:H:i'],
            'approved_payable_start_at' => ['nullable', 'date'],
            'approved_payable_end_at' => ['nullable', 'date', 'after:approved_payable_start_at'],
            'manual_adjustment_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $row = Ovtimereq::query()
            ->with([
                'employee:id,ecode,fname,mname,lname,dtrid',
                'employeeByDtr:id,ecode,fname,mname,lname,dtrid',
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

        $approvedStart = $validated['approved_payable_start_at'] ?? null;
        $approvedEnd = $validated['approved_payable_end_at'] ?? null;
        $filedStart = optional($row->ot_start_at)?->format('Y-m-d H:i:s');
        $filedEnd = optional($row->ot_end_at)?->format('Y-m-d H:i:s');
        $approvedDiffers = $approvedStart && $approvedEnd
            && (
                Carbon::parse($approvedStart)->format('Y-m-d H:i:s') !== $filedStart
                || Carbon::parse($approvedEnd)->format('Y-m-d H:i:s') !== $filedEnd
            );
        if ($approvedDiffers && blank($validated['manual_adjustment_reason'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'manual_adjustment_reason' => 'Adjustment reason is required when approved payable OT time differs from filed OT time.',
            ]);
        }

        $inclusiveHours = $approvedStart && $approvedEnd
            ? round(Carbon::parse($approvedStart)->diffInMinutes(Carbon::parse($approvedEnd)) / 60, 3)
            : $this->calculateInclusiveHours(
                $validated['am_in'] ?? null,
                $validated['am_out'] ?? null,
                $validated['pm_in'] ?? null,
                $validated['pm_out'] ?? null
            );

        $employee = $row->employeeByDtr ?: $row->employee;
        $activity = '';

        DB::transaction(function () use ($row, $validated, $inclusiveHours, $benefit, $employee, $approvedStart, $approvedEnd, &$activity) {
            $ovtime = Ovtime::query()->create([
                'dtremid' => $row->emdtrid,
                'dfdate'  => $validated['date_from'],
                'dtdate'  => $validated['date_to'],
                'lpurpos' => $row->purpose,
                'inam'    => $validated['am_in'] ?? null,
                'outam'   => $validated['am_out'] ?? null,
                'inpm'    => $validated['pm_in'] ?? null,
                'outpm'   => $validated['pm_out'] ?? null,
                'ratehr'  => $validated['rate_per_hour'],
                'benifid' => $validated['benefit_id'],
                'otreq'   => $row->id,
            ]);

            $overtimeRecord = Ovtimerec::query()->create([
                'dtremid'  => $row->emdtrid,
                'ovtimeid' => $ovtime->id,
                'ddate'    => $validated['date_from'],
                'ftime'    => $validated['am_in'] ?? $validated['pm_in'] ?? '00:00',
                'ratehr'   => $validated['rate_per_hour'],
                'benifid'  => $validated['benefit_id'],
                'nohrs'    => $inclusiveHours,
                'inam'     => $validated['am_in'] ?? null,
                'outam'    => $validated['am_out'] ?? null,
                'inpm'     => $validated['pm_in'] ?? null,
                'outpm'    => $validated['pm_out'] ?? null,
                'otreq'    => $row->id,
            ]);

            $row->inchr = number_format($inclusiveHours, 3, '.', '');
            $row->amin = $validated['am_in'] ?? null;
            $row->amout = $validated['am_out'] ?? null;
            $row->pmin = $validated['pm_in'] ?? null;
            $row->pmout = $validated['pm_out'] ?? null;
            if ($approvedStart && $approvedEnd) {
                $row->approved_payable_start_at = Carbon::parse($approvedStart);
                $row->approved_payable_end_at = Carbon::parse($approvedEnd);
                $row->manual_adjustment_reason = trim((string) $validated['manual_adjustment_reason']);
                $row->manually_adjusted_by = auth()->user()?->employee_id;
                $row->manually_adjusted_at = now();
            }
            $row->hrrec = '1';
            $row->save();

            $this->fillScheduledPmOutForProcessedOt(
                (string) $row->emdtrid,
                (int) ($employee?->id ?? 0),
                $approvedStart ? Carbon::parse($approvedStart)->toDateString() : (string) $validated['date_from']
            );

            $activity = sprintf(
                'Processed overtime request: request_id=%d, employee=%s, benefit=%s, filing_date=%s, inclusive_date=%s, purpose=%s, target=%s, rate_per_hour=%s, inclusive_hours=%s, payable_start=%s, payable_end=%s, adjustment_reason=%s, overtime_id=%d, overtime_record_id=%d.',
                (int) $row->id,
                $this->formatEmployeeReference($employee, $row->emdtrid),
                $this->formatBenefitReference($benefit),
                $this->formatAuditValue($row->datefiling),
                $this->formatInclusiveDate($validated['date_from'], $validated['date_to']),
                $this->formatAuditValue($row->purpose),
                $this->formatAuditValue($row->targetacc),
                $this->formatDecimal((float) $validated['rate_per_hour']),
                $this->formatDecimal($inclusiveHours, 3),
                $this->formatAuditValue($approvedStart),
                $this->formatAuditValue($approvedEnd),
                $this->formatAuditValue($validated['manual_adjustment_reason'] ?? null),
                (int) $ovtime->id,
                (int) $overtimeRecord->id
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

    private function resolveInclusiveHours(Ovtimereq $row): string
    {
        if (! empty($row->inchr) && (float) $row->inchr > 0) {
            return number_format((float) $row->inchr, 3, '.', '');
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

    private function fillScheduledPmOutForProcessedOt(string $dtrid, int $employeeId, string $date): void
    {
        if ($dtrid === '' || $employeeId <= 0 || $date === '') {
            return;
        }

        $pmOut = $this->scheduledPmOutForDate($employeeId, $date);
        if ($pmOut === null || $pmOut === '00:00:00') {
            return;
        }

        foreach (['dtrrec', 'dtrrecprint'] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'pmout')) {
                continue;
            }

            DB::table($table)->updateOrInsert(
                ['emid' => $dtrid, 'dtrdate' => $date],
                ['pmout' => $pmOut]
            );
        }

        if (Schema::hasTable('evaltime') && Schema::hasColumn('evaltime', 'nlateoutpm')) {
            DB::table('evaltime')->updateOrInsert(
                ['emdtrid' => $dtrid, 'ddate' => $date],
                [
                    'nlateoutpm' => 0,
                    'nday' => date('D', strtotime($date)),
                ]
            );
        }
    }

    private function scheduledPmOutForDate(int $employeeId, string $date): ?string
    {
        if (! Schema::hasTable('emsched')) {
            return null;
        }

        $dayMap = [
            'Mon' => 1,
            'Tue' => 2,
            'Wed' => 3,
            'Thu' => 4,
            'Fri' => 5,
            'Sat' => 6,
            'Sun' => 7,
        ];

        $sday = $dayMap[date('D', strtotime($date))] ?? null;
        if ($sday === null) {
            return null;
        }

        $query = DB::table('emsched')
            ->where('emid', $employeeId)
            ->where('sday', $sday);

        if (Schema::hasColumn('emsched', 'effective_date')) {
            $query->where(function ($subQuery) use ($date) {
                $subQuery->whereNull('effective_date')
                    ->orWhereDate('effective_date', '<=', $date);
            })
                ->orderByRaw('CASE WHEN effective_date IS NULL THEN 0 ELSE 1 END DESC')
                ->orderByDesc('effective_date');
        }

        if (Schema::hasColumn('emsched', 'end_date')) {
            $query->where(function ($subQuery) use ($date) {
                $subQuery->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $date);
            });
        }

        $row = $query->first();
        if (! $row || blank($row->soutpm ?? null)) {
            return null;
        }

        $timestamp = strtotime((string) $row->soutpm);
        return $timestamp === false ? null : date('H:i:s', $timestamp);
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
