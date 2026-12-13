<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveType;

/** A filing-time snapshot of the Vacation form's configured checklist. */
final class LeavePrintOptionService
{
    private const PLACEMENT = [
        'vacation' => ['left', 10], 'emergency' => ['left', 20],
        'paternity' => ['left', 30], 'health_shield' => ['left', 40],
        'death_kin' => ['left', 50], 'maternity' => ['right', 10],
    ];

    public function vacation(): array
    {
        $options = [];
        foreach (LeaveType::query()->with('currentRules')->orderBy('id')->get() as $type) {
            $rules = $type->currentRules?->rules ?? [];
            if (($rules['print_template'] ?? null) !== 'vacation') continue;
            $key = (string)($rules['print_category'] ?? 'others');
            if ($key === 'others' || isset($options[$key])) continue;
            [$column, $order] = self::PLACEMENT[$key] ?? ['left', 90];
            $options[$key] = [
                'key' => $key, 'label' => (string)$type->name,
                'column' => $rules['print_column'] ?? $column,
                'order' => $rules['print_order'] ?? $order,
                'paid_limit' => ($rules['benefit_policy']['paid_days'] ?? null)
                    ?: ($rules['duration_policy']['max_paid_days'] ?? null),
                'children' => array_values(array_map(static fn($child) => [
                    'code' => $child['code'], 'name' => $child['name'],
                    'active' => $child['is_active'] ?? true,
                ], $rules['subtypes'] ?? [])),
            ];
        }
        $result = array_values($options);
        usort($result, static fn($a, $b) => [$a['column'], $a['order'], $a['label']] <=> [$b['column'], $b['order'], $b['label']]);
        return $result;
    }
}
