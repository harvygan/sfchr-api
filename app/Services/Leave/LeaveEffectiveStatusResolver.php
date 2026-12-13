<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveAttendanceReconciliation;
use App\Models\LeaveFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

final class LeaveEffectiveStatusResolver
{
    public const PENDING = 'pending';
    public const CHECKED = 'checked';
    public const APPROVED = 'approved';
    public const DISAPPROVED = 'disapproved';
    public const REFUNDED = 'refunded';
    public const PARTIALLY_REFUNDED = 'partially_refunded';
    public const ATTENDANCE_SUPERSEDED = 'attendance_superseded';
    public const PARTIALLY_SUPERSEDED = 'partially_superseded';

    /**
     * Resolve display state without changing the stored approval outcome or
     * any Leave Credit ledger rows.
     *
     * @return array<string, mixed>
     */
    public function resolve(LeaveFile $leave): array
    {
        $rows = collect();
        if (Schema::hasTable('leave_attendance_reconciliations') && $leave->getKey()) {
            $rows = LeaveAttendanceReconciliation::query()
                ->where('leavefile_id', (int) $leave->getKey())
                ->where('status', 'applied')
                ->orderBy('attendance_date')
                ->orderBy('id')
                ->get();
        }

        return $this->resolveFromRows($leave, $rows);
    }

    /**
     * Resolve a collection with one reconciliation query instead of one query
     * per Leave row.
     *
     * @param iterable<int, LeaveFile> $leaves
     * @return array<int, array<string, mixed>> keyed by Leave id
     */
    public function resolveMany(iterable $leaves): array
    {
        $leaves = collect($leaves)->values();
        $ids = $leaves->map(fn (LeaveFile $leave): int => (int) $leave->getKey())
            ->filter(fn (int $id): bool => $id > 0)
            ->values();
        $grouped = collect();

        if (Schema::hasTable('leave_attendance_reconciliations') && $ids->isNotEmpty()) {
            $grouped = LeaveAttendanceReconciliation::query()
                ->whereIn('leavefile_id', $ids->all())
                ->where('status', 'applied')
                ->orderBy('attendance_date')
                ->orderBy('id')
                ->get()
                ->groupBy('leavefile_id');
        }

        $resolved = [];
        foreach ($leaves as $leave) {
            $resolved[(int) $leave->getKey()] = $this->resolveFromRows(
                $leave,
                $grouped->get((int) $leave->getKey(), collect()),
            );
        }

        return $resolved;
    }

    /**
     * @param Collection<int, LeaveAttendanceReconciliation> $rows
     * @return array<string, mixed>
     */
    private function resolveFromRows(LeaveFile $leave, Collection $rows): array
    {
        $approval = $this->approvalState($leave);
        $base = [
            'code' => $approval['code'],
            'label' => $approval['label'],
            'status_code' => $approval['code'],
            'status_label' => $approval['label'],
            'approval_code' => $approval['code'],
            'approval_label' => $approval['label'],
            'voided_units' => 0.0,
            'refunded_units' => 0.0,
            'remaining_effective_units' => $this->approvedCoverageUnits($leave),
            'affected_dates' => [],
            'reconciliation_date' => null,
            'reason' => null,
        ];

        // Only final approval can produce an effective refunded/superseded
        // projection. Pending and disapproved records retain their workflow
        // status even if stale reconciliation data exists.
        if ($approval['code'] !== self::APPROVED || $rows->isEmpty()) {
            return $base;
        }

        $voidedUnits = round((float) $rows->sum(fn (LeaveAttendanceReconciliation $row): float => (float) $row->voided_units), 3);
        $refundedUnits = round((float) $rows->sum(function (LeaveAttendanceReconciliation $row): float {
            return (float) $row->refunded_vl + (float) $row->refunded_sl + (float) $row->refunded_sil;
        }), 3);
        $coverageUnits = $this->approvedCoverageUnits($leave);
        $remainingUnits = round(max(0.0, $coverageUnits - $voidedUnits), 3);
        $allCoverageSuperseded = $coverageUnits <= 0.0
            ? $voidedUnits > 0.0
            : $remainingUnits <= 0.0005;
        $hasRefund = $refundedUnits > 0.0005;

        if ($allCoverageSuperseded) {
            $code = $hasRefund ? self::REFUNDED : self::ATTENDANCE_SUPERSEDED;
        } elseif ($voidedUnits > 0.0005) {
            $code = $hasRefund ? self::PARTIALLY_REFUNDED : self::PARTIALLY_SUPERSEDED;
        } else {
            $code = self::APPROVED;
        }

        $latest = $rows->sortByDesc('updated_at')->first();

        return array_merge($base, [
            'code' => $code,
            'label' => $this->label($code),
            'status_code' => $code,
            'status_label' => $this->label($code),
            'voided_units' => $voidedUnits,
            'refunded_units' => $refundedUnits,
            'remaining_effective_units' => $remainingUnits,
            'affected_dates' => $rows->pluck('attendance_date')
                ->map(function ($date): string {
                    return $date instanceof \DateTimeInterface
                        ? $date->format('Y-m-d')
                        : (string) $date;
                })
                ->unique()
                ->values()
                ->all(),
            'reconciliation_date' => $latest?->updated_at?->toIso8601String(),
            'reason' => $latest?->reason,
        ]);
    }

    /** @return array{code:string,label:string} */
    private function approvalState(LeaveFile $leave): array
    {
        if ((int) ($leave->apprec ?? 0) === 2) {
            return ['code' => self::DISAPPROVED, 'label' => 'Disapproved by Department Approver'];
        }

        if ((int) ($leave->hrrev ?? 0) === 2) {
            return ['code' => self::DISAPPROVED, 'label' => 'Disapproved'];
        }

        if ((int) ($leave->hrrev ?? 0) === 1) {
            return ['code' => self::APPROVED, 'label' => 'Approved'];
        }

        if ((int) ($leave->apprec ?? 0) === 1) {
            return ['code' => self::CHECKED, 'label' => 'Checked by Department Approver'];
        }

        return ['code' => self::PENDING, 'label' => 'For checking of Department Approver'];
    }

    private function approvedCoverageUnits(LeaveFile $leave): float
    {
        $coverage = (float) ($leave->noworkday ?? 0);
        if ($coverage <= 0.0) {
            $coverage = (float) ($leave->leavenoday ?? 0);
        }
        if ($coverage <= 0.0) {
            $coverage = app(LeaveDurationService::class)->units($leave->duration_type ?? LeaveDurationService::WHOLE_DAY);
        }

        return round(max(0.0, $coverage), 3);
    }

    private function label(string $code): string
    {
        return match ($code) {
            self::REFUNDED => 'Refunded',
            self::PARTIALLY_REFUNDED => 'Partially Refunded',
            self::ATTENDANCE_SUPERSEDED => 'Attendance Superseded',
            self::PARTIALLY_SUPERSEDED => 'Partially Superseded',
            self::DISAPPROVED => 'Disapproved',
            self::APPROVED => 'Approved',
            self::CHECKED => 'Checked by Department Approver',
            default => 'For checking of Department Approver',
        };
    }
}
