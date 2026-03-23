<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\OBTime;
use App\Models\System\LogHistory;

class DtrFillingTravelOrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report travel order'), 403);

        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = DepartmentModel::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->logHistory('View Travel Order Report Page', 'View');

        return view('pages.report.DTRFilling.TravelOrder', compact(
            'branches',
            'departments'
        ));
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report travel order'), 403);
        
        $validated = $request->validate([
            'date_from'  => ['nullable', 'date'],
            'date_to'    => ['nullable', 'date'],
            'branch'     => ['nullable', 'numeric'],
            'department' => ['nullable', 'numeric'],
            'employee'   => ['nullable', 'string'],
        ]);

        try {
            $rows = $this->buildQuery($validated)
                ->orderByDesc('filingdate')
                ->orderByDesc('id')
                ->limit(500)
                ->get();

            $data = $rows->map(function (OBTime $row) {
                $employee = $row->employee;
                $superior = $row->notedEmployee;

                return [
                    'employee_name' => $this->formatEmployeeName(
                        $employee?->fname,
                        $employee?->mname,
                        $employee?->lname,
                        $row->dtremid
                    ),
                    'date_filed'  => $this->formatDate($row->filingdate),
                    'purpose'     => $this->nullText($row->lpurpos),
                    'effectivity' => $this->buildInclusiveDate($row->dfdate, $row->dtdate),
                    'am_in'       => $this->formatTime($row->tinam),
                    'am_out'      => $this->formatTime($row->toutam),
                    'pm_in'       => $this->formatTime($row->tinpm),
                    'pm_out'      => $this->formatTime($row->toutpm),
                    'superior'    => $this->formatSuperiorName(
                        $superior?->fname,
                        $superior?->mname,
                        $superior?->lname,
                        $row->noteid
                    ),
                ];
            })->values();

            $this->logHistory(
                'Load Travel Order Report: ' . json_encode($validated),
                'View'
            );

            return response()->json([
                'status' => true,
                'data' => $data,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'data'    => [],
                'message' => $e->getMessage(),
                'line'    => $e->getLine(),
                'file'    => $e->getFile(),
            ], 500);
        }
    }

    private function buildQuery(array $filters)
    {
        $keyword = trim((string) ($filters['employee'] ?? ''));
        $lname = $keyword;
        $fname = '';

        if (str_contains($keyword, ',')) {
            [$lname, $fname] = array_map('trim', explode(',', $keyword, 2));
        }

        return OBTime::query()
            ->with([
                'employee:id,dtrid,fname,mname,lname,branch,dept',
                'notedEmployee:id,fname,mname,lname',
            ])
            ->where('typerec', 3)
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
                            $inner->where('fname', 'like', '%' . $keyword . '%')
                                  ->orWhere('mname', 'like', '%' . $keyword . '%')
                                  ->orWhere('lname', 'like', '%' . $keyword . '%');
                        }
                    });
                }
            });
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