<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\OBTime;
use App\Models\System\LogHistory;

class DtrFillingOfficialBusiness extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report official business'), 403);

        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = DepartmentModel::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->logHistory('View Official Business Time Report Page', 'View');

        return view('pages.report.DTRFilling.OfficialBusiness', compact(
            'branches',
            'departments'
        ));
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report official business'), 403);

        $validated = $request->validate([
            'date_from'  => ['nullable', 'date'],
            'date_to'    => ['nullable', 'date'],
            'branch'     => ['nullable', 'numeric'],
            'department' => ['nullable', 'numeric'],
            'employee'   => ['nullable', 'string'],
        ]);

        $rows = $this->buildQuery($validated)->get();

        $data = $rows->map(function (OBTime $row) {
            $emp = $row->employee;
            $sup = $row->notedEmployee;

            $employeeName = $emp
                ? trim(
                    ($emp->lname ?? '') . ', ' .
                    ($emp->fname ?? '') .
                    (!empty($emp->mname) ? ' ' . $emp->mname : '')
                , ' ,')
                : ('DTRID: ' . ($row->dtremid ?? 'UNKNOWN'));

            $superiorName = $sup
                ? trim(
                    ($sup->lname ?? '') . ', ' .
                    ($sup->fname ?? '') .
                    (!empty($sup->mname) ? ' ' . substr($sup->mname, 0, 1) . '.' : '')
                , ' ,')
                : ($row->noteid ? ('EMPID: ' . $row->noteid) : '');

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

        $this->logHistory(
            'Load Official Business Time Report: ' . json_encode($validated),
            'View'
        );

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    private function buildQuery(array $filters)
    {
        abort_unless(auth()->user()?->can('report official business'), 403);

        $keyword = trim((string) ($filters['employee'] ?? ''));
        $lname = $keyword;
        $fname = '';

        if (str_contains($keyword, ',')) {
            [$lname, $fname] = array_map('trim', explode(',', $keyword, 2));
        }

        return OBTime::query()
            ->with([
                'employee:id,dtrid,lname,fname,mname,branch,dept',
                'notedEmployee:id,lname,fname,mname',
            ])
            ->where('typerec', 1)
            ->where('obtype', 1)
            ->when(
                !empty($filters['date_from']),
                fn ($q) => $q->whereDate('filingdate', '>=', $filters['date_from'])
            )
            ->when(
                !empty($filters['date_to']),
                fn ($q) => $q->whereDate('filingdate', '<=', $filters['date_to'])
            )
            ->whereHas('employee', function ($q) use ($filters, $keyword, $lname, $fname) {
                if (!empty($filters['branch'])) {
                    $q->where('branch', (int) $filters['branch']);
                }

                if (!empty($filters['department'])) {
                    $q->where('dept', (int) $filters['department']);
                }

                if ($keyword !== '') {
                    $q->where(function ($inner) use ($keyword, $lname, $fname) {
                        if ($fname !== '') {
                            $inner->where('lname', 'like', $lname . '%')
                                  ->where('fname', 'like', $fname . '%');
                        } else {
                            $inner->where('lname', 'like', $keyword . '%')
                                  ->orWhere('fname', 'like', $keyword . '%')
                                  ->orWhere('mname', 'like', $keyword . '%');
                        }
                    });
                }
            })
            ->orderByDesc('filingdate')
            ->limit(2000);
    }

    private function formatDate($value): string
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

    private function buildEffectivity($from, $to): string
    {
        abort_unless(auth()->user()?->can('report official business'), 403);
        
        $fromDate = $this->formatDate($from);
        $toDate = $this->formatDate($to);

        if ($fromDate && $toDate) {
            return $fromDate === $toDate
                ? $fromDate
                : $fromDate . ' - ' . $toDate;
        }

        return $fromDate ?: $toDate;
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
            // do not break page if logging fails
        }
    }
}