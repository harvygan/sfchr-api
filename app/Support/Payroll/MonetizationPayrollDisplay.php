<?php

declare(strict_types=1);

namespace App\Support\Payroll;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only source labels used by payroll reports and print views. */
final class MonetizationPayrollDisplay
{
    public static function bucketLabel(?string $bucket): string
    {
        return match (strtolower(trim((string) $bucket))) {
            'vl' => 'VL Monetization',
            'sl' => 'SL Monetization',
            'sil' => 'SIL Monetization',
            default => 'Leave Monetization',
        };
    }

    public static function allocationLabel(?string $component): ?string
    {
        return match ($component) {
            'de_minimis_exempt' => 'Tax-exempt',
            'other_benefits_exempt' => 'Other-benefits exempt',
            'taxable' => 'Taxable',
            default => null,
        };
    }

    /** @param array<int, int|string|null> $eventIds @return array<int, string> */
    public static function eventLabels(array $eventIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $eventIds), fn (int $id): bool => $id > 0)));
        if ($ids === [] || ! Schema::hasTable('leave_credit_monetizations')) {
            return [];
        }

        return DB::table('leave_credit_monetizations')
            ->whereIn('id', $ids)
            ->get(['id', 'bucket'])
            ->mapWithKeys(fn (object $row): array => [
                (int) $row->id => self::bucketLabel((string) $row->bucket),
            ])
            ->all();
    }

    /** @param array<int, array<string, mixed>|object> $rows @return array<int, array<string, mixed>> */
    public static function sourcesForRows(array $rows): array
    {
        if (! Schema::hasTable('leave_credit_monetizations')) {
            return [];
        }

        $eventIds = [];
        $allocationIds = [];
        foreach ($rows as $row) {
            $eventId = (int) self::value($row, 'leave_credit_monetization_id', 0);
            $allocationId = (int) self::value($row, 'monetization_allocation_id', 0);
            if ($eventId > 0) $eventIds[] = $eventId;
            if ($allocationId > 0) $allocationIds[] = $allocationId;
        }
        $eventIds = array_values(array_unique($eventIds));
        $allocationIds = array_values(array_unique($allocationIds));
        if ($eventIds === []) return [];

        $events = DB::table('leave_credit_monetizations')->whereIn('id', $eventIds)->get(['id', 'bucket'])->keyBy('id');
        $allocations = Schema::hasTable('leave_monetization_payroll_allocations') && $allocationIds !== []
            ? DB::table('leave_monetization_payroll_allocations')->whereIn('id', $allocationIds)
                ->get(['id', 'component', 'rule_version', 'rule_snapshot'])->keyBy('id')
            : collect();

        $sources = [];
        foreach ($rows as $row) {
            $eventId = (int) self::value($row, 'leave_credit_monetization_id', 0);
            if ($eventId < 1 || ! $events->has($eventId)) continue;
            $allocationId = (int) self::value($row, 'monetization_allocation_id', 0);
            $event = $events->get($eventId);
            $allocation = $allocationId > 0 ? $allocations->get($allocationId) : null;
            $sources[$allocationId > 0 ? $allocationId : $eventId] = [
                'event_id' => $eventId,
                'bucket' => (string) $event->bucket,
                'label' => self::bucketLabel((string) $event->bucket),
                'allocation_id' => $allocationId > 0 ? $allocationId : null,
                'component' => $allocation?->component,
                'component_label' => self::allocationLabel($allocation?->component),
                'rule_version' => $allocation?->rule_version,
                'rule_snapshot' => $allocation?->rule_snapshot,
            ];
        }

        return $sources;
    }

    public static function periodLabel(?int $year, ?int $month, ?int $cutoff): string
    {
        if (! $year || ! $month || $month < 1 || $month > 12 || ! $cutoff) return 'Not assigned';

        $monthName = date('F', mktime(0, 0, 0, $month, 1, $year));
        $cutoffName = match ($cutoff) {
            1 => '15th Cut-Off',
            2 => '30th Cut-Off',
            3 => 'Monthly Cut-Off',
            default => 'Cut-Off ' . $cutoff,
        };

        return $monthName . ' ' . $year . ' · ' . $cutoffName;
    }

    public static function statusLabel(?string $status): string
    {
        $status = trim((string) $status);
        if ($status === '') return 'Not recorded';
        return ucwords(str_replace(['_', '-'], ' ', $status));
    }

    private static function value(array|object $row, string $key, mixed $default = null): mixed
    {
        return is_array($row) ? ($row[$key] ?? $default) : ($row->{$key} ?? $default);
    }
}
