<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\Ovtimereq;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OvertimeClaimController extends Controller
{
    public function __construct()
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

    public function index()
    {
        return view('pages.transaction.dtr_filling.overtime_claim');
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $list = Ovtimereq::query()
        ->with(['employee', 'employeeByDtr'])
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
        ->with(['employee', 'employeeByDtr'])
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
}