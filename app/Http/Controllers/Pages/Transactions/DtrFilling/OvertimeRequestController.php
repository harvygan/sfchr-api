<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\Ovtime;
use App\Models\Ovtimerec;
use App\Models\Ovtimereq;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OvertimeRequestController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('view overtime request transaction'), 403);

        return view('pages.transaction.dtr_filling.overtime_request');
    }

    public function load(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view overtime request transaction'), 403);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $list = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid',
                'employeeByDtr:id,fname,mname,lname,dtrid',
            ])
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->where(function ($query) {
                $query->whereNull('hrrec')
                    ->orWhere('hrrec', '0');
            })
            ->when(! empty($validated['from']), function ($query) use ($validated) {
                $query->where('datefiling', '>=', $validated['from']);
            })
            ->when(! empty($validated['to']), function ($query) use ($validated) {
                $query->where('datefiling', '<=', $validated['to']);
            })
            ->orderByDesc('datefiling')
            ->orderByDesc('id')
            ->get()
            ->map(function (Ovtimereq $row) {
                return [
                    'id'             => (int) $row->id,
                    'name'           => $row->employeeByDtr?->full_name ?: $row->employee?->full_name ?: '',
                    'filing_date'    => $row->datefiling,
                    'inclusive_from' => $row->dincfdate,
                    'inclusive_to'   => $row->dinctdate,
                    'inclusive_date' => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                    'purpose'        => $row->purpose ?? '',
                    'target'         => $row->targetacc ?? '',
                    'am_in'          => $this->normalizeTime($row->amin),
                    'am_out'         => $this->normalizeTime($row->amout),
                    'pm_in'          => $this->normalizeTime($row->pmin),
                    'pm_out'         => $this->normalizeTime($row->pmout),
                    'inclusive_hrs'  => $this->resolveInclusiveHours($row),
                    'can_process'    => true,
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
        abort_unless(auth()->user()?->can('view overtime request transaction'), 403);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $list = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid',
                'employeeByDtr:id,fname,mname,lname,dtrid',
            ])
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->where('hrrec', '1')
            ->when(! empty($validated['from']), function ($query) use ($validated) {
                $query->where('datefiling', '>=', $validated['from']);
            })
            ->when(! empty($validated['to']), function ($query) use ($validated) {
                $query->where('datefiling', '<=', $validated['to']);
            })
            ->orderByDesc('datefiling')
            ->orderByDesc('id')
            ->get()
            ->map(function (Ovtimereq $row) {
                return [
                    'id'             => (int) $row->id,
                    'name'           => $row->employeeByDtr?->full_name ?: $row->employee?->full_name ?: '',
                    'filing_date'    => $row->datefiling,
                    'inclusive_from' => $row->dincfdate,
                    'inclusive_to'   => $row->dinctdate,
                    'inclusive_date' => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                    'purpose'        => $row->purpose ?? '',
                    'target'         => $row->targetacc ?? '',
                    'am_in'          => $this->normalizeTime($row->amin),
                    'am_out'         => $this->normalizeTime($row->amout),
                    'pm_in'          => $this->normalizeTime($row->pmin),
                    'pm_out'         => $this->normalizeTime($row->pmout),
                    'inclusive_hrs'  => $this->resolveInclusiveHours($row),
                    'can_process'    => false,
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => ['list' => $list],
        ]);
    }

    public function showProcessModal(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('view overtime request transaction'), 403);

        $row = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid',
                'employeeByDtr:id,fname,mname,lname,dtrid',
            ])
            ->where('id', $id)
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->where(function ($query) {
                $query->whereNull('hrrec')
                    ->orWhere('hrrec', '0');
            })
            ->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already processed.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'id'             => (int) $row->id,
                'employee_name'  => $row->employeeByDtr?->full_name ?: $row->employee?->full_name ?: '',
                'purpose'        => $row->purpose ?? '',
                'date_from'      => $row->dincfdate,
                'date_to'        => $row->dinctdate,
                'am_in'          => $this->normalizeTime($row->amin),
                'am_out'         => $this->normalizeTime($row->amout),
                'pm_in'          => $this->normalizeTime($row->pmin),
                'pm_out'         => $this->normalizeTime($row->pmout),
                'inclusive_hrs'  => $this->resolveInclusiveHours($row),
                'emdtrid'        => $row->emdtrid,
            ],
        ]);
    }

    public function benefitOptions(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view overtime request transaction'), 403);

        $rows = BenefitModel::query()
            ->where('typebeni', 2)
            ->orderBy('name')
            ->get()
            ->map(function (BenefitModel $benefit) {
                return [
                    'id'       => (int) $benefit->id,
                    'name'     => $benefit->name ?? '',
                    'ratebeni' => $benefit->ratebeni ?? '',
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function process(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('process overtime request transaction'), 403);

        $validated = $request->validate([
            'benefit_id' => ['required', 'integer', 'exists:benefit,id'],
            'rate_per_hour' => ['required', 'numeric', 'min:0'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'am_in' => ['nullable', 'date_format:H:i'],
            'am_out' => ['nullable', 'date_format:H:i'],
            'pm_in' => ['nullable', 'date_format:H:i'],
            'pm_out' => ['nullable', 'date_format:H:i'],
        ]);

        $row = Ovtimereq::query()
            ->where('id', $id)
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->where(function ($query) {
                $query->whereNull('hrrec')
                    ->orWhere('hrrec', '0');
            })
            ->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already processed.',
            ], 404);
        }

        $inclusiveHours = $this->calculateInclusiveHours(
            $validated['am_in'] ?? null,
            $validated['am_out'] ?? null,
            $validated['pm_in'] ?? null,
            $validated['pm_out'] ?? null
        );

        DB::transaction(function () use ($row, $validated, $inclusiveHours) {
            $ovtime = Ovtime::query()->create([
                'dtremid' => $row->emdtrid,
                'dfdate'  => $validated['date_from'],
                'dtdate'  => $validated['date_to'],
                'lpurpos' => $row->purpose,
                'inam'    => $validated['am_in'] ?? null,
                'outam'   => $validated['am_out'] ?? null,
                'inpm'    => $validated['pm_in'] ?? null,
                'outpm'   => $validated['pm_out'] ?? null,
                'ratehr'  => $validated['rate_per_hour'],
                'benifid' => $validated['benefit_id'],
                'otreq'   => $row->id,
            ]);

            Ovtimerec::query()->create([
                'dtremid'  => $row->emdtrid,
                'ovtimeid' => $ovtime->id,
                'ddate'    => $validated['date_from'],
                'ftime'    => $validated['am_in'] ?? $validated['pm_in'] ?? '00:00',
                'ratehr'   => $validated['rate_per_hour'],
                'benifid'  => $validated['benefit_id'],
                'nohrs'    => $inclusiveHours,
                'inam'     => $validated['am_in'] ?? null,
                'outam'    => $validated['am_out'] ?? null,
                'inpm'     => $validated['pm_in'] ?? null,
                'outpm'    => $validated['pm_out'] ?? null,
                'otreq'    => $row->id,
            ]);

            $row->inchr = number_format($inclusiveHours, 3, '.', '');
            $row->amin = $validated['am_in'] ?? null;
            $row->amout = $validated['am_out'] ?? null;
            $row->pmin = $validated['pm_in'] ?? null;
            $row->pmout = $validated['pm_out'] ?? null;
            $row->hrrec = '1';
            $row->save();
        });

        $this->writeLog('Processed overtime request ID ' . $row->id . '.');

        return response()->json([
            'status'  => true,
            'message' => 'Overtime request processed successfully.',
        ]);
    }

    private function formatInclusiveDate(?string $from, ?string $to): string
    {
        if (blank($from) && blank($to)) {
            return '';
        }

        if ($from === $to || blank($to)) {
            return (string) $from;
        }

        return $from . ' - ' . $to;
    }

    private function resolveInclusiveHours(Ovtimereq $row): string
    {
        if (! empty($row->inchr) && (float) $row->inchr > 0) {
            return number_format((float) $row->inchr, 3, '.', '');
        }

        $hours = $this->calculateInclusiveHours(
            $this->normalizeTime($row->amin),
            $this->normalizeTime($row->amout),
            $this->normalizeTime($row->pmin),
            $this->normalizeTime($row->pmout)
        );

        return number_format($hours, 3, '.', '');
    }

    private function calculateInclusiveHours(
        ?string $amIn,
        ?string $amOut,
        ?string $pmIn,
        ?string $pmOut
    ): float {
        $totalMinutes = 0;
        $totalMinutes += $this->timeDiffInMinutes($amIn, $amOut);
        $totalMinutes += $this->timeDiffInMinutes($pmIn, $pmOut);

        return $totalMinutes > 0 ? round($totalMinutes / 60, 3) : 0.000;
    }

    private function timeDiffInMinutes(?string $start, ?string $end): int
    {
        if (blank($start) || blank($end)) {
            return 0;
        }

        try {
            [$startHour, $startMinute] = array_map('intval', explode(':', substr($start, 0, 5)));
            [$endHour, $endMinute] = array_map('intval', explode(':', substr($end, 0, 5)));

            $startTotal = ($startHour * 60) + $startMinute;
            $endTotal = ($endHour * 60) + $endMinute;

            return max(0, $endTotal - $startTotal);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function normalizeTime(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return substr((string) $value, 0, 5);
    }

    private function writeLog(string $activity): void
    {
        try {
            LogHistory::query()->create([
                'uid'        => Auth::id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => 'Transaction Overtime Request',
            ]);
        } catch (\Throwable $e) {
        }
    }
}