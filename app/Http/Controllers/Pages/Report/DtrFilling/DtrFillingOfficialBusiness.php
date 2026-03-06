<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;

use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\OBTime;

class DtrFillingOfficialBusiness extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        return view('pages.report.DTRFilling.OfficialBusiness', compact(
            'branches',
            'departments'
        ));
    }

    public function list(Request $request)
    {
        try {
            $keyword = trim((string) $request->employee);
            $lname = $keyword;
            $fname = '';

            if (str_contains($keyword, ',')) {
                $parts = explode(',', $keyword, 2);
                $lname = trim($parts[0] ?? '');
                $fname = trim($parts[1] ?? '');
            }

            $rows = OBTime::query()
                ->with([
                    'employee:id,dtrid,lname,fname,mname,branch,dept',
                    'notedEmployee:id,dtrid,lname,fname,mname',
                ])
                ->where('typerec', '1')
                ->where('obtype', '1')
                ->when(!empty($request->date_from), function ($q) use ($request) {
                    $q->where('filingdate', '>=', $request->date_from);
                })
                ->when(!empty($request->date_to), function ($q) use ($request) {
                    $q->where('filingdate', '<=', $request->date_to);
                })
                ->whereHas('employee', function ($q) use ($request, $lname, $fname) {
                    if (!empty($request->branch)) {
                        $q->where('branch', $request->branch);
                    }

                    if (!empty($request->department)) {
                        $q->where('dept', $request->department);
                    }

                    if ($lname !== '') {
                        $q->where('lname', 'like', $lname . '%');
                    }

                    if ($fname !== '') {
                        $q->where('fname', 'like', $fname . '%');
                    }
                })
                ->orderByDesc('filingdate')
                ->get();

            $data = $rows->map(function ($row) {
                $emp = $row->employee;
                $sup = $row->notedEmployee;

                $employeeName = $emp
                    ? trim($emp->lname . ', ' . $emp->fname . (!empty($emp->mname) ? ' ' . $emp->mname : ''), " ,")
                    : '';

                $superiorName = $sup
                    ? trim($sup->lname . ', ' . $sup->fname . (!empty($sup->mname) ? ' ' . substr($sup->mname, 0, 1) . '.' : ''), " ,")
                    : '';

                return [
                    'employee_name' => $employeeName,
                    'date_filed'    => $this->formatDate($row->filingdate),
                    'purpose'       => $row->lpurpos ?? '',
                    'effectivity'   => $this->buildEffectivity($row->dfdate, $row->dtdate),
                    'am_in'         => $this->formatTime($row->tinam),
                    'am_out'        => $this->formatTime($row->toutam),
                    'pm_in'         => $this->formatTime($row->tinpm),
                    'pm_out'        => $this->formatTime($row->toutpm),
                    'superior'      => $superiorName,
                ];
            });

            return response()->json([
                'data' => $data
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'data' => [],
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
    }

    private function formatDate($value)
    {
        if (empty($value) || $value === '0000-00-00') {
            return '';
        }

        try {
            return Carbon::parse($value)->format('m/d/Y');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    private function formatTime($value)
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

    private function buildEffectivity($from, $to)
    {
        $fromDate = $this->formatDate($from);
        $toDate = $this->formatDate($to);

        if ($fromDate && $toDate) {
            return $fromDate === $toDate
                ? $fromDate
                : $fromDate . '-' . $toDate;
        }

        return $fromDate ?: $toDate;
    }
}