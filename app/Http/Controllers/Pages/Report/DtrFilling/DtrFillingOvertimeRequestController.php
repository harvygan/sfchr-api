<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;

class DtrFillingOvertimeRequestController extends Controller
{
    public function index()
    {
        return view('pages.report.DTRFilling.OverTimeRequest');
    }

    public function list(Request $request)
    {
        try {
            $fromDate = $request->input('from');
            $toDate = $request->input('to');
            $employeeKeyword = trim((string) $request->input('employee'));

            $query = DB::table('ovtimereq as ot')
                ->leftJoin('employee as e', 'e.id', '=', 'ot.emid');

            $this->applyFilters($query, $fromDate, $toDate, $employeeKeyword);

            $rows = $query
                ->select(
                    'ot.id',
                    'ot.emid',
                    'ot.datefiling',
                    'ot.dincfdate',
                    'ot.dinctdate',
                    'ot.purpose',
                    'ot.targetacc',
                    'e.fname',
                    'e.mname',
                    'e.lname'
                )
                ->orderByDesc('ot.datefiling')
                ->orderByDesc('ot.id')
                ->get();

            $data = $rows->map(function ($row) {
                return [
                    'id'             => $row->id,
                    'employee_name'  => $this->formatEmployeeName(
                        $row->fname ?? null,
                        $row->mname ?? null,
                        $row->lname ?? null,
                        $row->emid ?? null
                    ),
                    'filing_date'    => $this->formatDate($row->datefiling),
                    'inclusive_date' => $this->buildInclusiveDate($row->dincfdate, $row->dinctdate),
                    'purpose'        => $this->nullText($row->purpose),
                    'target'         => $this->nullText($row->targetacc),
                ];
            })->values();

            return response()->json([
                'status' => 'success',
                'data'   => $data,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'data'    => [],
                'message' => $e->getMessage(),
                'line'    => $e->getLine(),
                'file'    => $e->getFile(),
            ], 500);
        }
    }

    private function applyFilters(Builder $query, ?string $fromDate, ?string $toDate, string $employeeKeyword): void
    {
        if (!empty($fromDate)) {
            $query->whereDate('ot.datefiling', '>=', $fromDate);
        }

        if (!empty($toDate)) {
            $query->whereDate('ot.datefiling', '<=', $toDate);
        }

        if ($employeeKeyword !== '') {
            $query->where(function ($q) use ($employeeKeyword) {
                $q->where('e.fname', 'like', "%{$employeeKeyword}%")
                  ->orWhere('e.mname', 'like', "%{$employeeKeyword}%")
                  ->orWhere('e.lname', 'like', "%{$employeeKeyword}%");
            });
        }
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
        $toDate = $this->formatDate($to);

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

    private function nullText($value, string $fallback = '-'): string
    {
        $text = trim((string) ($value ?? ''));
        return $text !== '' ? $text : $fallback;
    }
}