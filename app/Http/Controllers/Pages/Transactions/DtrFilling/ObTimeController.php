<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ObTimeController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:transaction official business')->only([
            'index',
            'load',
            'show',
        ]);

                $this->middleware('permission:store transaction official business')->only([
            'store',
        ]);

                $this->middleware('permission:deleteBatch transaction official business')->only([
            'deleteBatch',
        ]);
    }

    private const TYPE_OFFICIAL_BUSINESS = 1;

    public function index()
    {
        abort_unless(auth()->user()?->can('transaction official business'), 403);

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
                'destination'   => $row->placevisit ?? '',
                'travel_from'   => optional($row->dfdate)->format('Y-m-d'),
                'travel_to'     => optional($row->dtdate)->format('Y-m-d'),
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'noted_by_id'   => $row->noteid,
                'noted_by'      => $row->notedEmployee?->full_name ?? '',
                'status'        => $this->resolveStatus($row),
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
                'destination'   => $row->placevisit ?? '',
                'travel_from'   => optional($row->dfdate)->format('Y-m-d'),
                'travel_to'     => optional($row->dtdate)->format('Y-m-d'),
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'noted_by_id'   => $row->noteid,
                'noted_by'      => $row->notedEmployee?->full_name ?? '',
                'status'        => $this->resolveStatus($row),
            ],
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
            'destination'  => ['required', 'string', 'max:1000'],
            'travel_from'  => ['required', 'date'],
            'travel_to'    => ['required', 'date', 'after_or_equal:travel_from'],
            'am_in'        => ['required', 'date_format:H:i'],
            'am_out'       => ['required', 'date_format:H:i'],
            'pm_in'        => ['required', 'date_format:H:i'],
            'pm_out'       => ['required', 'date_format:H:i'],
            'noted_by_id'  => ['required', 'integer', 'exists:employee,id'],
        ]);

        $employee = EmployeeModel::query()->findOrFail($validated['employee_id']);
        $notedBy = EmployeeModel::query()->findOrFail($validated['noted_by_id']);

        DB::transaction(function () use ($validated, $employee, $notedBy): void {
            if (!empty($validated['id'])) {
                $ob = OBTime::query()
                    ->officialBusiness()
                    ->findOrFail($validated['id']);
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
            $ob->placevisit = trim($validated['destination']);
            $ob->tinam = $validated['am_in'] . ':00';
            $ob->toutam = $validated['am_out'] . ':00';
            $ob->tinpm = $validated['pm_in'] . ':00';
            $ob->toutpm = $validated['pm_out'] . ':00';
            $ob->noday = $this->computeNumberOfDays($validated['travel_from'], $validated['travel_to']);
            $ob->noteid = $notedBy->id;
            $ob->noteapp = 1;
            $ob->obtype = 0;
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

    public function deleteBatch(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transaction official business'), 403);

        $validated = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:obtime,id'],
        ]);

        DB::transaction(function () use ($validated): void {
            $rows = OBTime::query()
                ->officialBusiness()
                ->whereIn('id', $validated['ids'])
                ->get();

            foreach ($rows as $row) {
                $row->dailyRecords()->delete();
                $row->delete();
            }
        });

        return response()->json([
            'status'  => true,
            'message' => 'Selected official business record(s) deleted successfully.',
        ]);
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