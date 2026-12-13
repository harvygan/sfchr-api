<?php

declare(strict_types=1);

namespace App\Services\Leave;

use Carbon\CarbonImmutable;

/** Pure, read-only calculation shared by previews and durable processing. */
final class LeaveCreditEntitlementCalculator
{
    public function __construct(private readonly LeaveCreditAnnualGrantCalculator $annual)
    {
    }

    /**
     * @param array<string,mixed> $rule Frozen rule for one VL, SL, or fixed SIL bucket.
     * @param array<string,mixed> $facts hire_date, eligible_from, eligible_until, and optional historical_coverage_verified.
     * @return array<string,mixed>
     */
    public function fixed(string $bucket, array $rule, array $facts, int $year, CarbonImmutable $asOf, array $awardedIdentities = []): array
    {
        $asOf = $asOf->endOfDay();
        $blocked = [];
        $hire = $this->date($facts['hire_date'] ?? null);
        $from = $this->date($facts['eligible_from'] ?? null);
        $until = $this->date($facts['eligible_until'] ?? null)?->endOfDay();
        $basis = $rule['effectivity_basis'] ?? null;
        $method = $rule['earning_method'] ?? null;
        $startMonth = match ($basis) {
            'calendar_year' => 1,
            'configured_month' => (int) ($rule['effectivity_month'] ?? 0),
            'hire_month' => $hire ? ($hire->year === $year ? $hire->month : 1) : 0,
            default => 0,
        };
        if ($startMonth < 1 || $startMonth > 12) $blocked[] = 'effectivity_unresolved';
        if ($basis === 'hire_month' && !$hire) $blocked[] = 'hire_date_required';
        if (!$hire && ($rule['eligibility_start'] ?? '') === 'after_one_year') $blocked[] = 'hire_date_required';
        if (!in_array($rule['eligibility_start'] ?? null, ['existing_effectivity', 'after_one_year'], true))
            $blocked[] = 'eligibility_unresolved';
        if ($hire && $hire->year > $year) $blocked[] = 'before_hire';
        if (($rule['eligibility_start'] ?? '') === 'after_one_year' && $hire) {
            $anniversary = $this->anniversary($hire, $hire->year + 1, $rule['feb29_anniversary'] ?? null);
            if ($anniversary === null) $blocked[] = 'leap_anniversary_unresolved';
            else $from = $this->later($from, $anniversary);
        }
        if ($hire) $from = $this->later($from, $hire);
        $from = $this->later($from, CarbonImmutable::create($year, max(1, $startMonth), 1));
        if ($blocked !== []) return $this->blocked($method, $blocked);
        $segments = [];
        $rawIntervals = $facts['eligible_intervals'] ?? null;
        if ($rawIntervals !== null && !is_array($rawIntervals)) return $this->blocked($method, ['eligibility_intervals_invalid']);
        foreach ($rawIntervals ?? [['from' => "$year-01-01", 'until' => "$year-12-31"]] as $interval) {
            if (!is_array($interval) || !isset($interval['from'], $interval['until'])
                || !($start = $this->date($interval['from'])) || !($end = $this->date($interval['until'])) || $start->gt($end))
                return $this->blocked($method, ['eligibility_intervals_invalid']);
            $start = $this->later($start, $from);
            $end = $end->endOfDay();
            if ($until && $end->gt($until)) $end = $until;
            if ($start && $start->lte($end)) $segments[] = [$start, $end];
        }
        usort($segments, fn (array $a, array $b): int => $a[0]->getTimestamp() <=> $b[0]->getTimestamp());
        $merged = [];
        foreach ($segments as [$start, $end]) {
            $lastIndex = count($merged) - 1;
            if ($lastIndex >= 0 && $start->lte($merged[$lastIndex][1]->addDay())) {
                if ($end->gt($merged[$lastIndex][1])) $merged[$lastIndex][1] = $end;
            } else $merged[] = [$start, $end];
        }
        $segments = $merged;
        $amount = $this->units($rule['credit_amount'] ?? '0');
        $periods = [];
        if ($method === 'monthly') {
            $timing = $rule['monthly_timing'] ?? null;
            $partial = $rule['partial_month'] ?? null;
            if (!in_array($timing, ['month_start', 'month_end'], true)) $blocked[] = 'monthly_timing_required';
            if (!in_array($partial, ['full_month', 'any_eligible'], true)) $blocked[] = 'partial_month_rule_required';
            if ($timing === 'month_start' && $partial === 'full_month') $blocked[] = 'future_service_cannot_be_verified_at_month_start';
            if ($blocked !== []) return $this->blocked($method, $blocked);
            for ($month = $startMonth; $month <= 12; $month++) {
                $first = CarbonImmutable::create($year, $month, 1);
                $last = $first->endOfMonth();
                $eligibleStarts = [];
                foreach ($segments as [$segmentStart, $segmentEnd]) {
                    if ($segmentStart->gt($last) || $segmentEnd->lt($first)) continue;
                    if ($partial === 'full_month' && ($segmentStart->gt($first) || $segmentEnd->lt($last))) continue;
                    $eligibleStarts[] = $this->later($first, $segmentStart);
                }
                if ($eligibleStarts === []) continue;
                usort($eligibleStarts, fn (CarbonImmutable $a, CarbonImmutable $b): int => $a->getTimestamp() <=> $b->getTimestamp());
                $due = $timing === 'month_end' ? $last : $eligibleStarts[0];
                $identity = "$bucket:monthly:$year:".sprintf('%02d', $month);
                $periods[] = ['identity' => $identity, 'period' => $first->format('Y-m'), 'due_date' => $due->toDateString(), 'amount_units' => $amount,
                    'already_awarded' => in_array($identity, $awardedIdentities, true), 'due' => $due->lte($asOf)];
            }
        } elseif ($method === 'annual_upfront') {
            $grant = $segments === [] ? null : $segments[0][0];
            foreach ($segments as [$segmentStart]) if ($grant === null || $segmentStart->lt($grant)) $grant = $segmentStart;
            if ($grant) {
                $annualResult = $this->annual->calculateWithSil(
                    $bucket === 'vl' ? (string) ($rule['credit_amount'] ?? '0') : '0',
                    $bucket === 'sl' ? (string) ($rule['credit_amount'] ?? '0') : '0',
                    $bucket === 'sil' ? (string) ($rule['credit_amount'] ?? '0') : '0',
                    (string) ($rule['annual_proration_method'] ?? 'full_grant'), $grant->month,
                );
                $annual = (int) $annualResult[$bucket.'_units'];
                $identity = "$bucket:annual:$year";
                $periods[] = ['identity' => $identity, 'period' => (string) $year, 'due_date' => $grant->toDateString(), 'amount_units' => $annual,
                    'already_awarded' => in_array($identity, $awardedIdentities, true), 'due' => $grant->lte($asOf)];
            }
        } else $blocked[] = 'earning_method_unresolved';
        $dueUnits = 0;
        $projected = 0;
        $additional = 0;
        $actuallyAwarded = 0;
        $next = null;
        foreach ($periods as $period) {
            $projected += $period['amount_units'];
            if ($period['already_awarded']) $actuallyAwarded += $period['amount_units'];
            if ($period['due']) {
                $dueUnits += $period['amount_units'];
                if (!$period['already_awarded']) $additional += $period['amount_units'];
            } elseif ($next === null) $next = $period['due_date'];
        }
        return ['earning_method' => $method, 'eligible' => $blocked === [], 'blocking_codes' => $blocked,
            'projected_units' => $projected, 'due_units' => $dueUnits, 'actual_awarded_units' => $actuallyAwarded,
            'proposed_additional_units' => $additional,
            'next_earning_date' => $next, 'periods' => $periods];
    }

    /** @return array<string,mixed> */
    public function cumulativeSil(array $bands, ?string $hireDate, CarbonImmutable $asOf, ?int $verifiedPriorUnits, ?string $leapRule): array
    {
        if ($bands === [] || !isset($bands[0]['completed_years'], $bands[0]['target']))
            return $this->blocked('service_milestone', ['service_bands_required']);
        $hire = $this->date($hireDate);
        if (!$hire) return $this->blocked('service_milestone', ['hire_date_required']);
        if ($hire->gt($asOf)) return ['earning_method' => 'service_milestone', 'eligible' => false, 'blocking_codes' => [], 'completed_years' => 0, 'target_units' => 0, 'proposed_additional_units' => 0];
        if ($hire->month === 2 && $hire->day === 29 && !in_array($leapRule, ['feb_28', 'mar_1'], true)) return $this->blocked('service_milestone', ['leap_anniversary_unresolved']);
        $years = max(0, $asOf->year - $hire->year);
        if ($years > 0 && $this->anniversary($hire, $asOf->year, $leapRule)->gt($asOf)) $years--;
        $target = 0;
        $bandYear = null;
        foreach ($bands as $band) if ($years >= (int) $band['completed_years']) {
            $target = $this->units($band['target']);
            $bandYear = (int) $band['completed_years'];
        }
        $additional = $verifiedPriorUnits === null ? null : max(0, $target - $verifiedPriorUnits);
        $next = null;
        $maximumTarget = 0;
        foreach ($bands as $band) {
            $bandTarget = $this->units($band['target']);
            $maximumTarget = max($maximumTarget, $bandTarget);
            if ((int) $band['completed_years'] <= $years || $bandTarget <= max($target, $verifiedPriorUnits ?? 0)) continue;
            $candidate = $this->anniversary($hire, $hire->year + (int) $band['completed_years'], $leapRule);
            if ($candidate && ($next === null || $candidate->lt($next))) $next = $candidate;
        }
        $milestoneDate = $years > 0 ? $this->anniversary($hire, $hire->year + $years, $leapRule)?->toDateString() : null;
        return ['earning_method' => 'service_milestone', 'eligible' => true,
            'blocking_codes' => $verifiedPriorUnits === null ? ['previous_awards_unverified'] : [],
            'completed_years' => $years, 'applicable_band_years' => $bandYear, 'target_units' => $target,
            'verified_awarded_units' => $verifiedPriorUnits, 'proposed_additional_units' => $additional,
            'milestone_status' => $verifiedPriorUnits === null ? 'previous_awards_unverified'
                : ($additional > 0 ? 'additional_due' : ($next ? 'future_milestone'
                    : ($maximumTarget > 0 && $verifiedPriorUnits >= $maximumTarget ? 'maximum_reached' : 'no_future_award'))),
            'milestone_date' => $milestoneDate, 'next_earning_date' => $next?->toDateString(), 'identity' => "sil:cumulative:$bandYear"];
    }

    /** @return array<string,mixed> */
    public function birthday(array $rule, ?string $birthDate, int $year, CarbonImmutable $asOf, ?string $leapRule, ?string $hireDate = null, ?string $firstGrantNotBefore = null): array
    {
        if (!($rule['enabled'] ?? false)) return ['eligible' => false, 'blocking_codes' => [], 'proposed_additional_units' => 0];
        $birth = $this->date($birthDate);
        if (!$birth) return $this->blocked('birthday', ['birth_date_required']);
        $observed = $this->anniversary($birth, $year, $leapRule);
        if (!$observed) return $this->blocked('birthday', ['leap_birthday_unresolved']);
        $period = $rule['benefit_period'] ?? null;
        $timing = $rule['grant_timing'] ?? null;
        $window = $rule['date_window'] ?? null;
        $blocked = [];
        if (!in_array($period, ['calendar_year', 'birthday_year'], true)) $blocked[] = 'birthday_benefit_period_required';
        if (!in_array($window, ['exact', 'month'], true)) $blocked[] = 'birthday_permitted_dates_required';
        if (!in_array($rule['carryover_mode'] ?? null, ['disabled', 'unlimited', 'capped'], true))
            $blocked[] = 'birthday_carryover_rule_required';
        if (($rule['carryover_mode'] ?? null) === 'capped' && !isset($rule['carryover_limit']))
            $blocked[] = 'birthday_carryover_limit_required';
        if (($rule['expire_month_end'] ?? false) && in_array($rule['carryover_mode'] ?? null, ['unlimited', 'capped'], true))
            $blocked[] = 'birthday_expiry_carryover_incompatible';
        if (!in_array($timing, ['year_start', 'month_start', 'birthday'], true)) $blocked[] = 'birthday_grant_timing_required';
        $grant = match ($timing) {
            'year_start' => $observed->startOfYear(), 'month_start' => $observed->startOfMonth(), default => $observed,
        };
        $cycleStart = $period === 'birthday_year' ? $observed : $observed->startOfYear();
        $permittedStart = $window === 'month' ? $observed->startOfMonth() : $observed;
        if ($grant->lt($cycleStart)) $blocked[] = 'birthday_cycle_timing_incompatible';
        if ($permittedStart->lt($grant)) $blocked[] = 'grant_after_first_permitted_date';
        if ($permittedStart->lt($cycleStart)) $blocked[] = 'birthday_window_precedes_cycle';
        // A first-period grant may be due at approved commencement when its normal
        // grant date has passed and the permitted leave window is still open.
        $firstDate = $this->date($firstGrantNotBefore);
        if ($firstDate && $grant->lt($firstDate)) $grant = $firstDate;
        $hire = $this->date($hireDate);
        $eligibility = $rule['eligibility_start'] ?? null;
        if ($eligibility === 'pending_decision' || !in_array($eligibility, ['all_covered', 'after_one_year'], true)) $blocked[] = 'birthday_eligibility_unresolved';
        if ($eligibility === 'after_one_year' && !$hire) $blocked[] = 'hire_date_required';
        $firstEligible = $eligibility === 'after_one_year' && $hire
            ? $this->anniversary($hire, $hire->year + 1, $rule['feb29_anniversary'] ?? null) : $hire;
        if ($eligibility === 'after_one_year' && !$firstEligible) $blocked[] = 'leap_anniversary_unresolved';
        $employeeEligible = (!$firstEligible || $firstEligible->lte($grant))
            && $grant->lte($window === 'month' ? $observed->endOfMonth() : $observed);
        $cycleEnd = $period === 'birthday_year' ? $this->anniversary($birth, $year + 1, $leapRule)?->subDay() : $observed->endOfYear();
        if ($cycleEnd === null) return $this->blocked('birthday', array_merge($blocked, ['leap_birthday_unresolved']));
        return ['earning_method' => 'birthday', 'eligible' => $blocked === [] ? $employeeEligible : null, 'blocking_codes' => $blocked,
            'identity' => "birthday:$year", 'benefit_start' => $cycleStart->toDateString(), 'benefit_end' => $cycleEnd->toDateString(),
            'grant_date' => $grant->toDateString(), 'permitted_start' => ($window === 'month' ? $observed->startOfMonth() : $observed)->toDateString(),
            'permitted_end' => ($window === 'month' ? $observed->endOfMonth() : $observed)->toDateString(),
            'expiry_date' => ($rule['expire_month_end'] ?? false) ? $observed->endOfMonth()->toDateString() : null,
            'due_units' => $employeeEligible && $grant->lte($asOf->endOfDay()) ? $this->units($rule['credit_quantity'] ?? '0') : 0,
            'projected_units' => $employeeEligible ? $this->units($rule['credit_quantity'] ?? '0') : 0,
            'next_earning_date' => $employeeEligible && $grant->gt($asOf) ? $grant->toDateString() : null];
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return null;
        try { $date = CarbonImmutable::createFromFormat('!Y-m-d', $value); return $date && $date->format('Y-m-d') === $value ? $date : null; }
        catch (\Throwable) { return null; }
    }

    private function later(?CarbonImmutable $a, ?CarbonImmutable $b): ?CarbonImmutable
    {
        return $a === null ? $b : ($b === null || $a->gte($b) ? $a : $b);
    }

    private function anniversary(CarbonImmutable $date, int $year, ?string $leapRule): ?CarbonImmutable
    {
        if ($date->month === 2 && $date->day === 29 && !CarbonImmutable::create($year, 1, 1)->isLeapYear()) {
            return match ($leapRule) { 'feb_28' => CarbonImmutable::create($year, 2, 28), 'mar_1' => CarbonImmutable::create($year, 3, 1), default => null };
        }
        return CarbonImmutable::create($year, $date->month, $date->day);
    }

    private function units(mixed $value): int
    {
        $value = (string) ($value ?? '0');
        if (!preg_match('/^\d+(?:\.\d{1,3})?$/', $value)) throw new \InvalidArgumentException('Credit amount must have at most three decimal places.');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
    }

    private function blocked(string|null $method, array $codes): array
    {
        return ['earning_method' => $method, 'eligible' => null, 'blocking_codes' => $codes,
            'projected_units' => null, 'due_units' => null, 'proposed_additional_units' => null, 'periods' => [], 'next_earning_date' => null];
    }
}
