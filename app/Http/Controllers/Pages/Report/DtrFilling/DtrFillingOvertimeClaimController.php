<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;

class DtrFillingOvertimeClaimController extends Controller
{
    public function index()
    {
        return view('pages.report.DTRFilling.OverTimeClaim');
    }

    public function list(Request $request)
    {
        try {
            $draw   = (int) $request->input('draw', 1);
            $start  = max((int) $request->input('start', 0), 0);
            $length = max((int) $request->input('length', 10), 1);

            $baseQuery = DB::table('ovtimereq as ot')
                ->leftJoin('employee as e', 'e.dtrid', '=', 'ot.emid');

            $recordsTotal = DB::table('ovtimereq')->count();

            $filteredQuery = $this->applyFilters(clone $baseQuery, $request);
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

            return response()->json([
                'draw'            => $draw,
                'recordsTotal'    => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data'            => $data,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'draw'            => (int) $request->input('draw', 1),
                'recordsTotal'    => 0,
                'recordsFiltered' => 0,
                'data'            => [],
                'message'         => $e->getMessage(),
                'line'            => $e->getLine(),
                'file'            => $e->getFile(),
            ], 500);
        }
    }

    private function applyFilters(Builder $query, Request $request): Builder
    {
        $from = $request->input('from');
        $to = $request->input('to');
        $employee = trim((string) $request->input('employee'));

        if (!empty($from)) {
            $query->whereDate('ot.datefiling', '>=', $from);
        }

        if (!empty($to)) {
            $query->whereDate('ot.datefiling', '<=', $to);
        }

        if ($employee !== '') {
            $query->where(function ($q) use ($employee) {
                $q->where('e.fname', 'like', "%{$employee}%")
                  ->orWhere('e.lname', 'like', "%{$employee}%")
                  ->orWhere('e.mname', 'like', "%{$employee}%");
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
            return $fromDate === $toDate ? $fromDate : $fromDate . ' - ' . $toDate;
        }

        return $fromDate !== '-' ? $fromDate : $toDate;
    }
}