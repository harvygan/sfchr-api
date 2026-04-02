<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\DtrRecPrint;
use App\Models\EmployeeModel;
use App\Models\EvalTime;
use App\Models\Obtimerec;
use App\Services\System\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmployeeMyDTRController extends Controller
{
    private const MODULE_KEY = 'employee_my_dtr';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware(['role:employee', 'permission:employee_page.mydtr.view']);
    }

    public function index(): View
    {
        $employee = $this->resolveEmployee();

        $this->logActivity(
            'view',
            sprintf(
                'Viewed My Daily Time Record page: employee=%s.',
                $this->formatEmployeeReference($employee)
            ),
            $employee?->id
        );

        return view('pages.employee_page.employee_mydtr.index', [
            'pageTitle' => 'My Daily Time Record',
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'type' => ['nullable', 'integer', 'in:1,2,3'],
        ]);

        $employee = $this->resolveEmployee();

        if (! $employee) {
            return response()->json([
                'message' => 'Employee record not found for the logged-in user.',
            ], 404);
        }

        return response()->json(
            $this->buildPayload(
                $employee,
                (int) $validated['year'],
                (int) $validated['month'],
                (int) ($validated['type'] ?? 3)
            )
        );
    }

    public function download(Request $request)
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'type' => ['nullable', 'integer', 'in:1,2,3'],
        ]);

        $employee = $this->resolveEmployee();

        abort_if(! $employee, 404, 'Employee record not found for the logged-in user.');

        $payload = $this->buildPayload(
            $employee,
            (int) $validated['year'],
            (int) $validated['month'],
            (int) ($validated['type'] ?? 3)
        );

        $filename = 'dtr-' . $employee->dtrid . '-' . $payload['period']['date_from'] . '-' . $payload['period']['date_to'] . '.pdf';

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded My Daily Time Record PDF: employee=%s, period=%s, date_from=%s, date_to=%s, file=%s.',
                $this->formatEmployeeReference($employee),
                $this->formatAuditValue($payload['period']['label'] ?? null),
                $this->formatAuditValue($payload['period']['date_from'] ?? null),
                $this->formatAuditValue($payload['period']['date_to'] ?? null),
                $this->formatAuditValue($filename)
            ),
            $employee->id
        );

        return Pdf::loadView('pages.employee_page.employee_mydtr.pdf', [
            'payload' => $payload,
        ])->setPaper('a4', 'portrait')
            ->download($filename);
    }

    private function buildPayload(EmployeeModel $employee, int $year, int $month, int $type): array
    {
        [$dateFrom, $dateTo] = $this->resolveCutoffDates($year, $month, $type);

        $records = DtrRecPrint::query()
            ->where('emid', $employee->dtrid)
            ->whereBetween('dtrdate', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->get()
            ->keyBy(fn (DtrRecPrint $record) => Carbon::parse($record->dtrdate)->toDateString());

        $evaluations = EvalTime::query()
            ->where('emdtrid', $employee->dtrid)
            ->whereBetween('ddate', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->get()
            ->keyBy(fn (EvalTime $evaluation) => Carbon::parse($evaluation->ddate)->toDateString());

        $adjustments = Obtimerec::query()
            ->where('emdtrid', $employee->dtrid)
            ->whereBetween('ddate', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->get()
            ->groupBy(fn (Obtimerec $adjustment) => Carbon::parse($adjustment->ddate)->toDateString());

        $rows = [];
        $currentDate = $dateFrom->copy();

        while ($currentDate->lte($dateTo)) {
            $dateKey = $currentDate->toDateString();

            $record = $records->get($dateKey);
            $evaluation = $evaluations->get($dateKey);

            $lateAm = (int) (($evaluation?->nlateam ?? 0) + ($evaluation?->nlateoutam ?? 0));
            $latePm = (int) (($evaluation?->nlatepm ?? 0) + ($evaluation?->nlateoutpm ?? 0));
            $lateTotal = $lateAm + $latePm;
            $overtimeMinutes = (int) ($evaluation?->otime ?? 0);

            $rawRow = [
                'date' => $dateKey,
                'day_name' => $currentDate->format('D'),
                'amin' => $record?->amin,
                'amout' => $record?->amout,
                'pmin' => $record?->pmin,
                'pmout' => $record?->pmout,
                'late_am' => $lateAm,
                'late_pm' => $latePm,
                'late_total' => $lateTotal,
                'overtime_minutes' => $overtimeMinutes,
                'has_adjustment' => $adjustments->has($dateKey),
            ];

            $rows[] = array_merge($rawRow, [
                'day_number' => $currentDate->day,
                'amin_display' => $this->formatTimeCell($rawRow['amin'], $rawRow),
                'amout_display' => $this->formatTimeCell($rawRow['amout'], $rawRow),
                'pmin_display' => $this->formatTimeCell($rawRow['pmin'], $rawRow),
                'pmout_display' => $this->formatTimeCell($rawRow['pmout'], $rawRow),
                'late_am_display' => $lateAm > 0 ? $this->formatMinutesLabel($lateAm) : '',
                'late_pm_display' => $latePm > 0 ? $this->formatMinutesLabel($latePm) : '',
                'late_total_display' => $lateTotal > 0 ? $this->formatMinutesLabel($lateTotal) : '',
                'overtime_display' => $overtimeMinutes > 0 ? $this->formatMinutes($overtimeMinutes) : '0 min',
            ]);

            $currentDate->addDay();
        }

        return [
            'employee' => [
                'id' => $employee->id,
                'dtrid' => $employee->dtrid,
                'name' => $this->formatEmployeeName($employee),
                'branch' => $employee->branchDetail?->name,
                'department' => $employee->department?->name,
                'position' => $employee->position?->title,
            ],
            'period' => [
                'month' => $month,
                'year' => $year,
                'type' => $type,
                'label' => $this->periodLabel($dateFrom, $type),
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
            ],
            'summary' => [
                'total_late_minutes' => collect($rows)->sum('late_total'),
                'total_overtime_minutes' => collect($rows)->sum('overtime_minutes'),
                'total_late_display' => $this->formatMinutes((int) collect($rows)->sum('late_total')),
                'total_overtime_display' => $this->formatMinutes((int) collect($rows)->sum('overtime_minutes')),
            ],
            'rows' => $rows,
        ];
    }

    private function resolveEmployee(): ?EmployeeModel
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        if (isset($user->employee) && $user->employee instanceof EmployeeModel) {
            return $user->employee;
        }

        return EmployeeModel::query()
            ->where('id', $user->employee_id ?? 0)
            ->orWhere('accname', $user->username ?? $user->email ?? '')
            ->first();
    }

    private function resolveCutoffDates(int $year, int $month, int $type): array
    {
        $startOfMonth = Carbon::create($year, $month, 1)->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        if ($type === 1) {
            return [$startOfMonth, $startOfMonth->copy()->day(15)];
        }

        if ($type === 2) {
            return [$startOfMonth->copy()->day(16), $endOfMonth];
        }

        return [$startOfMonth, $endOfMonth];
    }

    private function periodLabel(Carbon $dateFrom, int $type): string
    {
        if ($type === 1) {
            return $dateFrom->format('F Y') . ' (1st Half)';
        }

        if ($type === 2) {
            return $dateFrom->format('F Y') . ' (2nd Half)';
        }

        return $dateFrom->format('F Y');
    }

    private function formatEmployeeName(EmployeeModel $employee): string
    {
        $last = strtoupper((string) $employee->lname);
        $first = strtoupper((string) $employee->fname);
        $middle = strtoupper((string) $employee->mname);

        $given = trim(implode(' ', array_filter([$first, $middle])));

        return trim(implode(', ', array_filter([$last, $given])));
    }

    private function formatTimeCell(?string $value, array $row): string
    {
        if ($value) {
            return $value;
        }

        if (
            empty($row['amin']) &&
            empty($row['amout']) &&
            empty($row['pmin']) &&
            empty($row['pmout']) &&
            (int) ($row['late_total'] ?? 0) > 0
        ) {
            return 'Holiday';
        }

        return '';
    }

    private function formatMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0 min';
        }

        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours} hr {$mins} min";
        }

        if ($hours > 0) {
            return "{$hours} hr";
        }

        return "{$mins} min";
    }

    private function formatMinutesLabel(int $minutes): string
    {
        if ($minutes <= 0) {
            return '';
        }

        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours} Hr {$mins} Min";
        }

        if ($hours > 0) {
            return "{$hours} Hr";
        }

        return "{$mins} Min";
    }

    private function formatEmployeeReference(?EmployeeModel $employee): string
    {
        if (! $employee) {
            return 'id=null, dtrid=null, name=Unknown';
        }

        return sprintf(
            'id=%d, dtrid=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->dtrid ?? null),
            $this->formatAuditValue($this->formatEmployeeName($employee))
        );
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
            // do not break employee page flow if logging fails
        }
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
