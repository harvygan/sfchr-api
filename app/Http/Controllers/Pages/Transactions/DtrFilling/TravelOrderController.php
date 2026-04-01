<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\Obtimerec;
use App\Models\Obtimetravel;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TravelOrderController extends Controller
{
    private const MODULE_KEY = 'dtr_filling_travel_order';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('permission:transaction travel order')->only([
            'index',
            'load',
            'employees',
            'show',
        ]);

        $this->middleware('permission:store transaction travel order')->only([
            'store',
        ]);

        $this->middleware('permission:deleteBatch transaction travel order')->only([
            'deleteBatch',
        ]);
    }

    public function index(): View
    {
        $this->writeActivityLog(
            activity: 'Viewed travel order transaction page for managing employee travel orders.'
        );

        return view('pages.transaction.dtr_filling.travel_order');
    }

    public function load(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,ecode,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->orderByDesc('id');

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $list = $query->get()->map(function (OBTime $row) {
            return [
                'id'             => $row->id,
                'employee_id'    => $row->employee?->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'date_from'      => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'date_to'        => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'purpose'        => $row->lpurpos ?? '',
                'am_in'          => $this->normalizeTime($row->tinam),
                'am_out'         => $this->normalizeTime($row->toutam),
                'pm_in'          => $this->normalizeTime($row->tinpm),
                'pm_out'         => $this->normalizeTime($row->toutpm),
                'checked_by_id'  => $row->noteid,
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by_id' => $row->approvid,
                'approved_by'    => $row->approvedBy?->full_name ?? '',
                'status'         => $this->resolveStatus($row),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $list,
            ],
        ]);
    }

    public function employees(): JsonResponse
    {

        $rows = EmployeeModel::query()
            ->with([
                'position:id,title',
                'department:id,name',
                'branchDetail:id,name',
            ])
            ->orderBy('lname')
            ->orderBy('fname')
            ->get()
            ->map(function (EmployeeModel $employee) {
                return [
                    'id'              => $employee->id,
                    'dtrid'           => $employee->dtrid,
                    'code'            => $employee->ecode,
                    'employee_name'   => $employee->full_name,
                    'designation'     => $employee->position?->title ?? $employee->designation ?? '',
                    'department_name' => $employee->department?->name ?? '',
                    'branch_name'     => $employee->branchDetail?->name ?? '',
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {

        $row = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->where('id', $id)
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
                'id'             => $row->id,
                'employee_id'    => $row->employee?->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'        => $row->lpurpos,
                'date_from'      => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'date_to'        => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'          => $this->normalizeTime($row->tinam),
                'am_out'         => $this->normalizeTime($row->toutam),
                'pm_in'          => $this->normalizeTime($row->tinpm),
                'pm_out'         => $this->normalizeTime($row->toutpm),
                'checked_by_id'  => $row->noteid,
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by_id' => $row->approvid,
                'approved_by'    => $row->approvedBy?->full_name ?? '',
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'             => ['nullable', 'integer'],
            'employee_id'    => ['required', 'integer', 'exists:employee,id'],
            'filing_date'    => ['required', 'date'],
            'purpose'        => ['required', 'string', 'max:1000'],
            'date_from'      => ['required', 'date'],
            'date_to'        => ['required', 'date', 'after_or_equal:date_from'],
            'am_in'          => ['required', 'date_format:H:i'],
            'am_out'         => ['required', 'date_format:H:i'],
            'pm_in'          => ['required', 'date_format:H:i'],
            'pm_out'         => ['required', 'date_format:H:i'],
            'checked_by_id'  => ['nullable', 'integer', 'exists:employee,id'],
            'approved_by_id' => ['nullable', 'integer', 'exists:employee,id'],
        ]);

        $employee = EmployeeModel::query()
            ->select('id', 'dtrid', 'ecode', 'fname', 'mname', 'lname')
            ->findOrFail($validated['employee_id']);

        $existingTravelOrder = null;

        if (! empty($validated['id'])) {
            $existingTravelOrder = OBTime::query()
                ->travelOrder()
                ->with([
                    'employee:id,dtrid,ecode,fname,mname,lname',
                    'notedEmployee:id,fname,mname,lname',
                    'approvedBy:id,fname,mname,lname',
                ])
                ->where('id', $validated['id'])
                ->first();

            abort_if(! $existingTravelOrder, 404, 'Record not found.');
        }

        $travelOrder = DB::transaction(function () use ($validated, $employee) {
            $travelOrder = null;

            if (! empty($validated['id'])) {
                $travelOrder = OBTime::query()
                    ->travelOrder()
                    ->where('id', $validated['id'])
                    ->first();

                abort_if(!$travelOrder, 404, 'Record not found.');
            }

            if (!$travelOrder) {
                $travelOrder = new OBTime();
                $travelOrder->dtremid = $employee->dtrid;
                $travelOrder->typerec = 3;
            }

            $travelOrder->filingdate = $validated['filing_date'];
            $travelOrder->dfdate = $validated['date_from'];
            $travelOrder->dtdate = $validated['date_to'];
            $travelOrder->lpurpos = $validated['purpose'];
            $travelOrder->tinam = $validated['am_in'] . ':00';
            $travelOrder->toutam = $validated['am_out'] . ':00';
            $travelOrder->tinpm = $validated['pm_in'] . ':00';
            $travelOrder->toutpm = $validated['pm_out'] . ':00';
            $travelOrder->placevisit = '';
            $travelOrder->noteid = (int) ($validated['checked_by_id'] ?? 0);
            $travelOrder->approvid = (int) ($validated['approved_by_id'] ?? 0);

            $travelOrder->aplv = 2;
            $travelOrder->klev = 0;
            $travelOrder->obtype = 0;
            $travelOrder->emreq = 1;
            $travelOrder->superid = 0;
            $travelOrder->noteapp = 1;
            $travelOrder->saplv = 1;
            $travelOrder->approapp = 0;

            $travelOrder->save();

            Obtimerec::query()
                ->where('obtimeid', $travelOrder->id)
                ->delete();

            $period = CarbonPeriod::create($validated['date_from'], $validated['date_to']);

            foreach ($period as $date) {
                Obtimerec::query()->create([
                    'emdtrid'  => $employee->dtrid,
                    'obtimeid' => $travelOrder->id,
                    'typerec'  => 3,
                    'ddate'    => $date->format('Y-m-d'),
                    'tinam'    => $validated['am_in'] . ':00',
                    'toutam'   => $validated['am_out'] . ':00',
                    'tinpm'    => $validated['pm_in'] . ':00',
                    'toutpm'   => $validated['pm_out'] . ':00',
                    'obtype'   => 0,
                ]);
            }

            return $travelOrder;
        });

        $travelOrder->loadMissing([
            'employee:id,dtrid,ecode,fname,mname,lname',
            'notedEmployee:id,fname,mname,lname',
            'approvedBy:id,fname,mname,lname',
        ]);

        if ($existingTravelOrder) {
            $this->writeActivityLog(
                actionKey: 'update',
                activity: 'Updated travel order: id=' . $travelOrder->id
                . '. Previous: ' . $this->buildTravelOrderSummary($existingTravelOrder)
                . '. New: ' . $this->buildTravelOrderSummary($travelOrder),
                employeeId: $travelOrder->employee?->id
            );
        } else {
            $this->writeActivityLog(
                actionKey: 'create',
                activity: 'Created travel order: id=' . $travelOrder->id
                . ', ' . $this->buildTravelOrderSummary($travelOrder) . '.',
                employeeId: $travelOrder->employee?->id
            );
        }

        return response()->json([
            'status'  => true,
            'message' => 'Travel order saved successfully.',
            'id'      => $travelOrder->id,
        ]);
    }

    public function deleteBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $travelOrders = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,ecode,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->whereIn('id', $validated['ids'])
            ->orderBy('id')
            ->get();

        DB::transaction(function () use ($validated) {
            $ids = $validated['ids'];

            Obtimerec::query()->whereIn('obtimeid', $ids)->delete();
            Obtimetravel::query()->whereIn('obtime', $ids)->delete();
            OBTime::query()->whereIn('id', $ids)->where('typerec', 3)->delete();
        });

        if ($travelOrders->isNotEmpty()) {
            $travelOrderSummaries = $travelOrders
                ->take(10)
                ->map(function (OBTime $travelOrder): string {
                    return 'id=' . $travelOrder->id . ', ' . $this->buildTravelOrderSummary($travelOrder);
                })
                ->values();

            $activity = 'Deleted travel order record'
                . ($travelOrders->count() > 1 ? 's' : '')
                . ': count=' . $travelOrders->count()
                . '. Records: ' . $travelOrderSummaries->implode('; ');

            if ($travelOrders->count() > 10) {
                $activity .= '; and ' . ($travelOrders->count() - 10) . ' more record(s)';
            }

            $activity .= '.';

            $this->writeActivityLog(
                actionKey: 'delete',
                activity: $activity,
                employeeId: $travelOrders->count() === 1 ? $travelOrders->first()?->employee?->id : null
            );
        }

        return response()->json([
            'status'  => true,
            'message' => 'Selected records deleted successfully.',
        ]);
    }

    private function normalizeTime($value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $value = trim((string) $value);

        foreach (['H:i:s', 'H:i', 'g:i A', 'g:iA', 'g:i a', 'g:ia'] as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->format('H:i:s');
            } catch (\Throwable $e) {
            }
        }

        if (preg_match('/^\d{1,2}:\d{2}$/', $value)) {
            return $value . ':00';
        }

        return $value;
    }

    private function resolveStatus(OBTime $row): string
    {
        return match ((int) ($row->saplv ?? 0)) {
            1 => 'For approval of immediate superior',
            2 => 'For approval of head superior',
            8 => 'Disapproved by immediate superior',
            9 => 'Disapproved by head superior',
            0 => 'Approved',
            default => 'Approved',
        };
    }

    private function buildTravelOrderSummary(OBTime $travelOrder): string
    {
        return 'employee=' . $this->formatEmployeeReference(
                employee: $travelOrder->employee,
                employeeId: $travelOrder->employee?->id,
                includeCode: true
            )
            . ', filing_date=' . ($travelOrder->filingdate?->format('Y-m-d') ?? 'N/A')
            . ', date_from=' . ($travelOrder->dfdate?->format('Y-m-d') ?? 'N/A')
            . ', date_to=' . ($travelOrder->dtdate?->format('Y-m-d') ?? 'N/A')
            . ', purpose=' . ($travelOrder->lpurpos ?? '')
            . ', am_in=' . ($this->normalizeTime($travelOrder->tinam) ?? 'N/A')
            . ', am_out=' . ($this->normalizeTime($travelOrder->toutam) ?? 'N/A')
            . ', pm_in=' . ($this->normalizeTime($travelOrder->tinpm) ?? 'N/A')
            . ', pm_out=' . ($this->normalizeTime($travelOrder->toutpm) ?? 'N/A')
            . ', checked_by=' . $this->formatEmployeeReference(
                employee: $travelOrder->notedEmployee,
                employeeId: $travelOrder->noteid ?: null
            )
            . ', approved_by=' . $this->formatEmployeeReference(
                employee: $travelOrder->approvedBy,
                employeeId: $travelOrder->approvid ?: null
            )
            . ', status=' . $this->resolveStatus($travelOrder);
    }

    private function formatEmployeeReference(
        ?EmployeeModel $employee,
        ?int $employeeId = null,
        bool $includeCode = false
    ): string {
        if (! $employeeId && ! $employee) {
            return 'N/A';
        }

        $resolvedEmployeeId = $employee?->id ?? $employeeId;
        $reference = 'id=' . ($resolvedEmployeeId ?? 0);

        if ($includeCode) {
            $reference .= ', code=' . ($employee?->ecode ?: 'Unknown');
        }

        return $reference . ', name=' . ($employee?->full_name ?? 'Unknown');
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
            // Keep audit logging non-blocking for existing page behavior.
        }
    }
}
