<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Services\OfficialBusinessPrintService;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EmployeeOfficialBusinessController extends Controller
{
    private const MODULE_KEY = 'filling_official_business';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly OfficialBusinessPrintService $printService,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
        $this->middleware('permission:view employee official business')->only([
            'index',
            'list',
            'show',
        ]);

        $this->middleware('permission:employee filling official business')->only([
            'store',
            'delete',
        ]);

        $this->middleware('permission:employee official business print')->only([
            'print',
        ]);

    }

    private const TYPE_OFFICIAL_BUSINESS = 1;

    public function index(): View
    {

        $employee = $this->currentEmployee();
        $branches = ComBranch::query()->orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::query()->orderBy('name')->get(['id', 'name']);

        $this->writeActivityLog(
            activity: 'Viewed employee official business filing page: employee=' . $this->formatEmployeeReference($employee) . '.',
            employeeId: (int) $employee->id
        );

        return view('pages.employee_page.filling.official_business.index', [
            'employeeId'     => $employee->id,
            'employeeName'   => $employee->full_name,
            'supervisorId'   => $employee->supervisor?->id,
            'supervisorName' => $employee->supervisor?->full_name,
            'branches'       => $branches,
            'departments'    => $departments,
        ]);
    }

    public function list(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $employee = $this->currentEmployee();

        $query = OBTime::query()
            ->officialBusiness()
            ->with(['employee', 'notedEmployee', 'supervisor', 'dailyRecords'])
            ->where('dtremid', $employee->dtrid);

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $rows = $query
            ->orderByDesc('id')
            ->get()
            ->map(function (OBTime $row) {
                return [
                    'id'            => $row->id,
                    'employee_name' => $row->employee?->full_name ?? '',
                    'filing_date'   => optional($row->filingdate)->format('Y-m-d'),
                    'purpose'       => $row->lpurpos,
                    'destination_from' => $row->destination_from,
                    'destination'   => $row->placevisit,
                    'travel_from'   => optional($row->dfdate)->format('Y-m-d'),
                    'travel_to'     => optional($row->dtdate)->format('Y-m-d'),
                    'am_in'         => $this->listScheduleValue($row, 'tinam'),
                    'am_out'        => $this->listScheduleValue($row, 'toutam'),
                    'pm_in'         => $this->listScheduleValue($row, 'tinpm'),
                    'pm_out'        => $this->listScheduleValue($row, 'toutpm'),
                    'noted_by_id'   => $row->noteid,
                    'noted_by'      => $row->notedEmployee?->full_name ?? '',
                    'is_payrollable' => (bool) $row->is_payrollable,
                    'allowance_type' => $row->allowance_type ?? 'none',
                    'allowance_rate' => $row->allowance_rate,
                    'allowance_days' => $row->allowance_days,
                    'allowance_amount' => $row->allowance_amount,
                    'allowance_remarks' => $row->allowance_remarks,
                    'reason'        => $row->disapproval_reason ?? '',
                    'status'        => $this->resolveStatus($row),
                    'can_edit'      => $this->canEdit($row),
                    'can_delete'    => $this->canDelete($row),
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);

        // Resolve the logged-in employee first so this endpoint remains inside
        // the Employee Pages context and does not use the Back Office report
        // employee endpoint.
        $this->currentEmployee();

        $rows = DB::table('employee as e')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->selectRaw("\n                e.id,\n                e.ecode as code,\n                TRIM(CONCAT(COALESCE(e.lname,''), ', ', COALESCE(e.fname,''), IFNULL(CONCAT(' ', e.mname), ''))) as employee_name,\n                p.title as designation,\n                d.name as department_name,\n                b.name as branch_name\n            ")
            ->when($request->filled('branch_id'), fn ($query) => $query->where('e.branch', $request->integer('branch_id')))
            ->when($request->filled('department_id'), fn ($query) => $query->where('e.dept', $request->integer('department_id')))
            ->orderBy('e.lname')
            ->limit(2000)
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function show(int $id): JsonResponse
    {

        $employee = $this->currentEmployee();

        $row = OBTime::query()
            ->officialBusiness()
            ->with(['employee', 'notedEmployee', 'dailyRecords', 'officialBusinessItineraries'])
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'id'            => $row->id,
                'employee_name' => $row->employee?->full_name ?? '',
                'filing_date'   => optional($row->filingdate)->format('Y-m-d'),
                'purpose'       => $row->lpurpos,
                'destination_from' => $row->destination_from,
                'destination'   => $row->placevisit,
                'travel_from'   => optional($row->dfdate)->format('Y-m-d'),
                'travel_to'     => optional($row->dtdate)->format('Y-m-d'),
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'daily_schedules' => $this->dailySchedulePayload($row),
                'itineraries'   => $this->itineraryPayload($row),
                'noted_by_id'   => $row->noteid,
                'noted_by'      => $row->notedEmployee?->full_name ?? '',
                'is_payrollable' => (bool) $row->is_payrollable,
                'allowance_type' => $row->allowance_type ?? 'none',
                'allowance_rate' => $row->allowance_rate,
                'allowance_days' => $row->allowance_days,
                'allowance_amount' => $row->allowance_amount,
                'allowance_remarks' => $row->allowance_remarks,
                'reason'        => $row->disapproval_reason ?? '',
                'status'        => $this->resolveStatus($row),
                'can_edit'      => $this->canEdit($row),
                'can_delete'    => $this->canDelete($row),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'id'           => ['nullable', 'integer', 'exists:obtime,id'],
            'filing_date'  => ['required', 'date'],
            'purpose'      => ['required', 'string', 'max:1000'],
            'travel_from'  => ['required', 'date'],
            'travel_to'    => ['required', 'date', 'after_or_equal:travel_from'],
            'daily_schedules' => ['required', 'array', 'min:1'],
            'daily_schedules.*.date' => ['required', 'date_format:Y-m-d'],
            'daily_schedules.*.am_in' => ['nullable', 'date_format:H:i'],
            'daily_schedules.*.am_out' => ['nullable', 'date_format:H:i'],
            'daily_schedules.*.pm_in' => ['nullable', 'date_format:H:i'],
            'daily_schedules.*.pm_out' => ['nullable', 'date_format:H:i'],
            'itineraries' => ['required', 'array', 'min:1'],
            'itineraries.*.date' => ['required', 'date_format:Y-m-d'],
            'itineraries.*.origin' => ['required', 'string', 'max:500'],
            'itineraries.*.destination' => ['required', 'string', 'max:500'],
            'noted_by_id'  => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
        ]);

        [$dailySchedules, $itinerariesByDate] = $this->validateDailyPlan($validated);
        $firstTravelDate = Carbon::parse($validated['travel_from'])->toDateString();
        $firstRoute = $itinerariesByDate[$firstTravelDate][0];
        $firstSchedule = $dailySchedules[$firstTravelDate];

        // Per diem is assigned by the approver, never by the employee filing the request.
        $allowancePayload = $this->computedAllowancePayload(['is_payrollable' => false]);

        $employee = $this->currentEmployee();

        $legacyRecord = !empty($validated['id'])
            ? OBTime::query()->officialBusiness()->where('id', $validated['id'])->where('dtremid', $employee->dtrid)->firstOrFail()
            : null;
        [$notedById, $approverSource] = $legacyRecord && $legacyRecord->department_approver_source === null
            ? [(int) ($legacyRecord->noteid ?? 0), null]
            : $this->resolveDepartmentApprover($employee, $validated);

        $originalSummary = null;

        if (!empty($validated['id'])) {
            $existingRecord = OBTime::query()
                ->officialBusiness()
                ->with(['employee', 'notedEmployee'])
                ->where('id', $validated['id'])
                ->where('dtremid', $employee->dtrid)
                ->firstOrFail();

            if (!$this->canEdit($existingRecord)) {
                abort(422, 'This official business record can no longer be edited.');
            }

            $originalSummary = $this->officialBusinessAuditSummary($existingRecord, $employee);
        }

        $ob = DB::transaction(function () use ($validated, $dailySchedules, $itinerariesByDate, $firstRoute, $firstSchedule, $employee, $notedById, $approverSource, $allowancePayload): OBTime {
            if (!empty($validated['id'])) {
                $ob = OBTime::query()
                    ->officialBusiness()
                    ->where('id', $validated['id'])
                    ->where('dtremid', $employee->dtrid)
                    ->firstOrFail();

                if (!$this->canEdit($ob)) {
                    abort(422, 'This official business record can no longer be edited.');
                }
            } else {
                $ob = new OBTime();
                $ob->typerec = self::TYPE_OFFICIAL_BUSINESS;
                $ob->dtremid = $employee->dtrid;
                if (Schema::hasColumn('obtime', 'branch_id_at_filing')) {
                    $branchIdAtFiling = $employee->branchDetail?->getKey();
                    $ob->branch_id_at_filing = $branchIdAtFiling === null ? null : (int) $branchIdAtFiling;
                }
                $ob->aplv = 2;
                $ob->klev = 0;
                $ob->obtype = 0;
                $ob->emreq = 1;
                $ob->superid = 0;
                $ob->saplv = 1;
                $ob->approvid = 0;
                $ob->approapp = 0;
                $ob->leavefile = 0;
                $ob->leavefileapp = 0;
            }

            $ob->filingdate = $validated['filing_date'];
            $ob->dfdate = $validated['travel_from'];
            $ob->dtdate = $validated['travel_to'];
            $ob->lpurpos = trim($validated['purpose']);
            // Keep the legacy parent fields populated for existing list/report consumers.
            $ob->destination_from = $firstRoute['origin'];
            $ob->placevisit = $firstRoute['destination'];
            $ob->tinam = $this->dbTime($firstSchedule['am_in']);
            $ob->toutam = $this->dbTime($firstSchedule['am_out']);
            $ob->tinpm = $this->dbTime($firstSchedule['pm_in']);
            $ob->toutpm = $this->dbTime($firstSchedule['pm_out']);
            $ob->noday = $this->computeNumberOfDays($validated['travel_from'], $validated['travel_to']);
            $ob->noteid = $notedById;
            $ob->department_approver_source = $approverSource;
            $ob->noteapp = 1;
            $ob->fill($allowancePayload);
            $ob->approved_allowance_amount = null;
            $ob->allowance_approval_remarks = null;
            $ob->allowance_approved_by = null;
            $ob->allowance_approved_at = null;
            $ob->allowance_applied_to_payroll = false;
            $ob->allowance_payroll_id = null;
            $ob->allowance_payrelease_id = null;
            $ob->allowance_applied_at = null;
            $ob->save();

            $ob->dailyRecords()->delete();
            $ob->officialBusinessItineraries()->delete();

            $period = CarbonPeriod::create($validated['travel_from'], $validated['travel_to']);

            foreach ($period as $date) {
                $dateKey = $date->toDateString();
                $schedule = $dailySchedules[$dateKey];
                $ob->dailyRecords()->create([
                    'obtimeid' => $ob->id,
                    'emdtrid'  => $employee->dtrid,
                    'typerec'  => self::TYPE_OFFICIAL_BUSINESS,
                    'ddate'    => $date->format('Y-m-d'),
                    'tinam'    => $this->dbTime($schedule['am_in']),
                    'toutam'   => $this->dbTime($schedule['am_out']),
                    'tinpm'    => $this->dbTime($schedule['pm_in']),
                    'toutpm'   => $this->dbTime($schedule['pm_out']),
                    'obtype'   => 0,
                ]);

                foreach ($itinerariesByDate[$dateKey] as $sequence => $route) {
                    $ob->officialBusinessItineraries()->create([
                        'travel_date' => $dateKey,
                        'origin' => $route['origin'],
                        'destination' => $route['destination'],
                        'sequence' => $sequence,
                    ]);
                }
            }

            return $ob;
        });

        $ob->loadMissing(['employee', 'notedEmployee']);

        if (!empty($validated['id'])) {
            $this->writeActivityLog(
                actionKey: 'update',
                activity: 'Updated employee official business: id=' . $ob->id
                . '. Previous: ' . $originalSummary
                . '. New: ' . $this->officialBusinessAuditSummary($ob, $employee) . '.',
                employeeId: (int) $employee->id
            );
        } else {
            $this->writeActivityLog(
                actionKey: 'create',
                activity: 'Submitted employee official business: id=' . $ob->id
                . ', ' . $this->officialBusinessAuditSummary($ob, $employee) . '.',
                employeeId: (int) $employee->id
            );
        }

        return response()->json([
            'status'  => true,
            'message' => !empty($validated['id'])
                ? 'Official business updated successfully.'
                : 'Official business saved successfully.',
            'data' => ['id' => (int) $ob->id],
        ]);
    }

    private function resolveDepartmentApprover(EmployeeModel $employee, array $validated): array
    {
        $resolution = $this->departmentApproverResolver->resolve(
            $employee,
            'official_business',
            $validated['travel_from'],
            $validated['travel_to']
        );

        if (! $resolution->approver) {
            throw ValidationException::withMessages(['department_approver_employee_id' => 'No eligible configured Department Approver can approve this filing. Please contact an administrator.']);
        }

        return [(int) $resolution->approver->id, $resolution->approverType];
    }

    public function delete(int $id): JsonResponse
    {

        $employee = $this->currentEmployee();

        $row = OBTime::query()
            ->officialBusiness()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already deleted.',
            ], 404);
        }

        if (!$this->canDelete($row)) {
            return response()->json([
                'status'  => false,
                'message' => 'This official business record can no longer be deleted.',
            ], 422);
        }

        $row->loadMissing(['employee', 'notedEmployee']);
        $rowSummary = $this->officialBusinessAuditSummary($row, $employee);

        DB::transaction(function () use ($row): void {
            $row->dailyRecords()->delete();
            $row->officialBusinessItineraries()->delete();
            $row->delete();
        });

        $this->writeActivityLog(
            actionKey: 'delete',
            activity: 'Deleted employee official business: id=' . $row->id . ', ' . $rowSummary . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Official business deleted successfully.',
        ]);
    }

    public function print(int $id): View
    {
        $employee = $this->currentEmployee();

        $row = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee.department',
                'employee.position',
                'employee.branchDetail',
                'notedEmployee',
            ])
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->firstOrFail();

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed field work form for employee official business: id=' . $row->id
                . ', ' . $this->officialBusinessAuditSummary($row, $employee) . '.',
            employeeId: (int) $employee->id
        );

        return view(
            'pages.employee_page.filling.official_business.field_work_print',
            $this->printService->buildPrintablePayload($row)
        );
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = auth()->user();
        $employee = null;

        if (!empty($user?->employee_id)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->find($user->employee_id);
        }

        if (!$employee && !empty($user?->username)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->where('accname', $user->username)
                ->first();
        }

        if (!$employee && !empty($user?->uname)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->where('accname', $user->uname)
                ->first();
        }

        abort_if(!$employee, 404, 'Employee record not found.');

        return $employee;
    }

    private function resolveStatus(OBTime $row): string
    {
        return match ((int) $row->noteapp) {
            1 => 'For approval of immediate superior',
            2 => 'For approval of head superior',
            8 => 'Disapproved of immediate superior',
            9 => 'Disapproved of head superior',
            default => 'Approved',
        };
    }

    private function canEdit(OBTime $row): bool
    {
        return (int) $row->typerec === self::TYPE_OFFICIAL_BUSINESS
            && (int) $row->emreq === 1
            && (int) $row->noteapp > 0
            && (int) $row->noteapp <= 7;
    }

    private function canDelete(OBTime $row): bool
    {
        return $this->canEdit($row);
    }

    private function computeNumberOfDays(string $from, string $to): float
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();

        return (float) ($start->diffInDays($end) + 1);
    }

    /**
     * Validate that every date has a valid work schedule and at least one route.
     *
     * @return array{0: array<string, array<string, ?string>>, 1: array<string, array<int, array{origin: string, destination: string}>>}
     */
    private function validateDailyPlan(array $validated): array
    {
        $expectedDates = collect(CarbonPeriod::create($validated['travel_from'], $validated['travel_to']))
            ->map(fn (Carbon $date): string => $date->toDateString())
            ->all();
        $expectedDateLookup = array_fill_keys($expectedDates, true);
        $schedules = [];

        foreach ($validated['daily_schedules'] as $index => $entry) {
            $date = Carbon::parse($entry['date'])->toDateString();
            if (!isset($expectedDateLookup[$date])) {
                throw ValidationException::withMessages([
                    "daily_schedules.$index.date" => 'The schedule date must fall within the official business date range.',
                ]);
            }
            if (isset($schedules[$date])) {
                throw ValidationException::withMessages([
                    "daily_schedules.$index.date" => 'Only one daily schedule may be submitted for each date.',
                ]);
            }

            $schedule = [
                'am_in' => $entry['am_in'] ?? null,
                'am_out' => $entry['am_out'] ?? null,
                'pm_in' => $entry['pm_in'] ?? null,
                'pm_out' => $entry['pm_out'] ?? null,
            ];
            $amHasIn = filled($schedule['am_in']);
            $amHasOut = filled($schedule['am_out']);
            $pmHasIn = filled($schedule['pm_in']);
            $pmHasOut = filled($schedule['pm_out']);
            $amComplete = $amHasIn && $amHasOut;
            $pmComplete = $pmHasIn && $pmHasOut;

            if ($amHasIn !== $amHasOut || $pmHasIn !== $pmHasOut) {
                throw ValidationException::withMessages([
                    "daily_schedules.$index.am_in" => 'Enter both IN and OUT times for each AM or PM time pair.',
                ]);
            }
            if (!$amComplete && !$pmComplete) {
                throw ValidationException::withMessages([
                    "daily_schedules.$index.am_in" => 'Complete at least one AM or PM time pair for every day.',
                ]);
            }

            foreach ([
                ['in' => $schedule['am_in'], 'out' => $schedule['am_out'], 'field' => 'am_in', 'label' => 'AM'],
                ['in' => $schedule['pm_in'], 'out' => $schedule['pm_out'], 'field' => 'pm_in', 'label' => 'PM'],
            ] as $pair) {
                if (filled($pair['in']) && filled($pair['out'])
                    && $this->timeToMinutes($pair['out']) <= $this->timeToMinutes($pair['in'])) {
                    throw ValidationException::withMessages([
                        "daily_schedules.$index.{$pair['field']}" => $pair['label'] . ' OUT must be later than ' . $pair['label'] . ' IN.',
                    ]);
                }
            }

            $schedules[$date] = $schedule;
        }

        foreach ($expectedDates as $date) {
            if (!isset($schedules[$date])) {
                throw ValidationException::withMessages([
                    'daily_schedules' => 'A daily schedule is required for every date in the requested range.',
                ]);
            }
        }

        $itineraries = [];
        foreach ($validated['itineraries'] as $index => $entry) {
            $date = Carbon::parse($entry['date'])->toDateString();
            if (!isset($expectedDateLookup[$date])) {
                throw ValidationException::withMessages([
                    "itineraries.$index.date" => 'The route date must fall within the official business date range.',
                ]);
            }

            $itineraries[$date][] = [
                'origin' => trim($entry['origin']),
                'destination' => trim($entry['destination']),
            ];
        }

        foreach ($expectedDates as $date) {
            if (empty($itineraries[$date])) {
                throw ValidationException::withMessages([
                    'itineraries' => 'Add at least one route for every date in the requested range.',
                ]);
            }
        }

        return [$schedules, $itineraries];
    }

    private function dailySchedulePayload(OBTime $row): array
    {
        $from = $row->dfdate ?: $row->filingdate;
        $to = $row->dtdate ?: $from;
        if (!$from) {
            return [];
        }

        $records = $row->dailyRecords->keyBy(
            fn ($record): string => Carbon::parse($record->ddate)->toDateString()
        );
        $payload = [];

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $dateKey = $date->toDateString();
            $record = $records->get($dateKey);
            $payload[] = [
                'date' => $dateKey,
                'am_in' => $this->normalizeTime($record ? $record->tinam : $row->tinam),
                'am_out' => $this->normalizeTime($record ? $record->toutam : $row->toutam),
                'pm_in' => $this->normalizeTime($record ? $record->tinpm : $row->tinpm),
                'pm_out' => $this->normalizeTime($record ? $record->toutpm : $row->toutpm),
            ];
        }

        return $payload;
    }

    private function itineraryPayload(OBTime $row): array
    {
        $routes = $row->officialBusinessItineraries->map(fn ($route): array => [
            'date' => Carbon::parse($route->travel_date)->toDateString(),
            'origin' => (string) $route->origin,
            'destination' => (string) $route->destination,
        ])->all();

        if ($routes || !$row->destination_from && !$row->placevisit) {
            return $routes;
        }

        $from = $row->dfdate ?: $row->filingdate;
        $to = $row->dtdate ?: $from;
        if (!$from) {
            return [];
        }

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $routes[] = [
                'date' => $date->toDateString(),
                'origin' => (string) ($row->destination_from ?: 'Office'),
                'destination' => (string) ($row->placevisit ?? ''),
            ];
        }

        return $routes;
    }

    private function listScheduleValue(OBTime $row, string $field): ?string
    {
        if ($row->dailyRecords->isEmpty()) {
            return $this->normalizeTime($row->{$field});
        }

        $values = $row->dailyRecords
            ->map(fn ($record) => $this->normalizeTime($record->{$field}))
            ->unique(fn ($value) => $value ?? '')
            ->values();

        return $values->count() > 1 ? 'Varies' : $values->first();
    }

    private function dbTime(?string $value): ?string
    {
        return filled($value) ? $value . ':00' : null;
    }

    private function timeToMinutes(?string $value): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', (string) $value));

        return ($hours * 60) + $minutes;
    }

    private function normalizeTime(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        return substr((string) $value, 0, 8);
    }

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return 'id=' . (int) $employee->id
            . ', code=' . ($employee->ecode ?? 'Unknown')
            . ', name=' . ($employee->full_name ?? 'Unknown');
    }

    private function formatApproverReference(?EmployeeModel $employee, ?int $employeeId): string
    {
        if (!$employee && !$employeeId) {
            return 'N/A';
        }

        return 'id=' . ($employee?->id ?? $employeeId ?? 0)
            . ', name=' . ($employee?->full_name ?? 'Unknown');
    }

    private function officialBusinessAuditSummary(OBTime $row, EmployeeModel $employee): string
    {
        return 'employee=' . $this->formatEmployeeReference($employee)
            . ', filing_date=' . (optional($row->filingdate)->format('Y-m-d') ?: $row->filingdate ?: 'N/A')
            . ', purpose=' . trim((string) ($row->lpurpos ?? ''))
            . ', destination_from=' . trim((string) ($row->destination_from ?? ''))
            . ', destination_to=' . trim((string) ($row->placevisit ?? ''))
            . ', travel_from=' . (optional($row->dfdate)->format('Y-m-d') ?: $row->dfdate ?: 'N/A')
            . ', travel_to=' . (optional($row->dtdate)->format('Y-m-d') ?: $row->dtdate ?: 'N/A')
            . ', am_in=' . ($this->normalizeTime($row->tinam) ?? 'N/A')
            . ', am_out=' . ($this->normalizeTime($row->toutam) ?? 'N/A')
            . ', pm_in=' . ($this->normalizeTime($row->tinpm) ?? 'N/A')
            . ', pm_out=' . ($this->normalizeTime($row->toutpm) ?? 'N/A')
            . ', no_of_days=' . (float) ($row->noday ?? 0)
            . ', per_diem=' . ((bool) $row->is_payrollable ? (($row->allowance_type ?? 'none') . ':' . (float) ($row->allowance_amount ?? 0)) : 'none')
            . ', noted_by=' . $this->formatApproverReference($row->notedEmployee, $row->noteid)
            . ', status=' . $this->resolveStatus($row);
    }

    private function computedAllowancePayload(array $validated): array
    {
        $enabled = (bool) ($validated['is_payrollable'] ?? false);
        $type = $enabled ? (string) ($validated['allowance_type'] ?? 'none') : 'none';
        $rate = round((float) ($validated['allowance_rate'] ?? 0), 2);
        $days = $validated['allowance_days'] ?? null;
        $days = $days === null || $days === '' ? null : round((float) $days, 2);
        $amount = round((float) ($validated['allowance_amount'] ?? 0), 2);

        if (!$enabled || $type === 'none') {
            return [
                'is_payrollable' => false,
                'allowance_type' => 'none',
                'allowance_rate' => 0,
                'allowance_days' => null,
                'allowance_amount' => 0,
                'allowance_remarks' => null,
            ];
        }

        if ($type === 'per_day') {
            $days ??= $this->computeNumberOfDays($validated['travel_from'], $validated['travel_to']);
            $amount = round($rate * $days, 2);
        } elseif ($type === 'fixed') {
            $days = 1;
            $amount = $rate;
        }

        return [
            'is_payrollable' => true,
            'allowance_type' => $type,
            'allowance_rate' => $rate,
            'allowance_days' => $days,
            'allowance_amount' => $amount,
            'allowance_remarks' => trim((string) ($validated['allowance_remarks'] ?? '')) ?: null,
        ];
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep official business flows working even if audit logging fails.
        }
    }
}
