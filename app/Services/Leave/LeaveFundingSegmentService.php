<?php

declare(strict_types=1);

namespace App\Services\Leave;

/** Immutable chronological funding by scheduled date or half-day segment. */
final class LeaveFundingSegmentService
{
    public function allocate(array $workdays, array $fundingUnits, array $sourceOrder): array
    {
        $order = array_values(array_unique([...$sourceOrder, 'vl', 'sl', 'sil', 'birthday', 'benefit', 'unpaid']));
        $remaining = $fundingUnits;
        $segments = [];
        foreach ($workdays as $day) {
            $capacity = (int)round((float)($day['eligible_days'] ?? 0) * 1000);
            if ($capacity <= 0) continue;
            $line = ['date' => $day['date'], 'duration_type' => $day['duration_type'] ?? 'whole_day',
                'selected_segment' => $day['selected_segment'] ?? null];
            foreach ($order as $bucket) {
                $units = min($capacity, max(0, (int)($remaining[$bucket] ?? 0)));
                $line[$bucket] = number_format($units / 1000, 3, '.', '');
                $capacity -= $units;
                $remaining[$bucket] = (int)($remaining[$bucket] ?? 0) - $units;
            }
            if ($capacity !== 0) throw new \DomainException('The funding plan does not cover each scheduled leave segment.');
            $segments[] = $line;
        }
        foreach ($remaining as $units) if ((int)$units !== 0) throw new \DomainException('The funding plan exceeds the scheduled working duration.');
        return $segments;
    }
}
