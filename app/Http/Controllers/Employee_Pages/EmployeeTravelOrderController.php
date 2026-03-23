<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\Obtimerec;
use App\Models\Obtimetravel;
use App\Models\System\LogHistory;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeTravelOrderController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();
        $branches = ComBranch::query()->orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::query()->orderBy('name')->get(['id', 'name']);

        return view('pages.employee_page.filling.travel_order.index', [
            'employeeName' => $employee->full_name,
            'branches' => $branches,
            'departments' => $departments,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->where('dtremid', $employee->dtrid)
            ->orderByDesc('id');

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $rows = $query->get()->map(function (OBTime $row) {
            return [
                'id'             => $row->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'        => $row->lpurpos,
                'travel_from'    => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'travel_to'      => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'          => $this->normalizeTime($row->tinam),
                'am_out'         => $this->normalizeTime($row->toutam),
                'pm_in'          => $this->normalizeTime($row->tinpm),
                'pm_out'         => $this->normalizeTime($row->toutpm),
                'checked_by_id'  => $row->noteid,
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by_id' => $row->approvid,
                'approved_by'    => $row->approvedBy?->full_name ?? '',
                'status'         => $this->resolveStatus($row),
                'editable'       => $row->isEmployeeEditable(),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
        ]);

        $rows = EmployeeModel::query()
            ->with([
                'position:id,title',
                'department:id,name',
                'branchDetail:id,name',
            ])
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('branch', $validated['branch_id']);
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('dept', $validated['department_id']);
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->get()
            ->map(function (EmployeeModel $employee) {
                return [
                    'id'              => $employee->id,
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
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $row = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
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
                'id'             => $row->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'        => $row->lpurpos,
                'travel_from'    => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'travel_to'      => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'          => $this->normalizeTime($row->tinam),
                'am_out'         => $this->normalizeTime($row->toutam),
                'pm_in'          => $this->normalizeTime($row->tinpm),
                'pm_out'         => $this->normalizeTime($row->toutpm),
                'checked_by_id'  => $row->noteid,
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by_id' => $row->approvid,
                'approved_by'    => $row->approvedBy?->full_name ?? '',
                'status'         => $this->resolveStatus($row),
                'editable'       => $row->isEmployeeEditable(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'id'             => ['nullable', 'integer'],
            'filing_date'    => ['required', 'date'],
            'purpose'        => ['required', 'string', 'max:1000'],
            'travel_from'    => ['required', 'date'],
            'travel_to'      => ['required', 'date', 'after_or_equal:travel_from'],
            'am_in'          => ['required', 'date_format:H:i'],
            'am_out'         => ['required', 'date_format:H:i'],
            'pm_in'          => ['required', 'date_format:H:i'],
            'pm_out'         => ['required', 'date_format:H:i'],
            'checked_by_id'  => ['nullable', 'integer', 'exists:employee,id'],
            'approved_by_id' => ['nullable', 'integer', 'exists:employee,id'],
        ]);

        $travelOrder = DB::transaction(function () use ($validated, $employee) {
            $travelOrder = null;

            if (!empty($validated['id'])) {
                $travelOrder = OBTime::query()
                    ->travelOrder()
                    ->where('id', $validated['id'])
                    ->where('dtremid', $employee->dtrid)
                    ->first();

                abort_if(!$travelOrder, 404, 'Record not found.');
                abort_if(!$travelOrder->isEmployeeEditable(), 422, 'This travel order can no longer be edited.');
            }

            if (!$travelOrder) {
                $travelOrder = new OBTime();
                $travelOrder->dtremid = $employee->dtrid;
                $travelOrder->typerec = 3;
            }

            $travelOrder->filingdate = $validated['filing_date'];
            $travelOrder->dfdate = $validated['travel_from'];
            $travelOrder->dtdate = $validated['travel_to'];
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

            $period = CarbonPeriod::create($validated['travel_from'], $validated['travel_to']);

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

        $this->logHistory(
            !empty($validated['id'])
                ? sprintf(
                    '%s: edit employee obtime, %s, %s-%s edit record',
                    session('acc_name', Auth::user()?->name ?? 'System'),
                    $employee->dtrid,
                    $validated['travel_from'],
                    $validated['travel_to']
                )
                : sprintf(
                    '%s: add employee obtime, %s, %s-%s add record',
                    session('acc_name', Auth::user()?->name ?? 'System'),
                    $employee->dtrid,
                    $validated['travel_from'],
                    $validated['travel_to']
                )
        );

        return response()->json([
            'status'  => true,
            'message' => !empty($validated['id'])
                ? 'Travel order updated successfully.'
                : 'Travel order saved successfully.',
            'id'      => $travelOrder->id,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        if (!$travelOrder) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already deleted.',
            ], 404);
        }

        abort_if(!$travelOrder->isEmployeeEditable(), 422, 'This travel order can no longer be deleted.');

        DB::transaction(function () use ($travelOrder) {
            Obtimerec::query()->where('obtimeid', $travelOrder->id)->delete();
            Obtimetravel::query()->where('obtime', $travelOrder->id)->delete();
            $travelOrder->delete();
        });

        $this->logHistory(
            sprintf(
                '%s: delete employee obtime, %s delete record',
                session('acc_name', Auth::user()?->name ?? 'System'),
                $travelOrder->dtremid
            )
        );

        return response()->json([
            'status'  => true,
            'message' => 'Travel order deleted successfully.',
        ]);
    }

    public function itineraries(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        abort_if(!$travelOrder, 404, 'Travel order not found.');

        $rows = Obtimetravel::query()
            ->where('obtime', $travelOrder->id)
            ->orderBy('datetravel')
            ->orderBy('id')
            ->get()
            ->map(function (Obtimetravel $row) {
                return [
                    'id'             => $row->id,
                    'datetravel'     => $this->normalizeLegacyDate($row->datetravel),
                    'placevisit'     => $row->placevisit,
                    'departime'      => $this->normalizeTime($row->departime),
                    'arrivaltime'    => $this->normalizeTime($row->arrivaltime),
                    'meanstransport' => $row->meanstransport,
                    'transportation' => $row->transportation,
                    'allowance'      => $row->allowance,
                    'totalamnt'      => $row->totalamnt,
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function storeItinerary(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        abort_if(!$travelOrder, 404, 'Travel order not found.');
        abort_if(!$travelOrder->isEmployeeEditable(), 422, 'This travel order can no longer be edited.');

        $validated = $request->validate([
            'itinerary_id'      => ['nullable', 'integer'],
            'datetravel'        => ['required', 'date'],
            'placevisit'        => ['required', 'string', 'max:255'],
            'departime'         => ['nullable', 'date_format:H:i'],
            'arrivaltime'       => ['nullable', 'date_format:H:i'],
            'meanstransport'    => ['nullable', 'string', 'max:255'],
            'transportation'    => ['nullable', 'numeric', 'min:0'],
            'allowance'         => ['nullable', 'numeric', 'min:0'],
            'totalamnt'         => ['nullable', 'numeric', 'min:0'],
        ]);

        $itinerary = null;

        if (!empty($validated['itinerary_id'])) {
            $itinerary = Obtimetravel::query()
                ->where('id', $validated['itinerary_id'])
                ->where('obtime', $travelOrder->id)
                ->first();

            abort_if(!$itinerary, 404, 'Itinerary not found.');
        }

        if (!$itinerary) {
            $itinerary = new Obtimetravel();
            $itinerary->obtime = $travelOrder->id;
            $itinerary->obtype = 1;
        }

        $itinerary->datetravel = Carbon::parse($validated['datetravel'])->format('Y-m-d');
        $itinerary->placevisit = $validated['placevisit'];
        $itinerary->departime = !empty($validated['departime']) ? $validated['departime'] . ':00' : null;
        $itinerary->arrivaltime = !empty($validated['arrivaltime']) ? $validated['arrivaltime'] . ':00' : null;
        $itinerary->meanstransport = $validated['meanstransport'] ?? '';
        $itinerary->transportation = (string) ($validated['transportation'] ?? 0);
        $itinerary->allowance = (string) ($validated['allowance'] ?? 0);
        $itinerary->totalamnt = (string) ($validated['totalamnt'] ?? 0);
        $itinerary->save();

        $this->logHistory(
            !empty($validated['itinerary_id'])
                ? sprintf(
                    '%s: edit itinerary travel, %s, %s-%s edit record',
                    session('acc_name', Auth::user()?->name ?? 'System'),
                    $travelOrder->id,
                    $validated['datetravel'],
                    $validated['placevisit']
                )
                : sprintf(
                    '%s: add itinerary travel, %s, %s-%s add record',
                    session('acc_name', Auth::user()?->name ?? 'System'),
                    $travelOrder->id,
                    $validated['datetravel'],
                    $validated['placevisit']
                )
        );

        return response()->json([
            'status'  => true,
            'message' => 'Travel itinerary saved successfully.',
        ]);
    }

    public function destroyItinerary(int $id, int $itineraryId): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        abort_if(!$travelOrder, 404, 'Travel order not found.');
        abort_if(!$travelOrder->isEmployeeEditable(), 422, 'This travel order can no longer be edited.');

        $itinerary = Obtimetravel::query()
            ->where('id', $itineraryId)
            ->where('obtime', $travelOrder->id)
            ->first();

        abort_if(!$itinerary, 404, 'Itinerary not found.');

        $itinerary->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Travel itinerary deleted successfully.',
        ]);
    }

    public function print(int $id)
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->with([
                'employee.position',
                'employee.department',
                'employee.branchDetail',
                'notedEmployee.position',
                'approvedBy.position',
                'travelItineraries',
            ])
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->firstOrFail();

        return view('pages.employee_page.filling.travel_order.print', [
            'travelOrder' => $travelOrder,
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        $employee = null;

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->find($user->employee_id);
        }

        if (!$employee && !empty($user->username)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->where('accname', $user->username)
                ->first();
        }

        if (!$employee && !empty($user->uname)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->where('accname', $user->uname)
                ->first();
        }

        abort_if(!$employee, 403, 'Employee record not found.');

        return $employee;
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

    private function normalizeLegacyDate(?string $value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    private function resolveStatus(OBTime $row): string
    {
        $saplv = (int) ($row->saplv ?? 0);

        if (in_array($saplv, [8, 9], true)) {
            return $saplv === 8
                ? 'Disapproved by immediate superior'
                : 'Disapproved by head superior';
        }

        return $saplv > 0 ? 'Filling' : 'Approved';
    }

    private function logHistory(string $activity): void
    {
        LogHistory::query()->create([
            'uid'      => (string) (session('acc_id') ?? Auth::id() ?? 0),
            'activity' => $activity,
            'logdate'  => now()->format('Y-m-d h:i:s A'),
        ]);
    }
}