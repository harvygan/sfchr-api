<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\EmployeeModel;
use App\Models\EvalTime;
use App\Services\Memo\MemoRestrictionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class EmployeeDashboardController extends Controller
{
    public function __construct(
        private readonly MemoRestrictionService $memoRestrictionService
    )
    {
        $this->middleware(['auth', 'role:employee']);
    }

    public function index(Request $request): View
    {
        $employee = $this->resolveEmployee();

        abort_if(! $employee, 404, 'Employee record not found for the logged-in user.');

        $validated = $request->validate([
            'weekly_period' => ['nullable', 'date_format:Y-m-d'],
            'monthly_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'yearly_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);

        $now = now();
        $evalDates = $employee->evalTimes()
            ->orderByDesc('ddate')
            ->get(['ddate'])
            ->map(fn (EvalTime $row) => Carbon::parse($row->ddate)->startOfDay())
            ->values();

        $availableWeeks = $evalDates
            ->map(fn (Carbon $date) => $date->copy()->startOfWeek()->toDateString())
            ->unique()
            ->values()
            ->map(function (string $weekStart) {
                $start = Carbon::parse($weekStart)->startOfDay();
                $end = $start->copy()->endOfWeek();

                return [
                    'value' => $start->toDateString(),
                    'label' => $start->format('M d') . ' - ' . $end->format('M d, Y'),
                ];
            });

        if ($availableWeeks->isEmpty()) {
            $currentWeekStart = $now->copy()->startOfWeek()->toDateString();
            $availableWeeks = collect([[
                'value' => $currentWeekStart,
                'label' => Carbon::parse($currentWeekStart)->format('M d') . ' - ' . Carbon::parse($currentWeekStart)->endOfWeek()->format('M d, Y'),
            ]]);
        }

        $selectedWeeklyPeriod = (string) ($validated['weekly_period'] ?? '');
        $availableWeekValues = $availableWeeks->pluck('value');

        if (! $availableWeekValues->contains($selectedWeeklyPeriod)) {
            $selectedWeeklyPeriod = $availableWeekValues->contains($now->copy()->startOfWeek()->toDateString())
                ? $now->copy()->startOfWeek()->toDateString()
                : (string) $availableWeekValues->first();
        }

        $selectedWeekStart = Carbon::parse($selectedWeeklyPeriod)->startOfDay();
        $selectedWeekEnd = $selectedWeekStart->copy()->endOfWeek();

        $availableMonths = collect(range(1, 12))->map(function (int $monthNumber) use ($now) {
            return [
                'value' => $monthNumber,
                'label' => Carbon::create($now->year, $monthNumber, 1)->format('F'),
            ];
        });

        $selectedMonthlyMonth = (int) ($validated['monthly_month'] ?? $now->month);

        if ($selectedMonthlyMonth < 1 || $selectedMonthlyMonth > 12) {
            $selectedMonthlyMonth = $now->month;
        }

        $selectedMonthDate = Carbon::create($now->year, $selectedMonthlyMonth, 1)->startOfMonth();

        $availableYears = $evalDates
            ->map(fn (Carbon $date) => $date->year)
            ->unique()
            ->values();

        if ($availableYears->isEmpty()) {
            $availableYears = collect([$now->year]);
        }

        $selectedYear = (int) ($validated['yearly_year'] ?? $availableYears->first());

        if (! $availableYears->contains($selectedYear)) {
            $selectedYear = (int) $availableYears->first();
        }

        $weeklyLateRows = $this->lateEvaluations($employee)
            ->whereBetween('ddate', [$selectedWeekStart->toDateString(), $selectedWeekEnd->toDateString()])
            ->orderBy('ddate')
            ->get();

        $weeklyLateCount = $weeklyLateRows->count();
        $weeklyLateMinutes = $weeklyLateRows->sum(fn (EvalTime $row) => $this->lateMinutes($row));

        $monthlyLateRows = $this->lateEvaluations($employee)
            ->whereMonth('ddate', $selectedMonthDate->month)
            ->whereYear('ddate', $selectedMonthDate->year)
            ->orderBy('ddate')
            ->get();

        $monthlyLateCount = $monthlyLateRows->count();
        $monthlyLateMinutes = $monthlyLateRows->sum(fn (EvalTime $row) => $this->lateMinutes($row));

        $yearlyLateRows = $this->lateEvaluations($employee)
            ->whereYear('ddate', $selectedYear)
            ->orderBy('ddate')
            ->get();

        $totalLateCount = $yearlyLateRows->count();
        $totalLateMinutes = $yearlyLateRows->sum(fn (EvalTime $row) => $this->lateMinutes($row));

        $trendStart = $selectedWeekStart->copy()->startOfDay();
        $trendEnd = $selectedWeekEnd->copy()->endOfDay();
        $trendRows = $this->lateEvaluations($employee)
            ->whereBetween('ddate', [$trendStart->toDateString(), $trendEnd->toDateString()])
            ->orderBy('ddate')
            ->get();

        $trendAttendanceRows = $employee->evalTimes()
            ->whereBetween('ddate', [$trendStart->toDateString(), $trendEnd->toDateString()])
            ->orderBy('ddate')
            ->get();

        $trendMap = $trendRows
            ->groupBy(fn ($row) => Carbon::parse($row->ddate)->toDateString())
            ->map(function ($rows) {
                return [
                    'count' => $rows->count(),
                    'minutes' => $rows->sum(fn (EvalTime $row) => $this->lateMinutes($row)),
                ];
            });

        $attendanceDateMap = $trendAttendanceRows
            ->groupBy(fn ($row) => Carbon::parse($row->ddate)->toDateString());

        $lateTrend = collect(range(0, 6))->map(function (int $offset) use ($trendStart, $trendMap, $attendanceDateMap) {
            $date = $trendStart->copy()->addDays($offset);
            $dateKey = $date->toDateString();
            $summary = $trendMap[$date->toDateString()] ?? ['count' => 0, 'minutes' => 0];
            $minutes = (int) ($summary['minutes'] ?? 0);
            $hasAttendanceRecord = $attendanceDateMap->has($dateKey);

            return [
                'label' => $date->format('D'),
                'full_label' => $date->format('M d'),
                'count' => (int) ($summary['count'] ?? 0),
                'minutes' => $minutes,
                'minutes_label' => $this->formatLateLabel($minutes),
                'minutes_compact' => $this->formatTrendMinutesCompact($minutes, $hasAttendanceRecord),
                'status_label' => $this->formatTrendStatus($minutes, $hasAttendanceRecord),
            ];
        });

        $maxTrendMinutes = max(1, (int) $lateTrend->max('minutes'));
        $salary = $employee->salary;
        $salaryGrade = $salary?->salaryGrade;
        $salaryAmount = (float) ($salaryGrade?->sgamount ?? 0);

        $latestAnnouncement = Announcement::query()
            ->with('postedBy')
            ->where('is_active', true)
            ->visibleToEmployee($employee->id)
            ->latest('posted_at')
            ->latest('id')
            ->first();
        $latestAnnouncementAttachments = $latestAnnouncement
            ? $this->employeeAnnouncementAttachmentItems($latestAnnouncement)
            : [];

        $popupMemo = $this->memoRestrictionService->latestUnacknowledgedMemo($employee->id);

        return view('pages.employee_page.employee_dashboard.index', [
            'employee' => $employee,
            'salaryAmount' => $salaryAmount,
            'salaryGradeCode' => $salaryGrade?->code,
            'weeklyLateCount' => $weeklyLateCount,
            'weeklyLateMinutes' => $weeklyLateMinutes,
            'weeklyLateMinutesLabel' => $this->formatLateLabel($weeklyLateMinutes),
            'monthlyLateCount' => $monthlyLateCount,
            'monthlyLateMinutes' => $monthlyLateMinutes,
            'monthlyLateMinutesLabel' => $this->formatLateLabel($monthlyLateMinutes),
            'totalLateCount' => $totalLateCount,
            'totalLateMinutes' => $totalLateMinutes,
            'totalLateMinutesLabel' => $this->formatLateLabel($totalLateMinutes),
            'lateTrend' => $lateTrend,
            'maxTrendMinutes' => $maxTrendMinutes,
            'weekRangeLabel' => $selectedWeekStart->format('M d') . ' - ' . $selectedWeekEnd->format('M d, Y'),
            'monthLabel' => $selectedMonthDate->format('F Y'),
            'availableWeeks' => $availableWeeks,
            'selectedWeeklyPeriod' => $selectedWeeklyPeriod,
            'availableMonths' => $availableMonths,
            'selectedMonthlyMonth' => $selectedMonthlyMonth,
            'availableYears' => $availableYears,
            'selectedYear' => $selectedYear,
            'popupMemo' => $popupMemo,
            'latestAnnouncement' => $latestAnnouncement,
            'latestAnnouncementAttachments' => $latestAnnouncementAttachments,
        ]);
    }

    private function employeeAnnouncementAttachmentItems(Announcement $announcement): array
    {
        return collect($announcement->attachment_items)
            ->values()
            ->map(function (array $item, int $index) use ($announcement) {
                if (! empty($item['path'])
                    && ! str_starts_with($item['path'], 'http://')
                    && ! str_starts_with($item['path'], 'https://')
                    && ! str_starts_with($this->normalizePublicStoragePath($item['path']), '/')) {
                    $item['url'] = route('employee_page.announcements.attachment', [
                        'announcement' => $announcement->id,
                        'attachment' => $index,
                    ]);
                }

                return $item;
            })
            ->filter(function (array $item) {
                if (! empty($item['url'])) {
                    return true;
                }

                $path = $this->normalizePublicStoragePath((string) ($item['path'] ?? ''));

                return $path !== '' && Storage::disk('public')->exists($path);
            })
            ->all();
    }

    private function normalizePublicStoragePath(string $path): string
    {
        $path = trim($path);

        if (str_starts_with($path, '/storage/')) {
            return substr($path, strlen('/storage/'));
        }

        if (str_starts_with($path, 'storage/')) {
            return substr($path, strlen('storage/'));
        }

        return ltrim($path, '/');
    }

    private function resolveEmployee(): ?EmployeeModel
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        if (isset($user->employee) && $user->employee instanceof EmployeeModel) {
            return $user->employee->loadMissing([
                'department',
                'branchDetail',
                'position',
                'salary.salaryGrade',
            ]);
        }

        return EmployeeModel::query()
            ->with(['department', 'branchDetail', 'position', 'salary.salaryGrade'])
            ->where('id', $user->employee_id ?? 0)
            ->orWhere('accname', $user->username ?? '')
            ->first();
    }

    private function lateEvaluations(EmployeeModel $employee)
    {
        return $employee->evalTimes()
            ->where(function ($query) {
                $query->where('nlateam', '>', 0)
                    ->orWhere('nlateoutam', '>', 0)
                    ->orWhere('nlatepm', '>', 0)
                    ->orWhere('nlateoutpm', '>', 0);
            });
    }

    private function lateMinutes(EvalTime $row): int
    {
        return (int) ($row->nlateam ?? 0)
            + (int) ($row->nlateoutam ?? 0)
            + (int) ($row->nlatepm ?? 0)
            + (int) ($row->nlateoutpm ?? 0);
    }

    private function formatMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0 mins';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;
        $hourLabel = $hours === 1 ? 'hr' : 'hrs';
        $minuteLabel = $remainingMinutes === 1 ? 'min' : 'mins';

        if ($hours > 0 && $remainingMinutes > 0) {
            return "{$hours} {$hourLabel} {$remainingMinutes} {$minuteLabel}";
        }

        if ($hours > 0) {
            return "{$hours} {$hourLabel}";
        }

        return "{$remainingMinutes} {$minuteLabel}";
    }

    private function formatLateLabel(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0minutes late';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($hours > 0 && $remainingMinutes > 0) {
            return "{$hours}hrs and {$remainingMinutes}minutes late";
        }

        if ($hours > 0) {
            return "{$hours}hrs late";
        }

        return "{$remainingMinutes}minutes late";
    }

    private function formatTrendStatus(int $minutes, bool $hasAttendanceRecord): string
    {
        if ($minutes > 0) {
            return $this->formatLateLabel($minutes);
        }

        if ($hasAttendanceRecord) {
            return 'On time';
        }

        return 'No record';
    }

    private function formatTrendMinutesCompact(int $minutes, bool $hasAttendanceRecord): string
    {
        if ($minutes > 0) {
            $hours = intdiv($minutes, 60);
            $remainingMinutes = $minutes % 60;

            if ($hours > 0 && $remainingMinutes > 0) {
                return "{$hours}h {$remainingMinutes}m";
            }

            if ($hours > 0) {
                return "{$hours}h";
            }

            return "{$remainingMinutes}m";
        }

        if ($hasAttendanceRecord) {
            return 'On time';
        }

        return 'No record';
    }
}
