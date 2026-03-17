<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DtrRecordController extends Controller
{
    public function index()
    {
        return view('pages.transaction.daily_time_record.dtr_record');
    }

    public function load(Request $request)
    {
        $validated = $request->validate([
            'branch'     => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'month'      => ['required'],
            'year'       => ['required'],
            'cutoff'     => ['required'],
            'base_from'  => ['nullable', 'date'],
            'base_to'    => ['nullable', 'date'],
        ]);

        [$from, $to] = $this->resolveRange(
            (string) $validated['month'],
            (string) $validated['year'],
            (string) $validated['cutoff'],
            $validated['base_from'] ?? null,
            $validated['base_to'] ?? null
        );

        $employees = EmployeeModel::query()
            ->select([
                'employee.id',
                'employee.dtrid',
                'employee.ecode',
                'employee.lname',
                'employee.fname',
                'employee.mname',
                'employee.branch',
                'employee.dept',
            ])
            ->when(!empty($validated['branch']), function ($query) use ($validated) {
                $query->where('employee.branch', $validated['branch']);
            })
            ->when(!empty($validated['department']), function ($query) use ($validated) {
                $query->where('employee.dept', $validated['department']);
            })
            ->orderBy('employee.lname')
            ->orderBy('employee.fname')
            ->orderBy('employee.mname')
            ->get();

        $employeeIds = $employees->pluck('id')->filter()->values();
        $dtrIds = $employees->pluck('dtrid')->filter()->values();

        $statusMap = [];
        if (Schema::hasTable('emsalary')) {
            $statusMap = DB::table('emsalary')
                ->select('emid', 'emstat')
                ->whereIn('emid', $employeeIds)
                ->get()
                ->mapWithKeys(function ($row) {
                    return [(int) $row->emid => (int) ($row->emstat ?? 1)];
                })
                ->toArray();
        }

        $lateMap = $this->loadLateMapFromEvalTime($dtrIds, $from, $to);
        $postedLateMap = $this->loadPostedLateMap(
            $dtrIds,
            str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT),
            (int) $validated['year'],
            $this->normalizePeriod((string) $validated['cutoff'])
        );
        $otMap = $this->loadOtMapFromEvalTime($dtrIds, $from, $to);
        $otFallbackMap = $this->loadOtFallbackMap($dtrIds, $from, $to);

        $rows = [];
        foreach ($employees as $index => $employee) {
            $rid = (int) $employee->id;
            $rdtrid = (string) ($employee->dtrid ?? '');
            $rcode = (string) ($employee->ecode ?? $employee->id);

            $emStatus = (int) ($statusMap[$rid] ?? 1);
            $disEmStatus = $emStatus === 0 ? 'Regular' : 'Probationary';

            $rawLate = (float) ($lateMap[$rdtrid] ?? 0);
            $postedLate = (float) ($postedLateMap[$rdtrid] ?? 0);
            $remainingLate = $rawLate - $postedLate;
            if ($remainingLate < 0) {
                $remainingLate = 0;
            }

            $otMinutes = (float) ($otMap[$rdtrid] ?? 0);
            if ($otMinutes <= 0) {
                $otMinutes = (float) ($otFallbackMap[$rdtrid] ?? 0);
            }

            $rows[] = [
                'no'      => $index + 1,
                'dtrid'   => $rdtrid,
                'empid'   => $rcode,
                'name'    => $this->employeeName($employee),
                'status'  => $disEmStatus,
                'late'    => $this->gdayhrmin($remainingLate),
                'ot'      => $this->gdayhrmin($otMinutes),
                'late_raw_minutes'   => round($remainingLate, 2),
                'ot_raw_minutes'     => round($otMinutes, 2),
            ];
        }

        return response()->json([
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    public function monthlyList(Request $request)
    {
        $validated = $request->validate([
            'branch'     => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'month'      => ['required'],
            'year'       => ['required'],
        ]);

        if (!Schema::hasTable('dtrmonsched')) {
            return response()->json([
                'data' => [
                    'list' => [],
                ],
            ]);
        }

        $rows = DB::table('dtrmonsched as dms')
            ->join('employee as e', 'e.id', '=', 'dms.emid')
            ->when(!empty($validated['branch']), function ($query) use ($validated) {
                $query->where('e.branch', $validated['branch']);
            })
            ->when(!empty($validated['department']), function ($query) use ($validated) {
                $query->where('e.dept', $validated['department']);
            })
            ->where('dms.mnth', str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT))
            ->where('dms.yr', (int) $validated['year'])
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->get([
                'dms.emid as employee_id',
                'e.lname',
                'e.fname',
                'e.mname',
            ]);

        $list = $rows->map(function ($row, $index) {
            return [
                'no'            => $index + 1,
                'employee_id'   => (int) $row->employee_id,
                'employee_name' => trim(
                    ($row->lname ?? '') . ', ' .
                    ($row->fname ?? '') .
                    (!empty($row->mname) ? ' ' . $row->mname : '')
                ),
            ];
        })->values();

        return response()->json([
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,dat'],
        ]);

        if (!Schema::hasTable('dtrmac')) {
            return response()->json([
                'status' => false,
                'message' => 'Table dtrmac does not exist.',
            ], 422);
        }

        try {
            $path = $request->file('file')->getRealPath();
            $handle = fopen($path, 'r');

            if (!$handle) {
                return response()->json([
                    'status' => false,
                    'message' => 'Unable to read file.',
                ], 422);
            }

            $header = fgetcsv($handle, 0, ',');

            $inserted = 0;

            while (($row = fgetcsv($handle, 0, ',')) !== false) {
                if (count($row) < 4) {
                    continue;
                }

                $emid = trim((string) $row[0]);
                $dateTimeRaw = trim((string) $row[1]);
                $dno = trim((string) $row[2]);
                $dtype = trim((string) $row[3]);

                if ($emid === '' || $dateTimeRaw === '') {
                    continue;
                }

                $dt = date_create($dateTimeRaw);
                if (!$dt) {
                    continue;
                }

                $ddate = $dt->format('Y-m-d');
                $dtime = $dt->format('H:i');

                $exists = DB::table('dtrmac')
                    ->where('emid', $emid)
                    ->where('ddate', $ddate)
                    ->where('dtime', $dtime)
                    ->where('dtype', $dtype)
                    ->exists();

                if (!$exists) {
                    DB::table('dtrmac')->insert([
                        'emid'  => $emid,
                        'ddate' => $ddate,
                        'dtime' => $dtime,
                        'dno'   => $dno,
                        'dtype' => $dtype,
                    ]);
                    $inserted++;
                }
            }

            fclose($handle);

            return response()->json([
                'status'  => true,
                'message' => "Imported successfully. {$inserted} record(s) added.",
            ]);
        } catch (\Throwable $e) {
            Log::error('DTR import failed', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => false,
                'message' => 'Import failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function deleteBatch(Request $request)
    {
        $validated = $request->validate([
            'month'      => ['required'],
            'year'       => ['required'],
            'cutoff'     => ['required'],
            'base_from'  => ['nullable', 'date'],
            'base_to'    => ['nullable', 'date'],
        ]);

        [$from, $to] = $this->resolveRange(
            (string) $validated['month'],
            (string) $validated['year'],
            (string) $validated['cutoff'],
            $validated['base_from'] ?? null,
            $validated['base_to'] ?? null
        );

        if (Schema::hasTable('dtrrec')) {
            DB::table('dtrrec')
                ->whereBetween('dtrdate', [$from, $to])
                ->delete();
        }

        if (Schema::hasTable('dtrrecprint')) {
            DB::table('dtrrecprint')
                ->whereBetween('dtrdate', [$from, $to])
                ->delete();
        }

        if (Schema::hasTable('evaltime')) {
            DB::table('evaltime')
                ->whereBetween('ddate', [$from, $to])
                ->delete();
        }

        return response()->json([
            'status'  => true,
            'message' => 'DTR records deleted successfully.',
        ]);
    }

    public function deleteOne(Request $request)
    {
        $validated = $request->validate([
            'dtrid'      => ['required'],
            'month'      => ['required'],
            'year'       => ['required'],
            'cutoff'     => ['required'],
            'base_from'  => ['nullable', 'date'],
            'base_to'    => ['nullable', 'date'],
        ]);

        [$from, $to] = $this->resolveRange(
            (string) $validated['month'],
            (string) $validated['year'],
            (string) $validated['cutoff'],
            $validated['base_from'] ?? null,
            $validated['base_to'] ?? null
        );

        $dtrid = (string) $validated['dtrid'];

        if (Schema::hasTable('dtrrec')) {
            DB::table('dtrrec')
                ->where('emid', $dtrid)
                ->whereBetween('dtrdate', [$from, $to])
                ->delete();
        }

        if (Schema::hasTable('dtrrecprint')) {
            DB::table('dtrrecprint')
                ->where('emid', $dtrid)
                ->whereBetween('dtrdate', [$from, $to])
                ->delete();
        }

        if (Schema::hasTable('evaltime')) {
            DB::table('evaltime')
                ->where('emdtrid', $dtrid)
                ->whereBetween('ddate', [$from, $to])
                ->delete();
        }

        return response()->json([
            'status'  => true,
            'message' => 'Employee DTR records deleted successfully.',
        ]);
    }

    public function dtrAll(Request $request)
    {
        $validated = $request->validate([
            'dtrid'      => ['required'],
            'month'      => ['required'],
            'year'       => ['required'],
            'cutoff'     => ['required'],
            'base_from'  => ['nullable', 'date'],
            'base_to'    => ['nullable', 'date'],
        ]);

        [$from, $to] = $this->resolveRange(
            (string) $validated['month'],
            (string) $validated['year'],
            (string) $validated['cutoff'],
            $validated['base_from'] ?? null,
            $validated['base_to'] ?? null
        );

        if (!Schema::hasTable('dtrrec')) {
            return response()->json([
                'data' => [
                    'list' => [],
                ],
            ]);
        }

        $rows = DB::table('dtrrec')
            ->where('emid', (string) $validated['dtrid'])
            ->whereBetween('dtrdate', [$from, $to])
            ->orderBy('dtrdate')
            ->get([
                'id',
                'dtrdate',
                'amin',
                'amout',
                'pmin',
                'pmout',
                'otin',
                'otout',
                'olev',
                'cntprob',
                'otdtr',
            ]);

        return response()->json([
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    public function evaluateAll(Request $request)
    {
        return response()->json([
            'status'  => false,
            'message' => 'Full old-PS evaluation engine is not yet ported. The list/import/monthly/delete logic is already aligned with old PS source tables.',
        ], 422);
    }

    public function evaluateMonthlyAll(Request $request)
    {
        return response()->json([
            'status'  => false,
            'message' => 'Full monthly DTR evaluation is not yet ported from old PS.',
        ], 422);
    }

    public function evaluateOne(Request $request)
    {
        return response()->json([
            'status'  => false,
            'message' => 'Individual DTR evaluation is not yet ported from old PS.',
        ], 422);
    }

    public function evaluateOtOne(Request $request)
    {
        return response()->json([
            'status'  => false,
            'message' => 'Individual OT evaluation is not yet ported from old PS.',
        ], 422);
    }

    private function loadLateMapFromEvalTime($dtrIds, string $from, string $to): array
    {
        if (!Schema::hasTable('evaltime') || $dtrIds->isEmpty()) {
            return [];
        }

        return DB::table('evaltime')
            ->select(
                'emdtrid',
                DB::raw('COALESCE(SUM(nlateam),0) + COALESCE(SUM(nlateoutam),0) + COALESCE(SUM(nlatepm),0) + COALESCE(SUM(nlateoutpm),0) as nolate')
            )
            ->whereIn('emdtrid', $dtrIds)
            ->whereBetween('ddate', [$from, $to])
            ->groupBy('emdtrid')
            ->get()
            ->mapWithKeys(function ($row) {
                return [(string) $row->emdtrid => (float) ($row->nolate ?? 0)];
            })
            ->toArray();
    }

    private function loadPostedLateMap($dtrIds, string $month, int $year, string $type): array
    {
        if (!Schema::hasTable('laterecordpost') || $dtrIds->isEmpty()) {
            return [];
        }

        return DB::table('laterecordpost')
            ->select('emid', DB::raw('COALESCE(SUM(totnolate),0) as total_posted'))
            ->whereIn('emid', $dtrIds)
            ->where('recmon', $month)
            ->where('recyr', $year)
            ->where('rtype', $type)
            ->groupBy('emid')
            ->get()
            ->mapWithKeys(function ($row) {
                return [(string) $row->emid => (float) ($row->total_posted ?? 0)];
            })
            ->toArray();
    }

    private function loadOtMapFromEvalTime($dtrIds, string $from, string $to): array
    {
        if (!Schema::hasTable('evaltime') || $dtrIds->isEmpty()) {
            return [];
        }

        return DB::table('evaltime')
            ->select('emdtrid', DB::raw('COALESCE(SUM(otime),0) as total_ot'))
            ->whereIn('emdtrid', $dtrIds)
            ->whereBetween('ddate', [$from, $to])
            ->groupBy('emdtrid')
            ->get()
            ->mapWithKeys(function ($row) {
                return [(string) $row->emdtrid => (float) ($row->total_ot ?? 0)];
            })
            ->toArray();
    }

    private function loadOtFallbackMap($dtrIds, string $from, string $to): array
    {
        if ($dtrIds->isEmpty()) {
            return [];
        }

        $table = null;
        if (Schema::hasTable('ovtimeset')) {
            $table = 'ovtimeset';
        } elseif (Schema::hasTable('ovtimerecset')) {
            $table = 'ovtimerecset';
        }

        if (!$table) {
            return [];
        }

        $dtremidColumn = Schema::hasColumn($table, 'dtremid') ? 'dtremid' : (Schema::hasColumn($table, 'emid') ? 'emid' : null);
        $dateColumn = Schema::hasColumn($table, 'ddate') ? 'ddate' : null;
        $hoursColumn = Schema::hasColumn($table, 'nohrs') ? 'nohrs' : (Schema::hasColumn($table, 'hours') ? 'hours' : null);

        if (!$dtremidColumn || !$dateColumn || !$hoursColumn) {
            return [];
        }

        $rows = DB::table($table)
            ->select($dtremidColumn . ' as emdtrid', $hoursColumn . ' as nohrs')
            ->whereIn($dtremidColumn, $dtrIds)
            ->whereBetween($dateColumn, [$from, $to])
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $key = (string) $row->emdtrid;
            if (!isset($map[$key])) {
                $map[$key] = 0;
            }
            $map[$key] += ((float) ($row->nohrs ?? 0)) * 60;
        }

        return $map;
    }

    private function resolveRange(
        string $month,
        string $year,
        string $cutoff,
        ?string $baseFrom,
        ?string $baseTo
    ): array {
        if (!empty($baseFrom) && !empty($baseTo)) {
            return [$baseFrom, $baseTo];
        }

        $month = str_pad($month, 2, '0', STR_PAD_LEFT);
        $year = (int) $year;
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, (int) $month, $year);

        if ($cutoff === '1' || $cutoff === '15') {
            return [
                "{$year}-{$month}-01",
                "{$year}-{$month}-15",
            ];
        }

        if ($cutoff === '2' || $cutoff === '30') {
            return [
                "{$year}-{$month}-16",
                "{$year}-{$month}-{$daysInMonth}",
            ];
        }

        return [
            "{$year}-{$month}-01",
            "{$year}-{$month}-{$daysInMonth}",
        ];
    }

    private function normalizePeriod(string $cutoff): string
    {
        return match ($cutoff) {
            '15' => '1',
            '30' => '2',
            default => $cutoff,
        };
    }

    private function gdayhrmin($minutes): string
    {
        $minutes = (int) round((float) $minutes);

        $day = floor($minutes / 480);
        $hour = floor(($minutes - ($day * 480)) / 60);
        $min = $minutes - ($day * 480) - ($hour * 60);

        if ($day > 0) {
            return $day . 'd ' . $hour . 'h ' . $min . 'm';
        }

        if ($hour > 0) {
            return $hour . 'h ' . $min . 'm';
        }

        if ($min > 0) {
            return $min . 'm';
        }

        return '0';
    }

    private function employeeName($employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }
}