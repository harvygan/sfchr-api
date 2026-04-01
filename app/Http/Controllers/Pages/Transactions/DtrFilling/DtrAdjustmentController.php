<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\Obtimerec;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrAdjustmentController extends Controller
{
    /**
     * IMPORTANT:
     * Change this only if your old PS uses another typerec value for DTR Adjustment.
     */
    private const TYPE_DTR_ADJUSTMENT = 4;
    private const MODULE_KEY = 'employee_dtr_adjustment';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('permission:transact dtr adjustment view')->only([
            'index',
            'load',
        ]);

        $this->middleware('permission:transact dtr adjustment create|transact dtr adjustment edit')->only([
            'store',
        ]);

        $this->middleware('permission:transact dtr adjustment edit')->only([
            'show',
        ]);

        $this->middleware('permission:transact dtr adjustment delete')->only([
            'deleteBatch',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed DTR adjustment page.'
        );

        return view('pages.transaction.dtr_filling.dtr_adjustment');
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = OBTime::query()
            ->with([
                'employee:id,dtrid,fname,mname,lname',
                'adjustmentDetails:id,obtimeid,ddate,tinam,toutam,tinpm,toutpm',
            ])
            ->where('typerec', self::TYPE_DTR_ADJUSTMENT);

        if (!empty($validated['from'])) {
            $query->whereDate('dtdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('dfdate', '<=', $validated['to']);
        }

        $rows = $query
            ->orderByDesc('filingdate')
            ->orderByDesc('id')
            ->get()
            ->map(function (OBTime $row) {
                $firstDetail = $row->adjustmentDetails
                    ->sortBy('ddate')
                    ->first();

                return [
                    'id' => $row->id,
                    'employee_id' => $row->employee?->id,
                    'employee_dtrid' => $row->dtremid,
                    'name' => $row->employee?->full_name ?? '',
                    'purpose' => $row->lpurpos,
                    'adjustment_date' => optional($row->filingdate)->format('Y-m-d'),
                    'date' => optional($row->dfdate)->format('Y-m-d'),
                    'date_from' => optional($row->dfdate)->format('Y-m-d'),
                    'date_to' => optional($row->dtdate)->format('Y-m-d'),
                    'am_in' => $this->displayTime($firstDetail?->tinam ?? $row->tinam),
                    'am_out' => $this->displayTime($firstDetail?->toutam ?? $row->toutam),
                    'pm_in' => $this->displayTime($firstDetail?->tinpm ?? $row->tinpm),
                    'pm_out' => $this->displayTime($firstDetail?->toutpm ?? $row->toutpm),
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $row = OBTime::query()
            ->with([
                'employee:id,dtrid,fname,mname,lname',
                'adjustmentDetails:id,obtimeid,ddate,tinam,toutam,tinpm,toutpm',
            ])
            ->where('typerec', self::TYPE_DTR_ADJUSTMENT)
            ->find($id);

        if (!$row) {
            return response()->json([
                'status' => false,
                'message' => 'Record not found.',
            ], 404);
        }

        $firstDetail = $row->adjustmentDetails
            ->sortBy('ddate')
            ->first();

        return response()->json([
            'status' => true,
            'data' => [
                'id' => $row->id,
                'employee_id' => $row->employee?->id,
                'employee_dtrid' => $row->dtremid,
                'name' => $row->employee?->full_name ?? '',
                'purpose' => $row->lpurpos,
                'adjustment_date' => optional($row->filingdate)->format('Y-m-d'),
                'date_from' => optional($row->dfdate)->format('Y-m-d'),
                'date_to' => optional($row->dtdate)->format('Y-m-d'),
                'am_in' => $this->displayTime($firstDetail?->tinam ?? $row->tinam),
                'am_out' => $this->displayTime($firstDetail?->toutam ?? $row->toutam),
                'pm_in' => $this->displayTime($firstDetail?->tinpm ?? $row->tinpm),
                'pm_out' => $this->displayTime($firstDetail?->toutpm ?? $row->toutpm),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['nullable', 'integer'],
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'purpose' => ['required', 'string', 'max:1000'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'am_in' => ['nullable', 'date_format:H:i'],
            'am_out' => ['nullable', 'date_format:H:i'],
            'pm_in' => ['nullable', 'date_format:H:i'],
            'pm_out' => ['nullable', 'date_format:H:i'],
        ]);

        if (
            empty($validated['am_in']) &&
            empty($validated['am_out']) &&
            empty($validated['pm_in']) &&
            empty($validated['pm_out'])
        ) {
            return response()->json([
                'status' => false,
                'message' => 'At least one time entry is required.',
            ], 422);
        }

        DB::beginTransaction();

        try {
            $employee = EmployeeModel::query()->findOrFail((int) $validated['employee_id']);
            $isUpdate = !empty($validated['id']);

            $oldContext = null;
            if ($isUpdate) {
                $existing = OBTime::query()
                    ->where('typerec', self::TYPE_DTR_ADJUSTMENT)
                    ->findOrFail((int) $validated['id']);

                $oldContext = [
                    'employee' => $this->employeeAuditLabel(employeeDtrId: (int) $existing->dtremid),
                    'purpose' => $this->textAuditValue($existing->lpurpos),
                    'date_from' => $this->dateAuditValue($existing->dfdate),
                    'date_to' => $this->dateAuditValue($existing->dtdate),
                    'times' => $this->timesAuditLabel(
                        $existing->tinam,
                        $existing->toutam,
                        $existing->tinpm,
                        $existing->toutpm
                    ),
                    'days' => $this->inclusiveDays(
                        (string) $existing->dfdate,
                        (string) $existing->dtdate
                    ),
                ];
            }

            $headerData = [
                'dtremid' => $employee->dtrid,
                'filingdate' => now()->toDateString(),
                'dfdate' => $validated['date_from'],
                'dtdate' => $validated['date_to'],
                'lpurpos' => trim($validated['purpose']),
                'typerec' => self::TYPE_DTR_ADJUSTMENT,
                'tinam' => $this->dbTime($validated['am_in'] ?? null),
                'toutam' => $this->dbTime($validated['am_out'] ?? null),
                'tinpm' => $this->dbTime($validated['pm_in'] ?? null),
                'toutpm' => $this->dbTime($validated['pm_out'] ?? null),
                'obtype' => 0,
                'emreq' => 0,
                'aplv' => 0,
                'saplv' => 0,
                'noteapp' => 0,
                'approapp' => 0,
            ];

            if ($isUpdate) {
                $obTime = OBTime::query()
                    ->where('typerec', self::TYPE_DTR_ADJUSTMENT)
                    ->findOrFail((int) $validated['id']);

                $obTime->fill($headerData);
                $obTime->save();

                Obtimerec::query()
                    ->where('obtimeid', $obTime->id)
                    ->delete();
            } else {
                $obTime = OBTime::query()->create($headerData);
            }

            $period = CarbonPeriod::create($validated['date_from'], $validated['date_to']);

            foreach ($period as $date) {
                $dateString = $date->format('Y-m-d');

                Obtimerec::query()->create([
                    'emdtrid' => $employee->dtrid,
                    'obtimeid' => $obTime->id,
                    'typerec' => self::TYPE_DTR_ADJUSTMENT,
                    'ddate' => $dateString,
                    'tinam' => $this->dbTime($validated['am_in'] ?? null),
                    'toutam' => $this->dbTime($validated['am_out'] ?? null),
                    'tinpm' => $this->dbTime($validated['pm_in'] ?? null),
                    'toutpm' => $this->dbTime($validated['pm_out'] ?? null),
                    'obtype' => 0,
                ]);

                DtrRec::query()->updateOrCreate(
                    [
                        'emid' => $employee->dtrid,
                        'dtrdate' => $dateString,
                    ],
                    [
                        'amin' => $this->dbTime($validated['am_in'] ?? null),
                        'amout' => $this->dbTime($validated['am_out'] ?? null),
                        'pmin' => $this->dbTime($validated['pm_in'] ?? null),
                        'pmout' => $this->dbTime($validated['pm_out'] ?? null),
                    ]
                );

                DtrRecPrint::query()->updateOrCreate(
                    [
                        'emid' => $employee->dtrid,
                        'dtrdate' => $dateString,
                    ],
                    [
                        'amin' => $this->dbTime($validated['am_in'] ?? null),
                        'amout' => $this->dbTime($validated['am_out'] ?? null),
                        'pmin' => $this->dbTime($validated['pm_in'] ?? null),
                        'pmout' => $this->dbTime($validated['pm_out'] ?? null),
                    ]
                );
            }

            $newEmployeeLabel = $this->employeeAuditLabel($employee);
            $newTimes = $this->timesAuditLabel(
                $headerData['tinam'],
                $headerData['toutam'],
                $headerData['tinpm'],
                $headerData['toutpm']
            );
            $newDays = $this->inclusiveDays($validated['date_from'], $validated['date_to']);

            if ($isUpdate) {
                $this->logActivity(
                    actionKey: 'update',
                    activity: sprintf(
                        'Updated DTR adjustment: id=%d, employee=%s -> %s, purpose=%s -> %s, date_from=%s -> %s, date_to=%s -> %s, days=%d -> %d, times=[%s] -> [%s].',
                        (int) $obTime->id,
                        $oldContext['employee'],
                        $newEmployeeLabel,
                        $oldContext['purpose'],
                        $this->textAuditValue($validated['purpose']),
                        $oldContext['date_from'],
                        $this->dateAuditValue($validated['date_from']),
                        $oldContext['date_to'],
                        $this->dateAuditValue($validated['date_to']),
                        (int) $oldContext['days'],
                        $newDays,
                        $oldContext['times'],
                        $newTimes
                    ),
                    employeeId: (int) $employee->id
                );
            } else {
                $this->logActivity(
                    actionKey: 'create',
                    activity: sprintf(
                        'Created DTR adjustment: id=%d, employee=%s, purpose=%s, date_from=%s, date_to=%s, days=%d, times=[%s].',
                        (int) $obTime->id,
                        $newEmployeeLabel,
                        $this->textAuditValue($validated['purpose']),
                        $this->dateAuditValue($validated['date_from']),
                        $this->dateAuditValue($validated['date_to']),
                        $newDays,
                        $newTimes
                    ),
                    employeeId: (int) $employee->id
                );
            }

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => 'DTR adjustment saved successfully.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => 'Save failed.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        DB::beginTransaction();

        try {
            $ids = array_map('intval', $validated['ids']);

            $records = OBTime::query()
                ->where('typerec', self::TYPE_DTR_ADJUSTMENT)
                ->whereIn('id', $ids)
                ->get(['id', 'dtremid']);

            $employeeDtrIds = $records->pluck('dtremid')
                ->filter()
                ->unique()
                ->values();

            $matchedEmployees = EmployeeModel::query()
                ->select('id', 'dtrid')
                ->whereIn('dtrid', $employeeDtrIds)
                ->get();

            $matchedEmployeeIds = $matchedEmployees->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $employeeId = $matchedEmployeeIds->count() === 1
                ? (int) $matchedEmployeeIds->first()
                : null;

            $employeeContext = $employeeId !== null
                ? $this->employeeAuditLabel(employeeId: $employeeId)
                : 'multiple employees';

            Obtimerec::query()
                ->whereIn('obtimeid', $ids)
                ->delete();

            OBTime::query()
                ->where('typerec', self::TYPE_DTR_ADJUSTMENT)
                ->whereIn('id', $ids)
                ->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted DTR adjustment records: count=%d, record_ids=%s, employee_scope=%s.',
                    count($ids),
                    implode(',', $ids),
                    $employeeContext
                ),
                employeeId: $employeeId
            );

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => 'Selected records deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => 'Delete failed.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function dbTime(?string $time): ?string
    {
        if (empty($time)) {
            return null;
        }

        return Carbon::createFromFormat('H:i', $time)->format('H:i:s');
    }

    private function displayTime(?string $time): ?string
    {
        if (empty($time)) {
            return null;
        }

        return Carbon::parse($time)->format('H:i');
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
            // keep logging non-blocking by existing project pattern
        }
    }

    private function employeeAuditLabel(?EmployeeModel $employee = null, ?int $employeeId = null, ?int $employeeDtrId = null): string
    {
        if (!$employee && $employeeId !== null) {
            $employee = EmployeeModel::query()
                ->select('id', 'dtrid', 'ecode', 'fname', 'mname', 'lname')
                ->find($employeeId);
        }

        if (!$employee && $employeeDtrId !== null) {
            $employee = EmployeeModel::query()
                ->select('id', 'dtrid', 'ecode', 'fname', 'mname', 'lname')
                ->where('dtrid', $employeeDtrId)
                ->first();
        }

        if (!$employee) {
            return sprintf(
                'id=%s, dtrid=%s, code=Unknown, name=Unknown',
                $employeeId !== null ? (string) $employeeId : 'Unknown',
                $employeeDtrId !== null ? (string) $employeeDtrId : 'Unknown'
            );
        }

        $name = trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );

        return sprintf(
            'id=%d, dtrid=%s, code=%s, name=%s',
            (int) $employee->id,
            (string) ($employee->dtrid ?? 'Unknown'),
            (string) ($employee->ecode ?? 'Unknown'),
            $name !== '' ? $name : 'Unknown'
        );
    }

    private function dateAuditValue($value): string
    {
        if (empty($value)) {
            return 'null';
        }

        return Carbon::parse((string) $value)->format('Y-m-d');
    }

    private function textAuditValue(?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return 'none';
        }

        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return '"' . $value . '"';
    }

    private function timeAuditValue(?string $value): string
    {
        if (empty($value)) {
            return 'null';
        }

        return Carbon::parse($value)->format('H:i');
    }

    private function timesAuditLabel(?string $amIn, ?string $amOut, ?string $pmIn, ?string $pmOut): string
    {
        return sprintf(
            'am_in=%s, am_out=%s, pm_in=%s, pm_out=%s',
            $this->timeAuditValue($amIn),
            $this->timeAuditValue($amOut),
            $this->timeAuditValue($pmIn),
            $this->timeAuditValue($pmOut)
        );
    }

    private function inclusiveDays(string $from, string $to): int
    {
        return (int) Carbon::parse($from)
                ->startOfDay()
                ->diffInDays(
                    Carbon::parse($to)->startOfDay()
                ) + 1;
    }
}
