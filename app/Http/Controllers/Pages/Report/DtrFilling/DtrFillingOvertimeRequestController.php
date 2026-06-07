<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use App\Services\System\ActivityLogger;
use App\Models\ComBranch;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DtrFillingOvertimeRequestController extends Controller
{
    private const MODULE_KEY = 'overtime_request_report';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report overtime request'), 403);

        $this->writeActivityLog(
            activity: 'Viewed overtime request report page for filed overtime requests.'
        );

        return view('pages.report.DTRFilling.OverTimeRequest', ['branches' => ComBranch::orderBy('name')->get()]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report overtime request'), 403);

        $validated = $request->validate([
            'from'     => ['nullable', 'date'],
            'to'       => ['nullable', 'date'],
            'employee' => ['nullable', 'string'],
        ]);

        try {
            $fromDate = $validated['from'] ?? null;
            $toDate = $validated['to'] ?? null;
            $employeeKeyword = trim((string) ($validated['employee'] ?? ''));

            $query = DB::table('ovtimereq as ot')
                ->leftJoin('employee as e', 'e.id', '=', 'ot.emid')
                ->leftJoin('employee as approver', 'approver.id', '=', 'ot.appro');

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
                    'e.lname',
                    'approver.fname as approver_fname',
                    'approver.mname as approver_mname',
                    'approver.lname as approver_lname'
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
                    'approver'       => $this->formatOptionalEmployeeName(
                        $row->approver_fname ?? null,
                        $row->approver_mname ?? null,
                        $row->approver_lname ?? null
                    ),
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
            $lname = $employeeKeyword;
            $fname = '';

            if (str_contains($employeeKeyword, ',')) {
                [$lname, $fname] = array_map('trim', explode(',', $employeeKeyword, 2));
            }

            $query->where(function ($q) use ($employeeKeyword, $lname, $fname) {
                if ($fname !== '') {
                    $q->where('e.lname', 'like', $lname . '%')
                        ->where('e.fname', 'like', $fname . '%');
                } else {
                    $q->where('e.fname', 'like', '%' . $employeeKeyword . '%')
                        ->orWhere('e.mname', 'like', '%' . $employeeKeyword . '%')
                        ->orWhere('e.lname', 'like', '%' . $employeeKeyword . '%');
                }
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

    private function formatOptionalEmployeeName(?string $fname, ?string $mname, ?string $lname): string
    {
        return trim(implode(' ', array_filter([
            $fname ? trim($fname) : null,
            $mname ? trim($mname) : null,
            $lname ? trim($lname) : null,
        ])));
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

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // ignore logging failure
        }
    }
}
