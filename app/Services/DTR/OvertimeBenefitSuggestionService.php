<?php

declare(strict_types=1);

namespace App\Services\DTR;

use App\Models\BenefitModel;
use App\Models\EmployeeModel;
use App\Models\Holiday;
use Carbon\Carbon;

class OvertimeBenefitSuggestionService
{
    public const REGULAR = 'regular';

    public const REST_DAY = 'rest_day';

    public const MIXED = 'mixed';

    public function __construct(private readonly EmployeeScheduleResolver $scheduleResolver) {}

    public function suggest(
        EmployeeModel $employee,
        array $ranges,
        ?string $dateFrom = null,
        ?string $dateTo = null
    ): array {
        $dates = $this->coveredDates($ranges, $dateFrom, $dateTo);
        $classification = $this->classifyDates($employee, $dates);

        if ($classification === null) {
            return [
                'schedule_type' => null,
                'benefit_id' => null,
                'benefit_name' => null,
                'message' => 'The benefit could not be preselected because the filed OT date is unavailable.',
            ];
        }

        if ($classification === self::MIXED) {
            return [
                'schedule_type' => self::MIXED,
                'benefit_id' => null,
                'benefit_name' => null,
                'message' => 'This request includes both scheduled work days and rest days. Select the benefit manually or process the dates separately.',
            ];
        }

        $contexts = collect($dates)->map(fn (string $date): array => $this->dateContext($employee, $date));
        $benefitCodes = $contexts->pluck('benefit_code')->filter()->unique()->values();

        if ($benefitCodes->count() !== 1) {
            return [
                'schedule_type' => self::MIXED,
                'benefit_id' => null,
                'benefit_name' => null,
                'message' => 'This request includes different holiday or schedule types. Select the benefit manually or process the dates separately.',
            ];
        }

        $benefitCode = (string) $benefitCodes->first();
        $benefit = $this->findBenefit($benefitCode);
        $label = $benefitCode === 'RD-OT' ? 'Rest Day Overtime' : ($benefit?->name ?: $benefitCode);
        $dateText = count($dates) === 1 ? $dates[0] : implode(', ', $dates);

        if (! $benefit) {
            return [
                'schedule_type' => $classification,
                'benefit_id' => null,
                'benefit_name' => null,
                'message' => $label.' could not be preselected because that overtime benefit is not configured.',
            ];
        }

        $holidayNames = $contexts
            ->pluck('holiday_name')
            ->filter()
            ->unique()
            ->values();
        $reason = $holidayNames->isNotEmpty()
            ? sprintf(
                '%s is a %s and the employee %s',
                $holidayNames->implode(', '),
                $contexts->first()['holiday_label'],
                $classification === self::REST_DAY ? 'has no work schedule' : 'has a regular work schedule'
            )
            : ($classification === self::REST_DAY
                ? 'the employee has no work schedule'
                : 'the employee has a regular work schedule');

        return [
            'schedule_type' => $classification,
            'benefit_id' => (int) $benefit->id,
            'benefit_name' => $benefit->name ?: $benefit->code,
            'message' => sprintf('%s was preselected because %s on %s.', $label, $reason, $dateText),
        ];
    }

    public function classifyDates(EmployeeModel $employee, array $dates): ?string
    {
        $types = collect($dates)
            ->filter()
            ->map(fn (string $date): string => $this->scheduleResolver->resolve($employee, $date)['is_rest_day']
                ? self::REST_DAY
                : self::REGULAR)
            ->unique()
            ->values();

        if ($types->isEmpty()) {
            return null;
        }

        return $types->count() === 1 ? $types->first() : self::MIXED;
    }

    private function coveredDates(array $ranges, ?string $dateFrom, ?string $dateTo): array
    {
        $dates = collect($ranges)
            ->map(function (array $range): ?string {
                $start = $range['start'] ?? null;

                return $start ? Carbon::parse($start)->toDateString() : null;
            })
            ->filter()
            ->unique()
            ->values();

        if ($dates->isNotEmpty()) {
            return $dates->all();
        }

        if (blank($dateFrom)) {
            return [];
        }

        $cursor = Carbon::parse($dateFrom)->startOfDay();
        $end = blank($dateTo) ? $cursor->copy() : Carbon::parse($dateTo)->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $dates->push($cursor->toDateString());
            $cursor->addDay();
        }

        return $dates->unique()->values()->all();
    }

    private function dateContext(EmployeeModel $employee, string $date): array
    {
        $isRestDay = (bool) $this->scheduleResolver->resolve($employee, $date)['is_rest_day'];
        $holiday = $this->holidayForDate($employee, $date);
        $holidayCode = $this->holidayCode($holiday);

        $benefitCode = match ($holidayCode) {
            'rh' => $isRestDay ? 'RH-RD-OT' : 'RH-OT',
            'snw' => $isRestDay ? 'SH-RD-OT' : 'SH-OT',
            default => $isRestDay ? 'RD-OT' : 'R-OT',
        };

        return [
            'date' => $date,
            'is_rest_day' => $isRestDay,
            'benefit_code' => $benefitCode,
            'holiday_name' => $holiday?->title,
            'holiday_label' => $holidayCode === 'rh' ? 'regular holiday' : 'special non-working holiday',
        ];
    }

    private function holidayForDate(EmployeeModel $employee, string $date): ?Holiday
    {
        return Holiday::query()
            ->whereDate('ddate', $date)
            ->whereIn('branchhol', [0, (int) ($employee->branch ?? 0)])
            ->orderByDesc('branchhol')
            ->first();
    }

    private function holidayCode(?Holiday $holiday): ?string
    {
        if (! $holiday) {
            return null;
        }

        return match (strtolower(trim((string) $holiday->holiday_type))) {
            'regular', 'regular_holiday' => 'rh',
            'special_non_working', 'special_non-working', 'special', 'company', 'other' => 'snw',
            default => null,
        };
    }

    private function findBenefit(string $preferredCode): ?BenefitModel
    {
        $benefits = BenefitModel::query()
            ->where('typebeni', 2)
            ->get();

        $byCode = $benefits->first(
            fn (BenefitModel $benefit): bool => strtoupper(trim((string) $benefit->code)) === $preferredCode
        );

        if ($byCode) {
            return $byCode;
        }

        return $benefits->first(function (BenefitModel $benefit) use ($preferredCode): bool {
            $name = strtolower(trim((string) $benefit->name));
            $isOvertime = str_contains($name, 'overtime');

            if (in_array($preferredCode, ['RD-OT', 'RH-RD-OT', 'SH-RD-OT'], true)) {
                return $isOvertime && str_contains($name, 'rest day');
            }

            if ($preferredCode === 'RH-OT') {
                return $isOvertime && str_contains($name, 'regular holiday') && ! str_contains($name, 'rest day');
            }

            if ($preferredCode === 'SH-OT') {
                return $isOvertime && (str_contains($name, 'special') || str_contains($name, 'non-working'))
                    && ! str_contains($name, 'rest day');
            }

            return $isOvertime && str_contains($name, 'regular') && ! str_contains($name, 'holiday') && ! str_contains($name, 'rest day');
        });
    }
}
