<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Services\OfficialBusinessPrintService;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\DTR\DtrEvaluationService;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ObTimeController extends Controller
{
    private const TYPE_OFFICIAL_BUSINESS = 1;
    private const MODULE_KEY = 'dtr_filling_official_business';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly OfficialBusinessPrintService $printService,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    )
    {
        $this->middleware('permission:transaction official business')->only([
            'index',
            'load',
            'show',
        ]);

        $this->middleware('permission:transaction official business')->only([
            'print',
        ]);

        $this->middleware('permission:employee official business print settings manage')->only([
            'printSettings',
            'savePrintSettings',
        ]);

        $this->middleware('permission:store transaction official business')->only([
            'store',
        ]);

        $this->middleware('permission:deleteBatch transaction official business')->only([
            'deleteBatch',
        ]);
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('transaction official business'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed official business filing page for managing employee official business requests.'
        );

        return view('pages.transaction.dtr_filling.ob_time');
    }

    public function load(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transaction official business'), 403);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee.department',
                'employee.branchDetail',
                'notedEmployee',
            ])
            ->orderByDesc('id');

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $rows = $query->get()->map(function (OBTime $row) {
            return [
                'id'            => $row->id,
                'employee_id'   => $row->employee?->id,
                'employee_name' => $row->employee?->full_name ?? '',
                'employee_code' => $row->employee?->ecode ?? '',
                'department'    => $row->employee?->department?->name ?? '',
                'branch'        => $row->employee?->branchDetail?->name ?? '',
                'filing_date'   => optional($row->filingdate)->format('Y-m-d'),
                'purpose'       => $row->lpurpos ?? '',
                'destination_from' => $row->destination_from ?? '',
                'destination'   => $row->placevisit ?? '',
                'travel_from'   => optional($row->dfdate)->format('Y-m-d'),
                'travel_to'     => optional($row->dtdate)->format('Y-m-d'),
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'noted_by_id'   => $row->noteid,
                'noted_by'      => $row->notedEmployee?->full_name ?? '',
                'is_payrollable' => (bool) $row->is_payrollable,
                'allowance_type' => $row->allowance_type ?? 'none',
                'allowance_rate' => $row->allowance_rate,
                'allowance_days' => $row->allowance_days,
                'allowance_amount' => $row->allowance_amount,
                'allowance_remarks' => $row->allowance_remarks,
                'status'        => $this->resolveStatus($row),
                'can_edit'      => $this->canEdit($row),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $rows,
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('transaction official business'), 403);

        $row = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee.department',
                'employee.branchDetail',
                'notedEmployee',
            ])
            ->find($id);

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
                'employee_id'   => $row->employee?->id,
                'employee_name' => $row->employee?->full_name ?? '',
                'employee_code' => $row->employee?->ecode ?? '',
                'department'    => $row->employee?->department?->name ?? '',
                'branch'        => $row->employee?->branchDetail?->name ?? '',
                'filing_date'   => optional($row->filingdate)->format('Y-m-d'),
                'purpose'       => $row->lpurpos ?? '',
                'destination_from' => $row->destination_from ?? '',
                'destination'   => $row->placevisit ?? '',
                'travel_from'   => optional($row->dfdate)->format('Y-m-d'),
                'travel_to'     => optional($row->dtdate)->format('Y-m-d'),
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'noted_by_id'   => $row->noteid,
                'noted_by'      => $row->notedEmployee?->full_name ?? '',
                'is_payrollable' => (bool) $row->is_payrollable,
                'allowance_type' => $row->allowance_type ?? 'none',
                'allowance_rate' => $row->allowance_rate,
                'allowance_days' => $row->allowance_days,
                'allowance_amount' => $row->allowance_amount,
                'allowance_remarks' => $row->allowance_remarks,
                'status'        => $this->resolveStatus($row),
                'can_edit'      => $this->canEdit($row),
            ],
        ]);
    }

    public function print(int $id): View
    {
        abort_unless(auth()->user()?->can('transaction official business'), 403);

        $row = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee.department',
                'employee.position',
                'employee.branchDetail',
                'notedEmployee',
            ])
            ->findOrFail($id);

        $this->logActivity(
            actionKey: 'print',
            activity: 'Printed field work form from official business transaction page: id=' . $row->id . '.',
            employeeId: $row->employee?->id
        );

        return view(
            'pages.employee_page.filling.official_business.field_work_print',
            $this->printService->buildPrintablePayload($row)
        );
    }

    public function printSettings(): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee official business print settings manage'), 403);

        return response()->json([
            'status' => true,
            'settings' => $this->printService->settings(),
        ]);
    }

    public function savePrintSettings(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee official business print settings manage'), 403);

        $validated = $request->validate([
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_contact' => ['nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'default_approved_by' => ['nullable', 'string', 'max:255'],
            'operations_manager_name' => ['nullable', 'string', 'max:255'],
            'operations_manager_signature_label' => ['required', 'string', 'max:255'],
            'show_logo' => ['nullable', 'boolean'],
            'auto_print' => ['nullable', 'boolean'],
            'footer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $settings = $this->printService->saveSettings($validated, auth()->id());

        return response()->json([
            'status' => true,
            'message' => 'Field work print settings saved successfully.',
            'settings' => $settings,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transaction official business'), 403);

        $validated = $request->validate([
            'id'           => ['nullable', 'integer', 'exists:obtime,id'],
            'employee_id'  => ['required', 'integer', 'exists:employee,id'],
            'filing_date'  => ['required', 'date'],
            'purpose'      => ['required', 'string', 'max:1000'],
            'destination_from' => ['required', 'string', 'max:1000'],
            'destination'  => ['required', 'string', 'max:1000'],
            'travel_from'  => ['required', 'date'],
            'travel_to'    => ['required', 'date', 'after_or_equal:travel_from'],
            'am_in'        => ['nullable', 'date_format:H:i'],
            'am_out'       => ['nullable', 'date_format:H:i'],
            'pm_in'        => ['nullable', 'date_format:H:i'],
            'pm_out'       => ['nullable', 'date_format:H:i'],
            'noted_by_id'  => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
        ]);

        $this->validateHourSchedule($validated);

        // Per diem is assigned by the approver, never by the employee/HR filer.
        $allowancePayload = $this->computedAllowancePayload(['is_payrollable' => false]);

        $employee = EmployeeModel::query()
            ->select('id', 'dtrid', 'dept', 'emrem', 'ecode', 'lname', 'fname', 'mname')
            ->findOrFail($validated['employee_id']);
        $legacyRecord = !empty($validated['id'])
            ? OBTime::query()->officialBusiness()->where('id', $validated['id'])->where('dtremid', $employee->dtrid)->firstOrFail()
            : null;
        // Editing an approved HR record is a correction, not a new employee filing.
        // Keep its existing approver/status so a save does not send it back through
        // the immediate-superior approval queue. Rejected records are still routed
        // through approval again after they are corrected.
        $preserveApproval = $legacyRecord?->isApprovedOfficialBusiness() ?? false;
        if ($preserveApproval) {
            $approverSource = $legacyRecord->department_approver_source;
            $notedBy = EmployeeModel::query()->find((int) ($legacyRecord->noteid ?? 0));
            if (! $notedBy) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'department_approver_employee_id' => 'The approved record has no approver assigned. Please contact an administrator before editing it.',
                ]);
            }
        } else {
            $resolution = $legacyRecord && $legacyRecord->department_approver_source === null
                ? null
                : $this->departmentApproverResolver->resolve($employee, 'official_business', $validated['travel_from'], $validated['travel_to']);
            $approverSource = $legacyRecord && $legacyRecord->department_approver_source === null
                ? null
                : $resolution->approverType;
            $notedBy = $legacyRecord && $legacyRecord->department_approver_source === null
                ? EmployeeModel::query()->find((int) ($legacyRecord->noteid ?? 0))
                : $resolution->approver;
            if (! $notedBy) {
                throw \Illuminate\Validation\ValidationException::withMessages(['department_approver_employee_id' => 'No eligible configured Department Approver can approve this filing. Please contact an administrator.']);
            }
        }

        $actionKey = !empty($validated['id']) ? 'update' : 'create';
        $activity = '';

        DB::transaction(function () use ($validated, $employee, $notedBy, $approverSource, $allowancePayload, $preserveApproval, &$activity, $actionKey): void {
            $oldSnapshot = null;

            if (!empty($validated['id'])) {
                $ob = OBTime::query()
                    ->officialBusiness()
                    ->with(['employee', 'notedEmployee'])
                    ->findOrFail($validated['id']);

                abort_if(!$this->canEdit($ob), 422, 'This official business record cannot be edited while approval is pending.');

                $oldSnapshot = [
                    'employee' => $ob->employee,
                    'filing_date' => optional($ob->filingdate)->format('Y-m-d'),
                    'purpose' => $ob->lpurpos ?? '',
                    'destination_from' => $ob->destination_from ?? '',
                    'destination' => $ob->placevisit ?? '',
                    'travel_from' => optional($ob->dfdate)->format('Y-m-d'),
                    'travel_to' => optional($ob->dtdate)->format('Y-m-d'),
                    'am_in' => $this->normalizeTime($ob->tinam),
                    'am_out' => $this->normalizeTime($ob->toutam),
                    'pm_in' => $this->normalizeTime($ob->tinpm),
                    'pm_out' => $this->normalizeTime($ob->toutpm),
                    'days' => (float) ($ob->noday ?? 0),
                    'noted_by' => $ob->notedEmployee,
                ];
            } else {
                $ob = new OBTime();
                $ob->typerec = self::TYPE_OFFICIAL_BUSINESS;
                $ob->dtremid = $employee->dtrid;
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

            $ob->dtremid = $employee->dtrid;
            $ob->filingdate = $validated['filing_date'];
            $ob->dfdate = $validated['travel_from'];
            $ob->dtdate = $validated['travel_to'];
            $ob->lpurpos = trim($validated['purpose']);
            $ob->destination_from = trim($validated['destination_from']);
            $ob->placevisit = trim($validated['destination']);
            $ob->tinam = $this->dbTime($validated['am_in'] ?? null);
            $ob->toutam = $this->dbTime($validated['am_out'] ?? null);
            $ob->tinpm = $this->dbTime($validated['pm_in'] ?? null);
            $ob->toutpm = $this->dbTime($validated['pm_out'] ?? null);
            $ob->noday = $this->computeNumberOfDays($validated['travel_from'], $validated['travel_to']);
            if (! $preserveApproval) {
                $ob->noteid = $notedBy->id;
                $ob->department_approver_source = $approverSource;
                $ob->noteapp = 1;
                $ob->obtype = 0;
            }
            if (! $preserveApproval) {
                $ob->fill($allowancePayload);
                $ob->approved_allowance_amount = null;
                $ob->allowance_approval_remarks = null;
                $ob->allowance_approved_by = null;
                $ob->allowance_approved_at = null;
                $ob->allowance_applied_to_payroll = false;
                $ob->allowance_payroll_id = null;
                $ob->allowance_payrelease_id = null;
                $ob->allowance_applied_at = null;
            }
            $ob->save();

            $ob->dailyRecords()->delete();

            $period = CarbonPeriod::create($validated['travel_from'], $validated['travel_to']);

            foreach ($period as $date) {
                $ob->dailyRecords()->create([
                    'obtimeid' => $ob->id,
                    'emdtrid'  => $employee->dtrid,
                    'typerec'  => self::TYPE_OFFICIAL_BUSINESS,
                    'ddate'    => $date->format('Y-m-d'),
                    'tinam'    => $this->dbTime($validated['am_in'] ?? null),
                    'toutam'   => $this->dbTime($validated['am_out'] ?? null),
                    'tinpm'    => $this->dbTime($validated['pm_in'] ?? null),
                    'toutpm'   => $this->dbTime($validated['pm_out'] ?? null),
                    // Keep the approved classification when an approved OB
                    // record is edited; otherwise DTR print/evaluation will
                    // treat the recreated daily rows as pending.
                    'obtype'   => $preserveApproval ? 1 : 0,
                ]);
            }

            if ($preserveApproval) {
                $oldFrom = $oldSnapshot['travel_from'] ?? $validated['travel_from'];
                $oldTo = $oldSnapshot['travel_to'] ?? $validated['travel_to'];
                $this->refreshOfficialBusinessDtr(
                    (string) $employee->dtrid,
                    min($oldFrom, $validated['travel_from']),
                    max($oldTo, $validated['travel_to']),
                );
            }

            $activity = $actionKey === 'create'
                ? sprintf(
                    'Created official business filing: id=%d, employee=%s, filing_date=%s, destination_from=%s, destination_to=%s, purpose=%s, travel_from=%s, travel_to=%s, am_in=%s, am_out=%s, pm_in=%s, pm_out=%s, days=%s, noted_by=%s.',
                    (int) $ob->id,
                    $this->formatEmployeeReference($employee),
                    $this->formatAuditValue($validated['filing_date']),
                    $this->formatAuditValue(trim($validated['destination_from'])),
                    $this->formatAuditValue(trim($validated['destination'])),
                    $this->formatAuditValue(trim($validated['purpose'])),
                    $this->formatAuditValue($validated['travel_from']),
                    $this->formatAuditValue($validated['travel_to']),
                    $this->formatAuditValue($validated['am_in']),
                    $this->formatAuditValue($validated['am_out']),
                    $this->formatAuditValue($validated['pm_in']),
                    $this->formatAuditValue($validated['pm_out']),
                    $this->formatAuditValue($this->computeNumberOfDays($validated['travel_from'], $validated['travel_to'])),
                    $this->formatEmployeeReference($notedBy)
                )
                : sprintf(
                    'Updated official business filing: id=%d, employee=%s; changes: %s.',
                    (int) $ob->id,
                    $this->formatEmployeeReference($employee),
                    $this->buildOfficialBusinessChangeSummary(
                        $oldSnapshot,
                        [
                            'employee' => $employee,
                            'filing_date' => $validated['filing_date'],
                            'purpose' => trim($validated['purpose']),
                            'destination_from' => trim($validated['destination_from']),
                            'destination' => trim($validated['destination']),
                            'travel_from' => $validated['travel_from'],
                            'travel_to' => $validated['travel_to'],
                            'am_in' => $validated['am_in'],
                            'am_out' => $validated['am_out'],
                            'pm_in' => $validated['pm_in'],
                            'pm_out' => $validated['pm_out'],
                            'days' => $this->computeNumberOfDays($validated['travel_from'], $validated['travel_to']),
                            'noted_by' => $notedBy,
                        ]
                    )
                );
        });

        $this->logActivity(
            actionKey: $actionKey,
            activity: $activity,
            employeeId: (int) $employee->id
        );

        return response()->json([
            'status'  => true,
            'message' => !empty($validated['id'])
                ? ($preserveApproval
                    ? 'Official business updated successfully. Existing approval was preserved.'
                    : 'Official business updated successfully.')
                : 'Official business saved successfully.',
        ]);
    }

    private function refreshOfficialBusinessDtr(string $dtrid, string $from, string $to): void
    {
        if ($dtrid === ''
            || ! Schema::hasTable('dtrrec')
            || ! Schema::hasTable('dtrrecprint')
            || ! Schema::hasTable('evaltime')) {
            return;
        }

        app(DtrEvaluationService::class)->evaluateEmployee($dtrid, $from, $to);
    }

    public function deleteBatch(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transaction official business'), 403);

        $validated = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:obtime,id'],
        ]);

        $deletedRows = collect();

        DB::transaction(function () use ($validated, &$deletedRows): void {
            $rows = OBTime::query()
                ->officialBusiness()
                ->with(['employee', 'notedEmployee'])
                ->withCount('dailyRecords')
                ->whereIn('id', $validated['ids'])
                ->get();

            $deletedRows = $rows;

            foreach ($rows as $row) {
                $row->dailyRecords()->delete();
                $row->delete();
            }
        });

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf(
                'Deleted official business filing record(s): count=%d; records=%s.',
                $deletedRows->count(),
                $this->buildOfficialBusinessDeleteSummary($deletedRows)
            ),
            employeeId: $deletedRows->count() === 1 ? $deletedRows->first()?->employee?->id : null
        );

        return response()->json([
            'status'  => true,
            'message' => 'Selected official business record(s) deleted successfully.',
        ]);
    }

    private function resolveStatus(OBTime $row): string
    {
        if (in_array((int) $row->saplv, [8, 9], true) || (int) $row->obtype === 9) {
            return (int) $row->saplv === 9
                ? 'Disapproved of head superior'
                : 'Disapproved of immediate superior';
        }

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
            && !in_array((int) $row->noteapp, [1, 2], true);
    }

    private function computeNumberOfDays(string $from, string $to): float
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();

        return (float) ($start->diffInDays($end) + 1);
    }

    private function validateHourSchedule(array $validated): void
    {
        $amIn = $validated['am_in'] ?? null;
        $amOut = $validated['am_out'] ?? null;
        $pmIn = $validated['pm_in'] ?? null;
        $pmOut = $validated['pm_out'] ?? null;

        $amHasIn = filled($amIn);
        $amHasOut = filled($amOut);
        $pmHasIn = filled($pmIn);
        $pmHasOut = filled($pmOut);
        $amComplete = $amHasIn && $amHasOut;
        $pmComplete = $pmHasIn && $pmHasOut;
        $isSingleDay = Carbon::parse($validated['travel_from'])->toDateString()
            === Carbon::parse($validated['travel_to'])->toDateString();

        if ($amHasIn !== $amHasOut || $pmHasIn !== $pmHasOut) {
            throw ValidationException::withMessages([
                'am_in' => 'AM IN and AM OUT must be entered together, and PM IN and PM OUT must be entered together.',
            ]);
        }

        if ($isSingleDay && !$amComplete && !$pmComplete) {
            throw ValidationException::withMessages([
                'am_in' => 'For a single-day official business filing, complete either the AM pair or the PM pair.',
            ]);
        }

        if (!$isSingleDay && (!$amComplete || !$pmComplete)) {
            throw ValidationException::withMessages([
                'am_in' => 'A multi-day official business filing requires AM IN, AM OUT, PM IN, and PM OUT.',
            ]);
        }

        foreach ([
            ['in' => $amIn, 'out' => $amOut, 'field' => 'am_in', 'label' => 'AM'],
            ['in' => $pmIn, 'out' => $pmOut, 'field' => 'pm_in', 'label' => 'PM'],
        ] as $pair) {
            if (!filled($pair['in']) || !filled($pair['out'])) {
                continue;
            }

            if ($this->timeToMinutes($pair['out']) <= $this->timeToMinutes($pair['in'])) {
                throw ValidationException::withMessages([
                    $pair['field'] => $pair['label'] . ' OUT must be later than ' . $pair['label'] . ' IN.',
                ]);
            }
        }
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

    private function normalizeTime(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        return substr((string) $value, 0, 8);
    }

    private function buildOfficialBusinessChangeSummary(?array $old, array $new): string
    {
        if ($old === null) {
            return 'no previous values captured';
        }

        $changes = [];

        if (($old['employee']?->id ?? null) !== ($new['employee']?->id ?? null)) {
            $changes[] = sprintf(
                'employee: %s -> %s',
                $this->formatEmployeeReference($old['employee'], $old['employee']?->id),
                $this->formatEmployeeReference($new['employee'], $new['employee']?->id)
            );
        }

        foreach ([
                     'filing_date',
                     'purpose',
                     'destination_from',
                     'destination',
                     'travel_from',
                     'travel_to',
                     'am_in',
                     'am_out',
                     'pm_in',
                     'pm_out',
                 ] as $field) {
            if ((string) ($old[$field] ?? '') !== (string) ($new[$field] ?? '')) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($old[$field] ?? null),
                    $this->formatAuditValue($new[$field] ?? null)
                );
            }
        }

        if ((float) ($old['days'] ?? 0) !== (float) ($new['days'] ?? 0)) {
            $changes[] = sprintf(
                'days: %s -> %s',
                $this->formatAuditValue($old['days'] ?? null),
                $this->formatAuditValue($new['days'] ?? null)
            );
        }

        if (($old['noted_by']?->id ?? null) !== ($new['noted_by']?->id ?? null)) {
            $changes[] = sprintf(
                'noted_by: %s -> %s',
                $this->formatEmployeeReference($old['noted_by'], $old['noted_by']?->id),
                $this->formatEmployeeReference($new['noted_by'], $new['noted_by']?->id)
            );
        }

        return $changes === []
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function buildOfficialBusinessDeleteSummary(Collection $rows): string
    {
        if ($rows->isEmpty()) {
            return 'none';
        }

        $summaries = [];

        foreach ($rows->take(3) as $row) {
            $summaries[] = sprintf(
                'id=%d, employee=%s, filing_date=%s, destination=%s, travel_from=%s, travel_to=%s, daily_records=%d',
                (int) $row->id,
                $this->formatEmployeeReference($row->employee, $row->employee?->id),
                $this->formatAuditValue(optional($row->filingdate)->format('Y-m-d')),
                $this->formatAuditValue($row->placevisit),
                $this->formatAuditValue(optional($row->dfdate)->format('Y-m-d')),
                $this->formatAuditValue(optional($row->dtdate)->format('Y-m-d')),
                (int) ($row->daily_records_count ?? 0)
            );
        }

        if ($rows->count() > 3) {
            $summaries[] = sprintf('plus %d more record(s)', $rows->count() - 3);
        }

        return implode('; ', $summaries);
    }

    private function formatEmployeeReference(?EmployeeModel $employee, ?int $fallbackId = null): string
    {
        if ($employee === null) {
            return sprintf(
                'id=%s, ecode=%s, name=%s',
                $this->formatAuditValue($fallbackId),
                'Unknown',
                'Unknown'
            );
        }

        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode),
            $this->formatAuditValue($employee->full_name ?? $this->buildEmployeeName($employee))
        );
    }

    private function buildEmployeeName(EmployeeModel $employee): string
    {
        $last = trim((string) $employee->lname);
        $first = trim((string) $employee->fname);
        $middle = trim((string) $employee->mname);

        $given = trim($first . ' ' . $middle);

        if ($last !== '' && $given !== '') {
            return $last . ', ' . $given;
        }

        return trim($last . ' ' . $given);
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
            // Keep logging non-blocking so official business actions still work.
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
