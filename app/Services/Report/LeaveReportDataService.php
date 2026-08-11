<?php

declare(strict_types=1);

namespace App\Services\Report;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LeaveReportDataService
{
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
        if (!is_array($value)) return [];
        return collect($value)->map(static function ($item): ?string {
            if (is_string($item)) return $item;
            if (is_array($item) && isset($item['date'])) return (string) $item['date'];
            return null;
        })->filter()->unique()->sort()->values()->all();
    }

    public function rows(array $filters): array
    {
        $from = Carbon::parse($filters['date_from'])->startOfDay();
        $to = Carbon::parse($filters['date_to'])->endOfDay();

        $employees = DB::table('employee as e')
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('e.branch', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('e.dept', $v))
            ->when(trim((string) ($filters['employee'] ?? '')) !== '', function ($q) use ($filters) {
                $term = '%' . trim((string) $filters['employee']) . '%';
                $q->where(fn ($x) => $x->where('e.ecode', 'like', $term)->orWhere('e.fname', 'like', $term)->orWhere('e.mname', 'like', $term)->orWhere('e.lname', 'like', $term));
            })
            ->orderBy('e.lname')->orderBy('e.fname')
            ->get(['e.id', 'e.ecode', 'e.dtrid', 'e.fname', 'e.mname', 'e.lname', 'e.entrydate', 'e.branch', 'e.dept']);

        if ($employees->isEmpty()) return [];
        $ids = $employees->pluck('id');
        $leave = DB::table('leaveconsume')->whereIn('emid', $ids)->whereBetween('dateeffect', [$from->toDateString(), $to->toDateString()])->get(['emid', 'dateeffect', 'sl', 'vl'])->groupBy('emid');
        $allUsed = DB::table('leaveconsume')->whereIn('emid', $ids)->whereBetween('dateeffect', [$to->copy()->startOfYear()->toDateString(), $to->toDateString()])->selectRaw('emid, COALESCE(SUM(sl),0) as sl, COALESCE(SUM(vl),0) as vl')->groupBy('emid')->get()->keyBy('emid');
        $dtrids = $employees->pluck('dtrid')->filter();
        $setup = DB::table('emleaverec')->whereIn('emid', $dtrids)->where('yrleave', (int) $to->year)->get()->keyBy('emid');
        $branches = DB::table('combranch')->pluck('name', 'id');
        $departments = DB::table('departments')->pluck('department', 'id');

        return $employees->map(function ($employee) use ($leave, $allUsed, $setup, $branches, $departments, $from, $to): array {
            $paidLeave = collect($leave->get($employee->id, []))
                ->filter(fn ($row) => (float) ($row->sl ?? 0) > 0 || (float) ($row->vl ?? 0) > 0)
                ->map(fn ($row) => Carbon::parse($row->dateeffect)->format('Y-m-d'))
                ->unique()->sort()->values()->all();
            $record = $setup->get($employee->dtrid);
            $effect = max(1, (int) ($record?->montheffect ?? 1));
            $earnedMonths = max($to->month - $effect, 0);
            $earned = (float) ($record?->remsleave ?? 0) + (float) ($record?->remvleave ?? 0) + ((float) ($record?->sickleave ?? 0) + (float) ($record?->vacleave ?? 0)) * $earnedMonths;
            $usedTotals = $allUsed->get($employee->id);
            $remaining = max($earned - (float) ($usedTotals?->sl ?? 0) - (float) ($usedTotals?->vl ?? 0), 0);
            return [
                'employee_no' => (string) ($employee->ecode ?? $employee->dtrid ?? $employee->id),
                'employee_name' => trim(($employee->lname ?? '') . ', ' . ($employee->fname ?? '') . ' ' . ($employee->mname ?? '')),
                'branch' => $branches[$employee->branch] ?? 'Unassigned',
                'department' => $departments[$employee->dept] ?? 'Unassigned',
                'years_of_service' => $this->completedYears($employee->entrydate, $to),
                'paid_leave' => $this->normalizePaidLeave($paidLeave),
                'leave_entitlement' => round($earned, 3),
                'leave_with_pay_left' => round($remaining, 3),
                'date_from' => $from->toDateString(), 'date_to' => $to->toDateString(),
            ];
        })->values()->all();
    }
}
