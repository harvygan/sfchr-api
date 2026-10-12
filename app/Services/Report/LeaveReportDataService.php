<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Models\EmployeeModel;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared data source for Leave Credit Monitoring browser and exports.
 *
 * Employee filtering, paid-date presentation, and years-of-service belong
 * here. Balance fields are supplied by LeaveCreditReportDataService so CSV,
 * XLSX, PDF, and browser consumers do not maintain a second balance engine.
 */
class LeaveReportDataService
{
    public function __construct(
        private readonly ?LeaveCreditReportDataService $creditReportData = null
    ) {
    }

    public function completedYears(?string $entryDate, Carbon|string $asOf): ?int
    {
        if ($entryDate === null || trim($entryDate) === '') {
            return null;
        }

        try {
            $start = Carbon::parse($entryDate)->startOfDay();
            $end = ($asOf instanceof Carbon ? $asOf->copy() : Carbon::parse($asOf))->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        if ($start->gt($end)) {
            return 0;
        }

        $years = $end->year - $start->year;

        return $start->copy()->addYears($years)->gt($end)
            ? max(0, $years - 1)
            : max(0, $years);
    }

    public function normalizePaidLeave(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return collect($value)->map(static function ($item): ?string {
            if (is_string($item)) {
                return $item;
            }

            if (is_array($item) && isset($item['date'])) {
                return (string) $item['date'];
            }

            return null;
        })->filter()->unique()->sort()->values()->all();
    }

    public function rows(array $filters): array
    {
        $from = Carbon::parse($filters['date_from'])->startOfDay();
        $to = Carbon::parse($filters['date_to'])->endOfDay();

        if ($from->year !== $to->year) {
            throw ValidationException::withMessages([
                'date_to' => 'Leave-credit balance reports must use one credit year at a time.',
            ]);
        }

        $employees = EmployeeModel::query()
            ->from('employee as e')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('e.branch', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('e.dept', $v))
            ->when(trim((string) ($filters['employee'] ?? '')) !== '', function ($q) use ($filters): void {
                $term = '%' . trim((string) $filters['employee']) . '%';
                $q->where(fn ($x) => $x
                    ->where('e.ecode', 'like', $term)
                    ->orWhere('e.fname', 'like', $term)
                    ->orWhere('e.mname', 'like', $term)
                    ->orWhere('e.lname', 'like', $term));
            })
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->get([
                'e.id', 'e.ecode', 'e.dtrid', 'e.fname', 'e.mname', 'e.lname',
                'e.entrydate', 'e.branch', 'e.dept', 'b.name as branch_name',
                'd.name as department_name',
            ]);

        if ($employees->isEmpty()) {
            return [];
        }

        $ids = $employees->pluck('id')->filter()->values();
        $hasBucket = Schema::hasColumn('leavefile', 'leave_credit_bucket');
        $hasSil = Schema::hasColumn('leaveconsume', 'sil');
        $leaveColumns = ['lc.emid', 'lc.dateeffect', 'lc.sl', 'lc.vl'];
        if ($hasSil) {
            $leaveColumns[] = 'lc.sil';
        }
        if ($hasBucket) {
            $leaveColumns[] = 'lf.leave_credit_bucket';
        }
        $leave = DB::table('leaveconsume as lc')
            ->leftJoin('leavefile as lf', 'lf.id', '=', 'lc.leavefile')
            ->whereIn('lc.emid', $ids)
            ->whereBetween('lc.dateeffect', [$from->toDateString(), $to->toDateString()])
            ->get($leaveColumns)
            ->groupBy('emid');

        $normalized = collect();
        if (Schema::hasTable('dtr_leave_credit_conversions')) {
            $hasPostingMode = Schema::hasColumn('dtr_leave_credit_conversions', 'posting_mode');
            $normalized = DB::table('dtr_leave_credit_conversions')
                ->whereIn('employee_id', $ids)
                ->whereBetween('source_date', [$from->toDateString(), $to->toDateString()])
                ->where('status', 'active')
                ->when($hasPostingMode, fn ($q) => $q->where('posting_mode', 'leave_credit'))
                ->get(['employee_id', 'source_date', 'bucket', 'leave_units'])
                ->groupBy('employee_id');
        }

        $creditRows = $this->creditReportData()->rows($employees, $to->year, $to);

        return $employees->map(function ($employee) use ($leave, $normalized, $creditRows, $from, $to, $hasBucket): array {
            $canonicalLeave = collect($leave->get($employee->id, []))->map(function ($row) use ($hasBucket): array {
                return [
                    'dateeffect' => $row->dateeffect,
                    'buckets' => $this->sourceUsageBuckets($row, $hasBucket),
                ];
            });
            $paidLeave = $canonicalLeave
                ->filter(fn (array $row): bool => $row['buckets']['sl'] > 0 || $row['buckets']['vl'] > 0 || $row['buckets']['sil'] > 0)
                ->map(fn (array $row): string => Carbon::parse($row['dateeffect'])->format('Y-m-d'))
                ->concat(collect($normalized->get($employee->id, []))
                    ->filter(fn ($row): bool => (float) ($row->leave_units ?? 0) > 0)
                    ->map(fn ($row): string => Carbon::parse($row->source_date)->format('Y-m-d')))
                ->unique()
                ->sort()
                ->values()
                ->all();
            $balance = $creditRows[(int) $employee->id] ?? [];
            $configured = (bool) ($balance['configured'] ?? false);
            $earned = $configured ? ($balance['entitlement'] ?? $balance['earned_total'] ?? null) : null;
            $remaining = $configured ? ($balance['remaining_total'] ?? null) : null;
            $available = $configured ? ($balance['available'] ?? $balance['available_to_file'] ?? $balance['available_total'] ?? null) : null;

            return [
                'employee_id' => (int) $employee->id,
                'employee_no' => (string) ($employee->ecode ?? $employee->dtrid ?? $employee->id),
                'employee_name' => trim(($employee->lname ?? '') . ', ' . ($employee->fname ?? '') . ' ' . ($employee->mname ?? '')),
                'branch' => $employee->branch_name ?: 'Unassigned',
                'department' => $employee->department_name ?: 'Unassigned',
                'years_of_service' => $this->completedYears($employee->entrydate, $to),
                'paid_leave' => $this->normalizePaidLeave($paidLeave),
                'paid_leave_sil' => collect($leave->get($employee->id, []))
                    ->filter(function ($row) use ($hasBucket): bool {
                        $buckets = $this->sourceUsageBuckets($row, $hasBucket);
                        return $buckets['sil'] > 0;
                    })
                    ->map(fn ($row): string => Carbon::parse($row->dateeffect)->format('Y-m-d'))
                    ->concat(collect($normalized->get($employee->id, []))
                        ->filter(fn ($row): bool => strtolower((string) ($row->bucket ?? '')) === 'sil'
                            && (float) ($row->leave_units ?? 0) > 0)
                        ->map(fn ($row): string => Carbon::parse($row->source_date)->format('Y-m-d')))
                    ->unique()->sort()->values()->all(),
                'status' => $balance['status'] ?? 'Not Initialized',
                'snapshot_source' => $balance['snapshot_source'] ?? null,
                'source_label' => $balance['source_label'] ?? null,
                'source_display' => $balance['source_display'] ?? $balance['source_label'] ?? null,
                'policy_name_snapshot' => $balance['policy_name_snapshot'] ?? null,
                'policy_id' => $balance['policy_id'] ?? null,
                'policy_revision_id' => $balance['policy_revision_id'] ?? null,
                'authority_state' => $balance['authority_state'] ?? null,
                'authority_revision' => $balance['authority_revision'] ?? null,
                'authority_revision_id' => $balance['authority_revision_id'] ?? null,
                'credit_year' => $to->year,
                'as_of_date' => $balance['as_of_date'] ?? $to->toDateString(),
                'opening_vl' => $balance['opening_vl'] ?? null,
                'opening_sl' => $balance['opening_sl'] ?? null,
                'opening_sil' => $balance['opening_sil'] ?? null,
                'accrued_vl' => $balance['accrued_vl'] ?? null,
                'accrued_sl' => $balance['accrued_sl'] ?? null,
                'accrued_sil' => $balance['accrued_sil'] ?? null,
                'adjustment_vl' => $balance['adjustment_vl'] ?? null,
                'adjustment_sl' => $balance['adjustment_sl'] ?? null,
                'adjustment_sil' => $balance['adjustment_sil'] ?? null,
                'earned_vl' => $balance['earned_vl'] ?? null,
                'earned_sl' => $balance['earned_sl'] ?? null,
                'earned_sil' => $balance['earned_sil'] ?? null,
                'consumed_vl' => $balance['consumed_vl'] ?? null,
                'consumed_sl' => $balance['consumed_sl'] ?? null,
                'consumed_sil' => $balance['consumed_sil'] ?? null,
                'entitlement' => $balance['entitlement'] ?? $balance['earned_total'] ?? null,
                'consumed' => $balance['consumed'] ?? $balance['consumed_total'] ?? null,
                'funded' => $balance['funded'] ?? $balance['funded_total'] ?? null,
                'unfunded' => $balance['unfunded'] ?? $balance['unfunded_total'] ?? null,
                'reserved' => $balance['reserved'] ?? $balance['reserved_total'] ?? null,
                'available' => $balance['available'] ?? $balance['available_to_file'] ?? $balance['available_total'] ?? null,
                'remaining_vl' => $balance['remaining_vl'] ?? null,
                'remaining_sl' => $balance['remaining_sl'] ?? null,
                'remaining_sil' => $balance['remaining_sil'] ?? null,
                'reserved_vl' => $balance['reserved_vl'] ?? null,
                'reserved_sl' => $balance['reserved_sl'] ?? null,
                'reserved_sil' => $balance['reserved_sil'] ?? null,
                'available_vl' => $balance['available_vl'] ?? null,
                'available_sl' => $balance['available_sl'] ?? null,
                'available_sil' => $balance['available_sil'] ?? null,
                'domain_version' => $balance['domain_version'] ?? null,
                'is_sil_aware' => (bool) ($balance['is_sil_aware'] ?? false),
                'remaining_leave_value' => $balance['remaining_leave_value'] ?? null,
                'leave_entitlement' => $earned,
                'leave_with_pay_left' => $remaining,
                'leave_available' => $available,
                'integrity_error' => (bool) ($balance['integrity_error'] ?? false),
                'integrity_warnings' => $balance['integrity_warnings'] ?? [],
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
            ];
        })->values()->all();
    }

    private function creditReportData(): LeaveCreditReportDataService
    {
        return $this->creditReportData ?? app(LeaveCreditReportDataService::class);
    }

    /**
     * Resolve a factual leave-consumption row into source buckets.
     *
     * A null leave_credit_bucket is the legacy/pooled source shape. It does
     * not mean SIL is absent, so all persisted source columns must be kept.
     * An explicit bucket remains authoritative for bucket-specific rows.
     *
     * @return array{sl: float, vl: float, sil: float}
     */
    public function sourceUsageBuckets(object $row, bool $hasBucket = true): array
    {
        $sl = (float) ($row->sl ?? 0);
        $vl = (float) ($row->vl ?? 0);
        $sil = (float) ($row->sil ?? 0);

        if (! $hasBucket || ! property_exists($row, 'leave_credit_bucket')) {
            return ['sl' => $sl, 'vl' => $vl, 'sil' => $sil];
        }

        $bucket = strtolower(trim((string) ($row->leave_credit_bucket ?? '')));
        if ($bucket === '') {
            return ['sl' => $sl, 'vl' => $vl, 'sil' => $sil];
        }

        return match ($bucket) {
            'vl' => ['sl' => 0.0, 'vl' => $vl, 'sil' => 0.0],
            'sl' => ['sl' => $sl, 'vl' => 0.0, 'sil' => 0.0],
            'sil' => ['sl' => 0.0, 'vl' => 0.0, 'sil' => $sil],
            default => ['sl' => $sl, 'vl' => $vl, 'sil' => $sil],
        };
    }
}
