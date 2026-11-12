<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Services\DTR\DtrEvaluationService;
use App\Services\Approval\DepartmentApproverVisibility;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmployeeOfficialBusinessApprovalController extends Controller
{
    private const MODULE_KEY = 'official_business_approval';
    private const TYPE_OFFICIAL_BUSINESS = 1;

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('permission:employee approval official business')->only([
            'index',
            'list',
            'show',
            'note',
            'disapprove',
        ]);
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        $approver = $this->currentEmployee();

        $this->logActivity(
            'view',
            sprintf(
                'Viewed official business approval page: approver=%s.',
                $this->formatEmployeeReference($approver)
            ),
            $approver->id
        );

        return view('pages.employee_page.approval.official_business.index');
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        $approver = $this->currentEmployee();

        $validated = $request->validate([
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:pending,approved,disapproved,all'],
        ]);

        $query = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee.position',
                'employee.department',
                'employee.branchDetail',
                'notedEmployee',
            ])
            ->orderByDesc('id');
        $this->constrainOfficialBusinessVisibility($query, $approver);

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $status = $validated['status'] ?? 'pending';

        if ($status === 'pending') {
            $query->whereIn('noteapp', [1, 2]);
        } elseif ($status === 'approved') {
            $query->where('noteapp', 0);
        } elseif ($status === 'disapproved') {
            $query->whereIn('noteapp', [8, 9]);
        }

        $rows = $query->get()->map(function (OBTime $row) {
            return [
                'id'            => $row->id,
                'employee_name' => $row->employee?->full_name ?? '',
                'filing_date'   => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'       => $row->lpurpos ?? '',
                'destination_from' => $row->destination_from ?? '',
                'destination'   => $row->placevisit ?? '',
                'travel_from'   => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'travel_to'     => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'is_payrollable' => (bool) $row->is_payrollable,
                'allowance_type' => $row->allowance_type ?? 'none',
                'allowance_rate' => $row->allowance_rate,
                'allowance_days' => $row->allowance_days,
                'allowance_amount' => $row->allowance_amount,
                'allowance_remarks' => $row->allowance_remarks,
                'reason'        => $row->disapproval_reason ?? '',
                'status'        => $this->resolveStatus($row),
                'can_approve'   => in_array((int) $row->noteapp, [1, 2], true),
                'can_disapprove'=> in_array((int) $row->noteapp, [1, 2], true),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        $approver = $this->currentEmployee();

        $row = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee',
                'notedEmployee',
                'dailyRecords',
                'officialBusinessItineraries',
            ])
            ->where('id', $id);
        $this->constrainOfficialBusinessVisibility($row, $approver);
        $row = $row
            ->first();

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Official business record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'id'            => $row->id,
                'employee_name' => $row->employee?->full_name ?? '',
                'employee_code' => $row->employee?->ecode ?? '',
                'designation'   => $row->employee?->displayPositionTitle() ?? '—',
                'department'    => $row->employee?->department?->name ?? '',
                'branch'        => $row->employee?->branchDetail?->name ?? '',
                'filing_date'   => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'       => $row->lpurpos ?? '',
                'destination_from' => $row->destination_from ?? '',
                'destination'   => $row->placevisit ?? '',
                'travel_from'   => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'travel_to'     => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'daily_schedules' => $this->dailySchedulePayload($row),
                'itineraries' => $this->itineraryPayload($row),
                'noted_by'      => $row->notedEmployee?->full_name ?? '',
                'is_payrollable' => (bool) $row->is_payrollable,
                'allowance_type' => $row->allowance_type ?? 'none',
                'allowance_rate' => $row->allowance_rate,
                'allowance_days' => $row->allowance_days,
                'allowance_amount' => $row->allowance_amount,
                'allowance_remarks' => $row->allowance_remarks,
                'reason'        => $row->disapproval_reason ?? '',
                'status'        => $this->resolveStatus($row),
            ],
        ]);
    }

    public function note(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        $approver = $this->currentEmployee();

        $validated = $request->validate([
            'is_payrollable' => ['nullable', 'boolean'],
            'allowance_type' => ['nullable', 'in:none,fixed,per_day,custom'],
            'allowance_rate' => ['nullable', 'numeric', 'min:0'],
            'allowance_days' => ['nullable', 'numeric', 'min:0'],
            'allowance_amount' => ['nullable', 'numeric', 'min:0'],
            'allowance_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $row = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee',
                'notedEmployee',
            ])
            ->where('id', $id);
        $this->constrainOfficialBusinessVisibility($row, $approver);
        $row = $row
            ->first();

        abort_if(!$row, 404, 'Official business record not found.');
        abort_if(!in_array((int) $row->noteapp, [1, 2], true), 422, 'Only pending official business records can be approved.');

        $allowancePayload = $this->computedAllowancePayload($validated, $row);

        DB::transaction(function () use ($row, $approver, $allowancePayload) {
            $row->noteapp = 0;
            $row->saplv = 0;
            $row->aplv = 0;
            $row->obtype = 1;
            $row->superid = 0;
            $row->suppapp = $approver->id;
            $row->fill($allowancePayload);
            if ((bool) $row->is_payrollable) {
                $row->approved_allowance_amount = round((float) ($row->allowance_amount ?? 0), 2);
                $row->allowance_approved_by = $approver->id;
                $row->allowance_approved_at = now();
                $row->allowance_approval_remarks = $row->allowance_remarks;
            } else {
                $row->approved_allowance_amount = null;
                $row->allowance_approval_remarks = null;
                $row->allowance_approved_by = null;
                $row->allowance_approved_at = null;
            }
            $row->save();

            DB::table('obtimerec')
                ->where('obtimeid', $row->id)
                ->update([
                    'obtype' => 1,
                ]);

            $this->refreshOfficialBusinessDtr($row);
        });

        $row->refresh()->loadMissing([
            'employee',
            'notedEmployee',
        ]);

        $this->logActivity(
            'approve',
            sprintf(
                'Approved official business request: id=%d, employee=%s, approver=%s, filing_date=%s, travel_from=%s, travel_to=%s, destination=%s, purpose=%s, status=%s.',
                (int) $row->id,
                $this->formatEmployeeReference($row->employee),
                $this->formatEmployeeReference($approver),
                $this->formatAuditValue($row->filingdate?->format('Y-m-d')),
                $this->formatAuditValue($row->dfdate?->format('Y-m-d')),
                $this->formatAuditValue($row->dtdate?->format('Y-m-d')),
                $this->formatAuditValue($row->placevisit ?? null),
                $this->formatAuditValue($row->lpurpos ?? null),
                $this->formatAuditValue($this->resolveStatus($row))
            ),
            $row->employee?->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Official business approved successfully.',
        ]);
    }

    private function refreshOfficialBusinessDtr(OBTime $row): void
    {
        $dtrid = (string) ($row->employee?->dtrid ?? $row->dtremid ?? '');
        if ($dtrid === '' || ! $row->dfdate || ! $row->dtdate
            || ! Schema::hasTable('dtrrec')
            || ! Schema::hasTable('dtrrecprint')
            || ! Schema::hasTable('evaltime')) {
            return;
        }

        app(DtrEvaluationService::class)->evaluateEmployee(
            $dtrid,
            Carbon::parse($row->dfdate)->toDateString(),
            Carbon::parse($row->dtdate)->toDateString(),
        );
    }

    public function disapprove(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        $approver = $this->currentEmployee();

        $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $row = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee',
                'notedEmployee',
            ])
            ->where('id', $id);
        $this->constrainOfficialBusinessVisibility($row, $approver);
        $row = $row
            ->first();

        abort_if(!$row, 404, 'Official business record not found.');
        abort_if(!in_array((int) $row->noteapp, [1, 2], true), 422, 'Only pending official business records can be disapproved.');

        DB::transaction(function () use ($row, $request) {
            $disapprovalStage = ((int) $row->saplv === 2) ? 9 : 8;
            $row->obtype = 9;
            $row->superid = 0;
            $row->saplv = $disapprovalStage;
            $row->noteapp = $disapprovalStage;
            $row->disapproval_reason = trim((string) $request->input('reason', '')) ?: null;
            $row->save();
        });

        $row->refresh()->loadMissing([
            'employee',
            'notedEmployee',
        ]);

        $this->logActivity(
            'disapprove',
            sprintf(
                'Disapproved official business request: id=%d, employee=%s, approver=%s, filing_date=%s, travel_from=%s, travel_to=%s, destination=%s, purpose=%s, reason=%s.',
                (int) $row->id,
                $this->formatEmployeeReference($row->employee),
                $this->formatEmployeeReference($approver),
                $this->formatAuditValue($row->filingdate?->format('Y-m-d')),
                $this->formatAuditValue($row->dfdate?->format('Y-m-d')),
                $this->formatAuditValue($row->dtdate?->format('Y-m-d')),
                $this->formatAuditValue($row->placevisit ?? null),
                $this->formatAuditValue($row->lpurpos ?? null),
                $this->formatAuditValue($request->input('reason'))
            ),
            $row->employee?->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Official business disapproved successfully.',
        ]);
    }

    private function constrainOfficialBusinessVisibility($query, EmployeeModel $approver)
    {
        return DepartmentApproverVisibility::constrain(
            $query,
            $approver,
            'dtremid',
            'dtrid',
            'COALESCE(obtime.dfdate, obtime.filingdate)',
            ['noteid'],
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

    private function normalizeTime(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        return substr((string) $value, 0, 8);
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

        if ($routes || (!$row->destination_from && !$row->placevisit)) {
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

    private function computedAllowancePayload(array $validated, OBTime $row): array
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
            $days ??= (float) (Carbon::parse($row->dfdate)->startOfDay()->diffInDays(Carbon::parse($row->dtdate)->startOfDay()) + 1);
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

    private function formatEmployeeReference(?EmployeeModel $employee): string
    {
        if (! $employee) {
            return 'id=null, ecode=null, name=Unknown';
        }

        $name = trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );

        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($name !== '' ? $name : null)
        );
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
        } catch (\Throwable $e) {
            // keep logging non-blocking for approval actions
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
