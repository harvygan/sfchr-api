<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\Emleaverec;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LeaveCreditController extends Controller
{
    public function index()
    {
        abort_unless(
            auth()->user()?->can('view employee benefits') ||
            auth()->user()?->can('view leave credit') ||
            auth()->check(),
            403
        );

        return view('pages.transaction.employee.leave_credit');
    }

    public function branches()
    {
        $rows = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function departments(Request $request)
    {
        $rows = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function list(Request $request)
    {
        abort_unless(
            auth()->user()?->can('view employee benefits') ||
            auth()->user()?->can('view leave credit') ||
            auth()->check(),
            403
        );

        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'year'          => ['required', 'integer', 'min:2000', 'max:2100'],
            'mode'          => ['nullable', 'in:annually,monthly'],
        ]);

        $year = (int) $validated['year'];
        $mode = $validated['mode'] ?? 'annually';

        $employees = EmployeeModel::query()
            ->select([
                'id',
                'dtrid',
                'lname',
                'fname',
                'mname',
                'branch',
                'dept',
            ])
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('branch', $validated['branch_id']);
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('dept', $validated['department_id']);
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->get();

        $dtrIds = $employees->pluck('dtrid')->filter()->unique()->values();

        $leaveMap = Emleaverec::query()
            ->where('yrleave', $year)
            ->whereIn('emid', $dtrIds)
            ->get()
            ->keyBy('emid');

        $rows = $employees->map(function ($employee, $index) use ($leaveMap, $mode) {
            $leave = $leaveMap->get($employee->dtrid);

            $remVl = (float) ($leave->remvleave ?? 0);
            $remSl = (float) ($leave->remsleave ?? 0);
            $monthlyVl = (float) ($leave->vacleave ?? 0);
            $monthlySl = (float) ($leave->sickleave ?? 0);
            $monthEffect = isset($leave->montheffect) ? (int) $leave->montheffect : null;

            $monthsCovered = $monthEffect ? max(13 - max($monthEffect, 1), 0) : 0;

            $annually = $mode === 'monthly'
                ? ($monthlyVl + $monthlySl)
                : (($monthlyVl + $monthlySl) * $monthsCovered);

            $total = $remVl + $remSl + $annually;

            return [
                'no'            => $index + 1,
                'employee_id'   => (int) $employee->id,
                'employee_name' => $this->employeeName($employee),
                'rem_vl'        => $remVl,
                'rem_sl'        => $remSl,
                'monthly_vl'    => $monthlyVl,
                'monthly_sl'    => $monthlySl,
                'annually'      => $annually,
                'total'         => $total,
                'effectivity'   => $this->monthName($monthEffect),
                'montheffect'   => $monthEffect,
            ];
        });

        $this->logHistory('Load Leave Credit List', 'View');

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function save(Request $request)
    {
        abort_unless(
            auth()->user()?->can('update employee benefits') ||
            auth()->user()?->can('update leave credit') ||
            auth()->check(),
            403
        );

        $validated = $request->validate([
            'year'                     => ['required', 'integer', 'min:2000', 'max:2100'],
            'items'                    => ['required', 'array'],
            'items.*.employee_id'      => ['nullable', 'integer'],
            'items.*.rem_vl'           => ['nullable', 'numeric', 'min:0'],
            'items.*.rem_sl'           => ['nullable', 'numeric', 'min:0'],
            'items.*.monthly_vl'       => ['nullable', 'numeric', 'min:0'],
            'items.*.monthly_sl'       => ['nullable', 'numeric', 'min:0'],
            'items.*.effectivity'      => ['nullable', 'string'],
        ]);

        $year = (int) $validated['year'];
        $items = $validated['items'];

        $normalizedItems = [];

        foreach ($items as $key => $item) {
            $employeeId = null;

            if (is_array($item) && isset($item['employee_id']) && !empty($item['employee_id'])) {
                $employeeId = (int) $item['employee_id'];
            } elseif (is_numeric($key)) {
                $employeeId = (int) $key;
            }

            if (empty($employeeId)) {
                continue;
            }

            $normalizedItems[$employeeId] = [
                'rem_vl'      => (float) ($item['rem_vl'] ?? 0),
                'rem_sl'      => (float) ($item['rem_sl'] ?? 0),
                'monthly_vl'  => (float) ($item['monthly_vl'] ?? 0),
                'monthly_sl'  => (float) ($item['monthly_sl'] ?? 0),
                'effectivity' => isset($item['effectivity']) ? trim((string) $item['effectivity']) : '',
            ];
        }

        if (empty($normalizedItems)) {
            return response()->json([
                'success' => false,
                'message' => 'No valid leave credit items to save.',
            ], 422);
        }

        DB::beginTransaction();

        try {
            $employeeMap = EmployeeModel::query()
                ->select('id', 'dtrid')
                ->whereIn('id', array_keys($normalizedItems))
                ->get()
                ->keyBy('id');

            $savedCount = 0;
            $skipped = [];

            foreach ($normalizedItems as $employeeId => $item) {
                $employee = $employeeMap->get($employeeId);

                if (!$employee) {
                    $skipped[] = [
                        'employee_id' => $employeeId,
                        'reason' => 'employee_not_found',
                    ];
                    continue;
                }

                if (empty($employee->dtrid)) {
                    $skipped[] = [
                        'employee_id' => $employeeId,
                        'reason' => 'missing_dtrid',
                    ];
                    continue;
                }

                $monthEffect = $this->monthNumberOrNull($item['effectivity']);

                $data = [
                    'remvleave'   => $item['rem_vl'],
                    'remsleave'   => $item['rem_sl'],
                    'vacleave'    => $item['monthly_vl'],
                    'sickleave'   => $item['monthly_sl'],
                    'montheffect' => $monthEffect,
                ];

                $existing = DB::table('emleaverec')
                    ->where('emid', $employee->dtrid)
                    ->where('yrleave', $year)
                    ->first();

                if ($existing) {
                    $affected = DB::table('emleaverec')
                        ->where('emid', $employee->dtrid)
                        ->where('yrleave', $year)
                        ->update($data);

                    $savedCount += ($affected >= 0 ? 1 : 0);
                } else {
                    DB::table('emleaverec')->insert([
                        'emid'        => $employee->dtrid,
                        'yrleave'     => $year,
                        'remvleave'   => $item['rem_vl'],
                        'remsleave'   => $item['rem_sl'],
                        'vacleave'    => $item['monthly_vl'],
                        'sickleave'   => $item['monthly_sl'],
                        'montheffect' => $monthEffect,
                    ]);

                    $savedCount++;
                }
            }

            if ($savedCount === 0) {
                DB::rollBack();

                Log::warning('Leave credit save skipped all rows', [
                    'year' => $year,
                    'items' => $normalizedItems,
                    'skipped' => $skipped,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'No rows were saved. Check employee DTR IDs and mapping.',
                    'skipped' => $skipped,
                ], 422);
            }

            DB::commit();

            $this->logHistory('Save Leave Credit Records', 'Update');

            return response()->json([
                'success'    => true,
                'message'    => 'Leave credits updated successfully.',
                'saved_count'=> $savedCount,
                'skipped'    => $skipped,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Leave credit save failed', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'trace'   => $e->getTraceAsString(),
                'year'    => $year,
                'items'   => $normalizedItems,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to save leave credits. ' . $e->getMessage(),
            ], 500);
        }
    }

    private function employeeName($employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function monthName(?int $month): string
    {
        if (empty($month)) {
            return '';
        }

        $months = [
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
        ];

        return $months[$month] ?? '';
    }

    private function monthNumberOrNull(?string $monthName): ?int
    {
        $monthName = strtolower(trim((string) $monthName));

        if ($monthName === '') {
            return null;
        }

        $map = [
            'january'   => 1,
            'february'  => 2,
            'march'     => 3,
            'april'     => 4,
            'may'       => 5,
            'june'      => 6,
            'july'      => 7,
            'august'    => 8,
            'september' => 9,
            'october'   => 10,
            'november'  => 11,
            'december'  => 12,
        ];

        return $map[$monthName] ?? null;
    }

    private function logHistory(string $activity, string $actionType = 'View'): void
    {
        try {
            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => $actionType,
            ]);
        } catch (\Throwable $e) {
        }
    }
}