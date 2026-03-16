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
use Illuminate\Support\Facades\DB;

class EmployeeOfficialBusinessController extends Controller
{
    private const TYPE_OFFICIAL_BUSINESS = 1;

    public function index()
    {
        abort_unless(auth()->user()?->can('view employee official business'), 403);

        $employee = $this->currentEmployee();

        return view('pages.employee_page.filling.official_business.index', [
            'employeeName'   => $employee->full_name,
            'supervisorId'   => $employee->supervisor?->id,
            'supervisorName' => $employee->supervisor?->full_name,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee official business'), 403);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $employee = $this->currentEmployee();

        $query = OBTime::query()
            ->with(['employee', 'notedEmployee', 'supervisor'])
            ->where('dtremid', $employee->dtrid)
            ->where('typerec', self::TYPE_OFFICIAL_BUSINESS);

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
                    'destination'   => $row->placevisit,
                    'travel_from'   => optional($row->dfdate)->format('Y-m-d'),
                    'travel_to'     => optional($row->dtdate)->format('Y-m-d'),
                    'am_in'         => $this->normalizeTime($row->tinam),
                    'am_out'        => $this->normalizeTime($row->toutam),
                    'pm_in'         => $this->normalizeTime($row->tinpm),
                    'pm_out'        => $this->normalizeTime($row->toutpm),
                    'noted_by_id'   => $row->noteid,
                    'noted_by'      => $row->notedEmployee?->full_name ?? '',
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

    public function show(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee official business'), 403);

        $employee = $this->currentEmployee();

        $row = OBTime::query()
            ->with(['employee', 'notedEmployee'])
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->where('typerec', self::TYPE_OFFICIAL_BUSINESS)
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
                'destination'   => $row->placevisit,
                'travel_from'   => optional($row->dfdate)->format('Y-m-d'),
                'travel_to'     => optional($row->dtdate)->format('Y-m-d'),
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'noted_by_id'   => $row->noteid,
                'noted_by'      => $row->notedEmployee?->full_name ?? '',
                'status'        => $this->resolveStatus($row),
                'can_edit'      => $this->canEdit($row),
                'can_delete'    => $this->canDelete($row),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling official business'), 403);

        $validated = $request->validate([
            'id'           => ['nullable', 'integer', 'exists:obtime,id'],
            'filing_date'  => ['required', 'date'],
            'purpose'      => ['required', 'string', 'max:1000'],
            'destination'  => ['required', 'string', 'max:1000'],
            'travel_from'  => ['required', 'date'],
            'travel_to'    => ['required', 'date', 'after_or_equal:travel_from'],
            'am_in'        => ['required', 'date_format:H:i'],
            'am_out'       => ['required', 'date_format:H:i'],
            'pm_in'        => ['required', 'date_format:H:i'],
            'pm_out'       => ['required', 'date_format:H:i'],
            'noted_by_id'  => ['nullable', 'integer', 'exists:employee,id'],
        ]);

        $employee = $this->currentEmployee();

        $notedBy = null;
        if (!empty($validated['noted_by_id'])) {
            $notedBy = EmployeeModel::query()->find($validated['noted_by_id']);
        }

        DB::transaction(function () use ($validated, $employee, $notedBy): void {
            if (!empty($validated['id'])) {
                $ob = OBTime::query()
                    ->where('id', $validated['id'])
                    ->where('dtremid', $employee->dtrid)
                    ->where('typerec', self::TYPE_OFFICIAL_BUSINESS)
                    ->firstOrFail();

                if (!$this->canEdit($ob)) {
                    abort(422, 'This official business record can no longer be edited.');
                }
            } else {
                $ob = new OBTime();
                $ob->typerec = self::TYPE_OFFICIAL_BUSINESS;

                // match legacy PS values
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

            $ob->filingdate = $validated['filing_date'];
            $ob->dfdate = $validated['travel_from'];
            $ob->dtdate = $validated['travel_to'];
            $ob->lpurpos = $validated['purpose'];
            $ob->placevisit = $validated['destination'];
            $ob->tinam = $validated['am_in'] . ':00';
            $ob->toutam = $validated['am_out'] . ':00';
            $ob->tinpm = $validated['pm_in'] . ':00';
            $ob->toutpm = $validated['pm_out'] . ':00';
            $ob->noday = $this->computeNumberOfDays($validated['travel_from'], $validated['travel_to']);
            $ob->noteid = $notedBy?->id ?? 0;

            if (empty($validated['id'])) {
                $ob->noteapp = 1;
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
                    'tinam'    => $validated['am_in'] . ':00',
                    'toutam'   => $validated['am_out'] . ':00',
                    'tinpm'    => $validated['pm_in'] . ':00',
                    'toutpm'   => $validated['pm_out'] . ':00',
                    'obtype'   => 0,
                ]);
            }
        });

        return response()->json([
            'status'  => true,
            'message' => !empty($validated['id'])
                ? 'Official business updated successfully.'
                : 'Official business saved successfully.',
        ]);
    }

    public function delete(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling official business'), 403);

        $employee = $this->currentEmployee();

        $row = OBTime::query()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->where('typerec', self::TYPE_OFFICIAL_BUSINESS)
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

        DB::transaction(function () use ($row): void {
            $row->dailyRecords()->delete();
            $row->delete();
        });

        return response()->json([
            'status'  => true,
            'message' => 'Official business deleted successfully.',
        ]);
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
        $noteApp = (int) $row->noteapp;

        if ($noteApp === 1) {
            return 'For approval of immediate superior';
        }

        if ($noteApp === 2) {
            return 'For approval of head superior';
        }

        if ($noteApp === 8) {
            return 'Disapproved of immediate superior';
        }

        if ($noteApp === 9) {
            return 'Disapproved of head superior';
        }

        return 'Approved';
    }

    private function canEdit(OBTime $row): bool
    {
        if ((int) $row->typerec !== self::TYPE_OFFICIAL_BUSINESS) {
            return false;
        }

        $noteApp = (int) $row->noteapp;
        $emReq = (int) $row->emreq;

        return $emReq === 1 && $noteApp > 0 && $noteApp <= 7;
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

    private function normalizeTime(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        return substr((string) $value, 0, 8);
    }
}