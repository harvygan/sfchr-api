<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\OBTime;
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

        return view('pages.employee_page.filling.travel_order.index', [
            'employeeName' => $employee->full_name,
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
                'filing_date'    => optional($row->filingdate)->format('Y-m-d'),
                'purpose'        => $row->lpurpos,
                'travel_from'    => optional($row->dfdate)->format('Y-m-d'),
                'travel_to'      => optional($row->dtdate)->format('Y-m-d'),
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
            'data'   => $rows,
        ]);
    }

    public function employees(): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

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
                    'code'            => $employee->ecode,
                    'employee_name'   => $employee->full_name,
                    'designation'     => $employee->position?->title ?? '',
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
                'filing_date'    => optional($row->filingdate)->format('Y-m-d'),
                'purpose'        => $row->lpurpos,
                'travel_from'    => optional($row->dfdate)->format('Y-m-d'),
                'travel_to'      => optional($row->dtdate)->format('Y-m-d'),
                'am_in'          => $this->normalizeTime($row->tinam),
                'am_out'         => $this->normalizeTime($row->toutam),
                'pm_in'          => $this->normalizeTime($row->tinpm),
                'pm_out'         => $this->normalizeTime($row->toutpm),
                'checked_by_id'  => $row->noteid,
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by_id' => $row->approvid,
                'approved_by'    => $row->approvedBy?->full_name ?? '',
                'status'         => $this->resolveStatus($row),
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

        DB::transaction(function () use ($validated, $employee) {
            $travelOrder = null;

            if (!empty($validated['id'])) {
                $travelOrder = OBTime::query()
                    ->where('id', $validated['id'])
                    ->where('dtremid', $employee->dtrid)
                    ->first();

                abort_if(!$travelOrder, 404, 'Record not found.');
            }

            if (!$travelOrder) {
                $travelOrder = new OBTime();
                $travelOrder->dtremid = $employee->dtrid;
            }

            $travelOrder->filingdate = $validated['filing_date'];
            $travelOrder->dfdate = $validated['travel_from'];
            $travelOrder->dtdate = $validated['travel_to'];
            $travelOrder->lpurpos = $validated['purpose'];
            $travelOrder->tinam = $validated['am_in'] . ':00';
            $travelOrder->toutam = $validated['am_out'] . ':00';
            $travelOrder->tinpm = $validated['pm_in'] . ':00';
            $travelOrder->toutpm = $validated['pm_out'] . ':00';
            $travelOrder->noteid = $validated['checked_by_id'] ?? null;
            $travelOrder->approvid = $validated['approved_by_id'] ?? null;
            $travelOrder->superid = $employee->superid;
            $travelOrder->typerec = 2;
            $travelOrder->obtype = 1;
            $travelOrder->save();

            DB::table('obtimerec')
                ->where('obtimeid', $travelOrder->id)
                ->delete();

            $period = CarbonPeriod::create($validated['travel_from'], $validated['travel_to']);

            foreach ($period as $date) {
                DB::table('obtimerec')->insert([
                    'emdtrid'  => $employee->dtrid,
                    'obtimeid' => $travelOrder->id,
                    'typerec'  => 2,
                    'ddate'    => $date->format('Y-m-d'),
                    'tinam'    => $validated['am_in'] . ':00',
                    'toutam'   => $validated['am_out'] . ':00',
                    'tinpm'    => $validated['pm_in'] . ':00',
                    'toutpm'   => $validated['pm_out'] . ':00',
                    'obtype'   => 1,
                ]);
            }
        });

        return response()->json([
            'status'  => true,
            'message' => !empty($validated['id'])
                ? 'Travel order updated successfully.'
                : 'Travel order saved successfully.',
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        if (!$travelOrder) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already deleted.',
            ], 404);
        }

        DB::transaction(function () use ($travelOrder) {
            DB::table('obtimerec')
                ->where('obtimeid', $travelOrder->id)
                ->delete();

            DB::table('obtimetravel')
                ->where('obtime', $travelOrder->id)
                ->delete();

            $travelOrder->delete();
        });

        return response()->json([
            'status'  => true,
            'message' => 'Travel order deleted successfully.',
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();

        $employee = EmployeeModel::query()
            ->with(['supervisor'])
            ->find($user->employee_id);

        abort_if(!$employee, 403, 'Employee record not found.');

        return $employee;
    }

    private function normalizeTime(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return Carbon::createFromFormat('H:i:s', substr($value, 0, 8))->format('H:i:s');
    }

    private function resolveStatus(OBTime $row): string
    {
        if ((int) ($row->approapp ?? 0) > 0) {
            return 'Approved';
        }

        if ((int) ($row->noteapp ?? 0) > 0) {
            return 'Checked';
        }

        return 'For approval of immediate superior';
    }
}