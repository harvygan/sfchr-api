<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\Ovtimereq;
use App\Models\ComBranch;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class DtrFillingOvertimeClaimController extends Controller
{
    private const MODULE_KEY = 'overtime_claim_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report overtime claim'), 403);

        $this->logActivity(
            'view',
            'Viewed DTR filling overtime claim report page for reviewing filed overtime claims by date range and employee filter.'
        );

        return view('pages.report.DTRFilling.OverTimeClaim', ['branches' => ComBranch::orderBy('name')->get()]);
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report overtime claim'), 403);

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

        $baseQuery = Ovtimereq::query()
            ->with(['employee', 'employeeByDtr', 'approvedBy'])
            ->where('reqclaim', '2')
            ->where('appreqclaim', '2')
            ->where('hrrecclaim', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            });

        $filteredQuery = $this->applyFilters(clone $baseQuery, $validated);

        $recordsTotal = Ovtimereq::query()
            ->where('reqclaim', '2')
            ->where('appreqclaim', '2')
            ->where('hrrecclaim', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->count();

        $recordsFiltered = (clone $filteredQuery)->count();

        $rows = $filteredQuery
            ->orderByDesc('datefiling')
            ->orderByDesc('id')
            ->skip($start)
            ->take($length)
            ->get();

        $data = $rows->map(function (Ovtimereq $row) {
            $employee = $row->employee ?: $row->employeeByDtr;

            return [
                'id'              => $row->id,
                'employee_name'   => $this->resolveEmployeeName($row),
                'filing_date'     => $this->formatDate($row->datefiling),
                'inclusive_date'  => $this->buildInclusiveDate($row->dincfdate, $row->dinctdate),
                'purpose'         => $this->nullText($row->purpose),
                'accomplishment'  => $this->nullText($row->accomplish),
                'approver'        => $row->approvedBy?->full_name ?? '',
                'claimed'         => $this->yesNo($row->reqclaim),
                'employee_id'     => $employee?->id ?? $row->emid,
                'employee_dtrid'  => $employee?->dtrid ?? $row->emdtrid,
            ];
        })->values();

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
            $query->whereDate('datefiling', '>=', $from);
        }

        if (!empty($to)) {
            $query->whereDate('datefiling', '<=', $to);
        }

        if ($employee !== '') {
            $lname = $employee;
            $fname = '';

            if (str_contains($employee, ',')) {
                [$lname, $fname] = array_map('trim', explode(',', $employee, 2));
            }

            $query->where(function (Builder $q) use ($employee, $lname, $fname) {
                $q->whereHas('employee', function (Builder $emp) use ($employee, $lname, $fname) {
                    $this->applyEmployeeNameFilter($emp, $employee, $lname, $fname);
                })->orWhereHas('employeeByDtr', function (Builder $emp) use ($employee, $lname, $fname) {
                    $this->applyEmployeeNameFilter($emp, $employee, $lname, $fname);
                });
            });
        }

        return $query;
    }

    private function applyEmployeeNameFilter(Builder $query, string $employee, string $lname, string $fname): void
    {
        if ($fname !== '') {
            $query->where('lname', 'like', $lname . '%')
                ->where('fname', 'like', $fname . '%');

            return;
        }

        $query->where(function (Builder $q) use ($employee) {
            $q->where('fname', 'like', '%' . $employee . '%')
                ->orWhere('lname', 'like', '%' . $employee . '%')
                ->orWhere('mname', 'like', '%' . $employee . '%');
        });
    }

    private function resolveEmployeeName(Ovtimereq $row): string
    {
        $employee = $row->employee ?: $row->employeeByDtr;

        if ($employee) {
            $fullName = trim(implode(' ', array_filter([
                $employee->fname ? trim($employee->fname) : null,
                $employee->mname ? trim($employee->mname) : null,
                $employee->lname ? trim($employee->lname) : null,
            ])));

            if ($fullName !== '') {
                return $fullName;
            }
        }

        if (!empty($row->emid)) {
            return 'EMID: ' . $row->emid;
        }

        if (!empty($row->emdtrid)) {
            return 'DTRID: ' . $row->emdtrid;
        }

        return '-';
    }

    private function nullText($value, string $fallback = '-'): string
    {
        $text = trim((string) ($value ?? ''));
        return $text !== '' ? $text : $fallback;
    }

    private function yesNo($value): string
    {
        return trim((string) $value) === '1' ? 'Yes' : 'No';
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

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // ignore logging failure
        }
    }
}
