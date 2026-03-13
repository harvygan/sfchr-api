<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\System\LogHistory;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrFillingOvertimeClaimController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->logHistory('View DTR Overtime Claim Report Page', 'View');

        return view('pages.report.DTRFilling.OverTimeClaim');
    }

    public function list(Request $request)
    {
        $validated = $request->validate([
            'draw'     => ['nullable', 'numeric'],
            'start'    => ['nullable', 'numeric'],
            'length'   => ['nullable', 'numeric'],
            'from'     => ['nullable', 'date'],
            'to'       => ['nullable', 'date'],
            'employee' => ['nullable', 'string'],
        ]);

        $draw   = max((int) ($validated['draw'] ?? 1), 1);
        $start  = max((int) ($validated['start'] ?? 0), 0);
        $length = max((int) ($validated['length'] ?? 10), 1);

        $baseQuery = DB::table('ovtimereq as ot')
            ->leftJoin('employee as e', 'e.id', '=', 'ot.emid')
            ->where('ot.appreq', 1)
            ->where('ot.hrrec', 1);

        $filteredQuery = $this->applyFilters(clone $baseQuery, $validated);

        $recordsTotal = DB::table('ovtimereq as ot')
            ->where('ot.appreq', 1)
            ->where('ot.hrrec', 1)
            ->count();

        $recordsFiltered = (clone $filteredQuery)->count('ot.id');

        $rows = $filteredQuery
            ->select(
                'ot.id',
                'ot.emid',
                'ot.datefiling',
                'ot.dincfdate',
                'ot.dinctdate',
                'ot.accomplish',
                'e.fname',
                'e.mname',
                'e.lname'
            )
            ->orderByDesc('ot.datefiling')
            ->orderByDesc('ot.id')
            ->offset($start)
            ->limit($length)
            ->get();

        $data = $rows->map(function ($row) {
            return [
                'employee_name' => $this->formatEmployeeName(
                    $row->fname ?? null,
                    $row->mname ?? null,
                    $row->lname ?? null,
                    $row->emid ?? null
                ),
                'filing_date'    => $this->formatDate($row->datefiling),
                'inclusive_date' => $this->buildInclusiveDate($row->dincfdate, $row->dinctdate),
                'accomplishment' => $this->nullText($row->accomplish),
            ];
        })->values();

        $this->logHistory(
            'Load DTR Overtime Claim Report: ' . json_encode([
                'from'     => $validated['from'] ?? null,
                'to'       => $validated['to'] ?? null,
                'employee' => $validated['employee'] ?? null,
                'start'    => $start,
                'length'   => $length,
            ]),
            'View'
        );

        return response()->json([
            'draw'            => $draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $data,
        ]);
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $employee = trim((string) ($filters['employee'] ?? ''));

        if (!empty($from)) {
            $query->whereDate('ot.datefiling', '>=', $from);
        }

        if (!empty($to)) {
            $query->whereDate('ot.datefiling', '<=', $to);
        }

        if ($employee !== '') {
            $lname = $employee;
            $fname = '';

            if (str_contains($employee, ',')) {
                [$lname, $fname] = array_map('trim', explode(',', $employee, 2));
            }

            $query->where(function ($q) use ($employee, $lname, $fname) {
                if ($fname !== '') {
                    $q->where('e.lname', 'like', $lname . '%')
                      ->where('e.fname', 'like', $fname . '%');
                } else {
                    $q->where('e.fname', 'like', '%' . $employee . '%')
                      ->orWhere('e.lname', 'like', '%' . $employee . '%')
                      ->orWhere('e.mname', 'like', '%' . $employee . '%');
                }
            });
        }

        return $query;
    }

    private function formatEmployeeName(?string $fname, ?string $mname, ?string $lname, $emid): string
    {
        $fullName = trim(implode(' ', array_filter([
            $fname ? trim($fname) : null,
            $mname ? trim($mname) : null,
            $lname ? trim($lname) : null,
        ])));

        return $fullName !== '' ? $fullName : 'EMID: ' . ($emid ?? '-');
    }

    private function nullText($value, string $fallback = '-'): string
    {
        $text = trim((string) ($value ?? ''));
        return $text !== '' ? $text : $fallback;
    }

    private function formatDate($value): string
    {
        if (empty($value) || $value === '0000-00-00') {
            return '-';
        }

        try {
            return Carbon::parse($value)->format('m/d/Y');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    private function buildInclusiveDate($from, $to): string
    {
        $fromDate = $this->formatDate($from);
        $toDate   = $this->formatDate($to);

        if ($fromDate === '-' && $toDate === '-') {
            return '-';
        }

        if ($fromDate !== '-' && $toDate !== '-') {
            return $fromDate === $toDate
                ? $fromDate
                : $fromDate . ' - ' . $toDate;
        }

        return $fromDate !== '-' ? $fromDate : $toDate;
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
            // ignore logging failure
        }
    }
}