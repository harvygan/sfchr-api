<?php

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Models\System\LogHistory;
use App\Services\Report\ActivityLogReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReportActivityLogsController extends Controller
{
    public function __construct(private ActivityLogReportService $activityLogReportService)
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        $defaultDateTo = now()->toDateString();
        $defaultDateFrom = now()->subDays(30)->toDateString();

        $this->writeLog('Viewed activity logs page.', 'view');

        return view('pages.report.activitylogs', [
            'defaultDateFrom' => $defaultDateFrom,
            'defaultDateTo' => $defaultDateTo,
            'modules' => $this->activityLogReportService->moduleOptions(),
            'actions' => $this->activityLogReportService->actionOptions(),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $request->validate([
            'draw' => ['nullable', 'integer', 'min:0'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'module' => ['nullable', 'string', Rule::in(array_keys($this->activityLogReportService->moduleOptions()))],
            'action' => ['nullable', 'string', Rule::in(array_keys($this->activityLogReportService->actionOptions()))],
            'search.value' => ['nullable', 'string', 'max:200'],
        ]);

        return response()->json($this->activityLogReportService->datatable($request));
    }

    private function writeLog(string $activity, string $actionKey = 'view'): void
    {
        try {
            $loggedAt = now();
            $userId = auth()->id();

            LogHistory::create([
                'uid' => $userId,
                'activity' => $activity,
                'logdate' => $loggedAt,
                'actionType' => ucfirst($actionKey),
                'logged_at' => $loggedAt,
                'module_key' => 'system',
                'action_key' => $actionKey,
                'actor_user_id' => $userId,
                'employee_id' => null,
                'log_version' => 2,
            ]);
        } catch (\Throwable) {
            // Keep silent so the audit page never blocks the main request.
        }
    }
}
