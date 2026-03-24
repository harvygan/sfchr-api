<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\Obtimerec;
use App\Models\System\LogHistory;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DtrAdjustmentController extends Controller
{
    public function __construct()
    {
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
    /**
     * IMPORTANT:
     * Change this only if your old PS uses another typerec value for DTR Adjustment.
     */
    private const TYPE_DTR_ADJUSTMENT = 4;

    public function index()
    {
        $this->logHistory('View DTR Adjustment Page', 'View');

        return view('pages.transaction.dtr_filling.dtr_adjustment');
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = OBTime::query()
            ->with([
                'employee:id,dtrid,fname,mname,lname',
                'adjustmentDetails:id,obtimeid,ddate,tinam,toutam,tinpm,toutpm',
            ])
            ->where('typerec', self::TYPE_DTR_ADJUSTMENT);

        if (! empty($validated['from'])) {
            $query->whereDate('dtdate', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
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
                    'id'             => $row->id,
                    'employee_id'    => $row->employee?->id,
                    'employee_dtrid' => $row->dtremid,
                    'name'           => $row->employee?->full_name ?? '',
                    'purpose'        => $row->lpurpos,
                    'adjustment_date'=> optional($row->filingdate)->format('Y-m-d'),
                    'date'           => optional($row->dfdate)->format('Y-m-d'),
                    'date_from'      => optional($row->dfdate)->format('Y-m-d'),
                    'date_to'        => optional($row->dtdate)->format('Y-m-d'),
                    'am_in'          => $this->displayTime($firstDetail?->tinam ?? $row->tinam),
                    'am_out'         => $this->displayTime($firstDetail?->toutam ?? $row->toutam),
                    'pm_in'          => $this->displayTime($firstDetail?->tinpm ?? $row->tinpm),
                    'pm_out'         => $this->displayTime($firstDetail?->toutpm ?? $row->toutpm),
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => $rows,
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

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        $firstDetail = $row->adjustmentDetails
            ->sortBy('ddate')
            ->first();

        return response()->json([
            'status' => true,
            'data'   => [
                'id'             => $row->id,
                'employee_id'    => $row->employee?->id,
                'employee_dtrid' => $row->dtremid,
                'name'           => $row->employee?->full_name ?? '',
                'purpose'        => $row->lpurpos,
                'adjustment_date'=> optional($row->filingdate)->format('Y-m-d'),
                'date_from'      => optional($row->dfdate)->format('Y-m-d'),
                'date_to'        => optional($row->dtdate)->format('Y-m-d'),
                'am_in'          => $this->displayTime($firstDetail?->tinam ?? $row->tinam),
                'am_out'         => $this->displayTime($firstDetail?->toutam ?? $row->toutam),
                'pm_in'          => $this->displayTime($firstDetail?->tinpm ?? $row->tinpm),
                'pm_out'         => $this->displayTime($firstDetail?->toutpm ?? $row->toutpm),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'          => ['nullable', 'integer'],
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'purpose'     => ['required', 'string', 'max:1000'],
            'date_from'   => ['required', 'date'],
            'date_to'     => ['required', 'date', 'after_or_equal:date_from'],
            'am_in'       => ['nullable', 'date_format:H:i'],
            'am_out'      => ['nullable', 'date_format:H:i'],
            'pm_in'       => ['nullable', 'date_format:H:i'],
            'pm_out'      => ['nullable', 'date_format:H:i'],
        ]);

        if (
            empty($validated['am_in']) &&
            empty($validated['am_out']) &&
            empty($validated['pm_in']) &&
            empty($validated['pm_out'])
        ) {
            return response()->json([
                'status'  => false,
                'message' => 'At least one time entry is required.',
            ], 422);
        }

        DB::beginTransaction();

        try {
            $employee = EmployeeModel::query()->findOrFail((int) $validated['employee_id']);

            $headerData = [
                'dtremid'    => $employee->dtrid,
                'filingdate' => now()->toDateString(),
                'dfdate'     => $validated['date_from'],
                'dtdate'     => $validated['date_to'],
                'lpurpos'    => trim($validated['purpose']),
                'typerec'    => self::TYPE_DTR_ADJUSTMENT,
                'tinam'      => $this->dbTime($validated['am_in'] ?? null),
                'toutam'     => $this->dbTime($validated['am_out'] ?? null),
                'tinpm'      => $this->dbTime($validated['pm_in'] ?? null),
                'toutpm'     => $this->dbTime($validated['pm_out'] ?? null),
                'obtype'     => 0,
                'emreq'      => 0,
                'aplv'       => 0,
                'saplv'      => 0,
                'noteapp'    => 0,
                'approapp'   => 0,
            ];

            if (! empty($validated['id'])) {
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
                    'emdtrid'  => $employee->dtrid,
                    'obtimeid' => $obTime->id,
                    'typerec'  => self::TYPE_DTR_ADJUSTMENT,
                    'ddate'    => $dateString,
                    'tinam'    => $this->dbTime($validated['am_in'] ?? null),
                    'toutam'   => $this->dbTime($validated['am_out'] ?? null),
                    'tinpm'    => $this->dbTime($validated['pm_in'] ?? null),
                    'toutpm'   => $this->dbTime($validated['pm_out'] ?? null),
                    'obtype'   => 0,
                ]);

                DtrRec::query()->updateOrCreate(
                    [
                        'emid'    => $employee->dtrid,
                        'dtrdate' => $dateString,
                    ],
                    [
                        'amin'    => $this->dbTime($validated['am_in'] ?? null),
                        'amout'   => $this->dbTime($validated['am_out'] ?? null),
                        'pmin'    => $this->dbTime($validated['pm_in'] ?? null),
                        'pmout'   => $this->dbTime($validated['pm_out'] ?? null),
                    ]
                );

                DtrRecPrint::query()->updateOrCreate(
                    [
                        'emid'    => $employee->dtrid,
                        'dtrdate' => $dateString,
                    ],
                    [
                        'amin'    => $this->dbTime($validated['am_in'] ?? null),
                        'amout'   => $this->dbTime($validated['am_out'] ?? null),
                        'pmin'    => $this->dbTime($validated['pm_in'] ?? null),
                        'pmout'   => $this->dbTime($validated['pm_out'] ?? null),
                    ]
                );
            }

            $this->logHistory(
                (! empty($validated['id']) ? 'Update' : 'Create') . ' DTR Adjustment',
                ! empty($validated['id']) ? 'Update' : 'Create'
            );

            DB::commit();

            return response()->json([
                'status'  => true,
                'message' => 'DTR adjustment saved successfully.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status'  => false,
                'message' => 'Save failed.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        DB::beginTransaction();

        try {
            $ids = array_map('intval', $validated['ids']);

            Obtimerec::query()
                ->whereIn('obtimeid', $ids)
                ->delete();

            OBTime::query()
                ->where('typerec', self::TYPE_DTR_ADJUSTMENT)
                ->whereIn('id', $ids)
                ->delete();

            $this->logHistory('Delete DTR Adjustment', 'Delete');

            DB::commit();

            return response()->json([
                'status'  => true,
                'message' => 'Selected records deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status'  => false,
                'message' => 'Delete failed.',
                'error'   => $e->getMessage(),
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

    private function logHistory(string $activity, string $actionType): void
    {
        if (! Auth::check()) {
            return;
        }

        LogHistory::query()->create([
            'uid'        => Auth::id(),
            'activity'   => $activity,
            'logdate'    => now(),
            'actionType' => $actionType,
        ]);
    }
}