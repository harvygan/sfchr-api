<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\ComBranch;
use App\Models\DepartmentModel;

class DtrFillingTravelOrderController extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        return view('pages.report.DTRFilling.TravelOrder', compact(
            'branches',
            'departments'
        ));
    }

    public function list(Request $request)
    {
        try {
            $query = DB::table('obtime as t')
                ->leftJoin('employee as e', 'e.dtrid', '=', 't.dtremid')
                ->leftJoin('employee as s', 's.id', '=', 't.noteid')
                ->select(
                    't.id',
                    't.dtremid',
                    't.noteid',
                    't.typerec',
                    't.obtype',
                    't.filingdate',
                    't.dfdate',
                    't.dtdate',
                    't.lpurpos',
                    't.tinam',
                    't.toutam',
                    't.tinpm',
                    't.toutpm',
                    'e.fname as efname',
                    'e.mname as emname',
                    'e.lname as elname',
                    'e.branch as ebranch',
                    'e.dept as edept',
                    's.fname as sfname',
                    's.mname as smname',
                    's.lname as slname'
                );

            if (!empty($request->date_from)) {
                $query->whereDate('t.filingdate', '>=', $request->date_from);
            }

            if (!empty($request->date_to)) {
                $query->whereDate('t.filingdate', '<=', $request->date_to);
            }

            if (!empty($request->branch)) {
                $query->where('e.branch', $request->branch);
            }

            if (!empty($request->department)) {
                $query->where('e.dept', $request->department);
            }

            if (!empty($request->employee)) {
                $kw = trim((string) $request->employee);
                $query->where(function ($q) use ($kw) {
                    $q->where('e.fname', 'like', "%{$kw}%")
                      ->orWhere('e.mname', 'like', "%{$kw}%")
                      ->orWhere('e.lname', 'like', "%{$kw}%");
                });
            }

            $rows = $query
                ->orderBy('t.filingdate', 'desc')
                ->orderBy('t.id', 'desc')
                ->limit(500)
                ->get();

            $data = $rows->map(function ($row) {
                return [
                    'employee_name' => $this->formatEmployeeName(
                        $row->efname ?? null,
                        $row->emname ?? null,
                        $row->elname ?? null,
                        $row->dtremid ?? null
                    ),
                    'date_filed'  => $this->formatDate($row->filingdate),
                    'purpose'     => $this->nullText($row->lpurpos),
                    'effectivity' => $this->buildInclusiveDate($row->dfdate, $row->dtdate),
                    'am_in'       => $this->formatTime($row->tinam),
                    'am_out'      => $this->formatTime($row->toutam),
                    'pm_in'       => $this->formatTime($row->tinpm),
                    'pm_out'      => $this->formatTime($row->toutpm),
                    'superior'    => $this->formatSuperiorName(
                        $row->sfname ?? null,
                        $row->smname ?? null,
                        $row->slname ?? null,
                        $row->noteid ?? null
                    ),
                ];
            })->values();

            return response()->json([
                'data' => $data
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'data'    => [],
                'message' => $e->getMessage(),
                'line'    => $e->getLine(),
                'file'    => $e->getFile(),
            ], 500);
        }
    }

    private function formatEmployeeName(?string $fname, ?string $mname, ?string $lname, $fallbackId): string
    {
        $parts = array_filter([
            $lname ? trim($lname) . ',' : null,
            $fname ? trim($fname) : null,
            $mname ? trim($mname) : null,
        ]);

        $fullName = trim(implode(' ', $parts));

        return $fullName !== '' ? $fullName : 'DTR ID: ' . ($fallbackId ?? '-');
    }

    private function formatSuperiorName(?string $fname, ?string $mname, ?string $lname, $fallbackId): string
    {
        $parts = array_filter([
            $lname ? trim($lname) . ',' : null,
            $fname ? trim($fname) : null,
            $mname ? trim($mname) : null,
        ]);

        $fullName = trim(implode(' ', $parts));

        return $fullName !== '' ? $fullName : 'ID: ' . ($fallbackId ?? '-');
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

    private function formatTime($value): string
    {
        if (empty($value)) {
            return '-';
        }

        $raw = trim((string) $value);

        if (
            $raw === '00:00:00' ||
            $raw === '0:00:00' ||
            $raw === '00:00' ||
            $raw === '0'
        ) {
            return '-';
        }

        try {
            return Carbon::parse($raw)->format('h:i a');
        } catch (\Throwable $e) {
            return $raw;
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