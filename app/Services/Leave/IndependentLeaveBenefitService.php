<?php

declare(strict_types=1);

namespace App\Services\Leave;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Paid leave that does not debit VL, SL, SIL or Birthday credit. */
final class IndependentLeaveBenefitService
{
    public function periodKey(int $typeId, array $policy, string $from, ?string $eventDate, ?string $relationship, ?string $subject = null): string
    {
        return match ($policy['period']) {
            'calendar_year' => 'year:'.substr($from, 0, 4),
            'per_application' => 'application:'.$from,
            'qualifying_event' => $this->eventKey($typeId, $eventDate, $relationship, $subject),
        };
    }

    private function eventKey(int $typeId, ?string $date, ?string $relationship, ?string $subject): string
    {
        if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))
            || !$relationship || !$subject || mb_strlen(trim($subject)) < 3)
            throw ValidationException::withMessages(['benefit_event_person' => 'Enter the person named in the event evidence, relationship and event date for HR verification.']);
        $normalized = static fn(string $value): string => preg_replace('/\s+/u', ' ', mb_strtolower(trim($value)));
        return 'event:'.hash('sha256', $typeId.'|'.$date.'|'.$normalized($relationship).'|'.$normalized($subject));
    }

    public function availableUnits(int $employeeId, int $typeId, string $periodKey, int $limitUnits, ?int $ownLeaveId = null): int
    {
        if (str_starts_with($periodKey, 'application:')) return $limitUnits;
        $query = DB::table('leave_independent_benefit_reservations')
            ->where('employee_id', $employeeId)->where('leave_type_id', $typeId)
            ->where('period_key', $periodKey)->whereIn('state', ['pending', 'consumed']);
        if ($ownLeaveId) $query->where('leavefile_id', '<>', $ownLeaveId);
        $used = (int)round((float)$query->sum('days') * 1000);
        return max(0, $limitUnits - $used);
    }

    /** Usage for a benefit period, excluding released and reversed claims. */
    public function usageUnits(int $employeeId, int $typeId, string $periodKey): array
    {
        if (str_starts_with($periodKey, 'application:')) return ['consumed' => 0, 'pending' => 0];
        $rows = DB::table('leave_independent_benefit_reservations')
            ->where('employee_id', $employeeId)->where('leave_type_id', $typeId)
            ->where('period_key', $periodKey)->whereIn('state', ['pending', 'consumed'])
            ->selectRaw('state, SUM(days) AS total')->groupBy('state')->pluck('total', 'state');
        return ['consumed' => (int) round((float) ($rows['consumed'] ?? 0) * 1000),
            'pending' => (int) round((float) ($rows['pending'] ?? 0) * 1000)];
    }

    public function reserve(int $employeeId, int $typeId, int $leaveId, string $periodKey, int $units, int $limitUnits, string $rulesHash): void
    {
        if ($units <= 0 || $units > $this->availableUnits($employeeId, $typeId, $periodKey, $limitUnits))
            throw ValidationException::withMessages(['funding' => 'The independent paid benefit is no longer available. Refresh the funding preview.']);
        DB::table('leave_independent_benefit_reservations')->insert([
            'employee_id' => $employeeId, 'leave_type_id' => $typeId, 'leavefile_id' => $leaveId,
            'period_key' => $periodKey, 'days' => $units / 1000, 'limit_days' => $limitUnits / 1000,
            'rules_hash' => $rulesHash, 'state' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function consume(int $leaveId, int $units, ?int $verifierId = null): void
    {
        $row = DB::table('leave_independent_benefit_reservations')->where('leavefile_id', $leaveId)->lockForUpdate()->first();
        if (!$row || $row->state !== 'pending' || (int)round((float)$row->days * 1000) !== $units)
            throw ValidationException::withMessages(['funding' => 'The independent paid benefit reservation changed. Review before final approval.']);
        if ($units > $this->availableUnits((int)$row->employee_id, (int)$row->leave_type_id, $row->period_key, (int)round((float)$row->limit_days * 1000), $leaveId))
            throw ValidationException::withMessages(['funding' => 'The independent paid benefit limit has been reached.']);
        DB::table('leave_independent_benefit_reservations')->where('id', $row->id)->update([
            'state' => 'consumed', 'verified_by_user_id' => $verifierId, 'verified_at' => now(),
            'resolved_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function release(int $leaveId, string $state): void
    {
        DB::table('leave_independent_benefit_reservations')->where('leavefile_id', $leaveId)
            ->where('state', 'pending')->update(['state' => $state, 'resolved_at' => now(), 'updated_at' => now()]);
    }

    public function reverse(int $leaveId): void
    {
        $count = DB::table('leave_independent_benefit_reservations')->where('leavefile_id', $leaveId)
            ->where('state', 'consumed')->update(['state' => 'reversed', 'resolved_at' => now(), 'updated_at' => now()]);
        if ($count !== 1) throw ValidationException::withMessages(['reversal' => 'The finalized independent benefit usage could not be verified.']);
    }
}
