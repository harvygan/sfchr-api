<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\Ovtimereq;
use App\Models\ComBranch;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OvertimeClaimController extends Controller
{
    private const MODULE_KEY = 'dtr_filling_overtime_claim';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('permission:transaction overtime claim')->only([
            'index',
            'load',
        ]);

        $this->middleware('permission:approve transaction overtime claim')->only([
            'approved',
        ]);

        $this->middleware('permission:disapprove transaction overtime claim')->only([
            'disapproved',
        ]);
    }

    public function index(): View
    {
        $this->writeActivityLog(
            activity: 'Viewed overtime claim transaction page for monitoring filed overtime claims.'
        );

        return view('pages.transaction.dtr_filling.overtime_claim', ['branches' => ComBranch::orderBy('name')->get()]);
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $list = Ovtimereq::query()
            ->with(['employee', 'employeeByDtr', 'approvedBy'])
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where('reqclaim', '2')
            ->where('appreqclaim', '2')
            ->where('delclaim', '0')
            ->where('hrrec', '1')
            ->where('hrrecclaim', '0')
            ->when(! empty($validated['from']), function ($query) use ($validated) {
                $query->where('reqfiling', '>=', $validated['from']);
            })
            ->when(! empty($validated['to']), function ($query) use ($validated) {
                $query->where('reqfiling', '<=', $validated['to']);
            })
            ->orderByDesc('reqfiling')
            ->orderByDesc('id')
            ->get()
            ->map(function (Ovtimereq $row) {
                return [
                    'id'             => (int) $row->id,
                    'name'           => $row->employeeByDtr?->full_name ?: $row->employee?->full_name,
                    'filing_date'    => $row->reqfiling ?: $row->datefiling,
                    'inclusive_date' => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                    'inclusive_hrs'  => $row->inchr ?? '0.000',
                    'accomplishment' => $row->accomplish ?? '',
                    'approver'       => $row->approvedBy?->full_name ?? '',
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => ['list' => $list],
        ]);
    }

    public function approved(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $list = Ovtimereq::query()
            ->with(['employee', 'employeeByDtr', 'approvedBy'])
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where('reqclaim', '2')
            ->where('appreqclaim', '2')
            ->where('delclaim', '0')
            ->where('hrrec', '1')
            ->where('hrrecclaim', '1')
            ->when(! empty($validated['from']), function ($query) use ($validated) {
                $query->where('reqfiling', '>=', $validated['from']);
            })
            ->when(! empty($validated['to']), function ($query) use ($validated) {
                $query->where('reqfiling', '<=', $validated['to']);
            })
            ->orderByDesc('reqfiling')
            ->orderByDesc('id')
            ->get()
            ->map(function (Ovtimereq $row) {
                return [
                    'id'             => (int) $row->id,
                    'name'           => $row->employeeByDtr?->full_name ?: $row->employee?->full_name,
                    'filing_date'    => $row->reqfiling ?: $row->datefiling,
                    'inclusive_date' => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                    'accomplishment' => $row->accomplish ?? '',
                    'approver'       => $row->approvedBy?->full_name ?? '',
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => ['list' => $list],
        ]);
    }

    public function disapproved(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return response()->json([
            'status' => true,
            'data'   => ['list' => []],
        ]);
    }

    protected function formatInclusiveDate(?string $from, ?string $to): string
    {
        if (blank($from) && blank($to)) {
            return '';
        }

        if ($from === $to || blank($to)) {
            return (string) $from;
        }

        return $from . ' - ' . $to;
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep audit logging non-blocking for existing page behavior.
        }
    }
}
