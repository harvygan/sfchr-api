<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\MoneyCents;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanScheduleCalculator
{
    public const FREQUENCIES = ['semi_monthly', 'monthly_first_cutoff', 'monthly_month_end'];

    public function fromMonthlyAmount(string|int $total, string|int $monthly, string $frequency, PayrollCutoff $start): array
    {
        $totalCents = $this->positiveMoney($total, 'official_total_payable');
        $monthlyCents = $this->positiveMoney($monthly, 'official_monthly_amortization');
        $this->validateFrequencyAndStart($frequency, $start);

        $rows = [];
        $remaining = $totalCents;
        $year = $start->year;
        $month = $start->month;
        $monthlySequence = 1;
        $cutoffSequence = 1;

        while ($remaining > 0) {
            $monthlyDue = min($monthlyCents, $remaining);
            $monthlyCutoffs = $this->cutoffsForMonth($frequency);
            $monthlyAllocations = count($monthlyCutoffs) === 2
                ? [intdiv($monthlyDue, 2), $monthlyDue - intdiv($monthlyDue, 2)]
                : [$monthlyDue];
            $cutoffs = $monthlyCutoffs;
            if ($monthlySequence === 1) {
                $cutoffs = array_values(array_filter($cutoffs, fn (int $cutoff) => $cutoff >= $start->cutoff));
            }
            if ($cutoffs === []) {
                [$year, $month] = $this->nextMonth($year, $month);
                continue;
            }

            $scheduledThisMonth = 0;
            foreach ($cutoffs as $cutoff) {
                $allocationIndex = array_search($cutoff, $monthlyCutoffs, true);
                $allocation = $monthlyAllocations[$allocationIndex];
                if ($allocation === 0) {
                    continue;
                }
                $rows[] = [
                    'year' => $year, 'month' => $month, 'cutoff' => $cutoff,
                    'scheduled_amount' => MoneyCents::toDecimal($allocation),
                    'monthly_sequence' => $monthlySequence, 'cutoff_sequence' => $cutoffSequence++,
                    'status' => 'scheduled',
                ];
                $scheduledThisMonth += $allocation;
            }
            $remaining -= $scheduledThisMonth;
            $monthlySequence++;
            [$year, $month] = $this->nextMonth($year, $month);
            if ($monthlySequence > 1200) {
                throw ValidationException::withMessages(['official_total_payable' => 'The calculated Government Loan term is too long.']);
            }
        }

        return $this->result($rows, $totalCents, $monthlyCents);
    }

    public function fromTerm(string|int $total, int $months, string $frequency, PayrollCutoff $start): array
    {
        $totalCents = $this->positiveMoney($total, 'official_total_payable');
        if ($months < 1 || $months > 1200) {
            throw ValidationException::withMessages(['term_months' => 'The term must be between 1 and 1200 months.']);
        }
        $monthlyCents = intdiv($totalCents + $months - 1, $months);

        return $this->fromMonthlyAmount(MoneyCents::toDecimal($totalCents), MoneyCents::toDecimal($monthlyCents), $frequency, $start);
    }

    public function estimate(string|int $principal, string|int $ratePercent, string|int $fees = '0.00'): array
    {
        $principalCents = $this->positiveMoney($principal, 'approved_principal');
        $feesCents = MoneyCents::fromDecimal($fees);
        $rate = (float) $ratePercent;
        if ($rate < 0 || $feesCents < 0) {
            throw ValidationException::withMessages(['interest_rate_percent' => 'Interest and fees cannot be negative.']);
        }
        $interestCents = (int) round($principalCents * ($rate / 100), 0, PHP_ROUND_HALF_UP);

        return [
            'principal' => MoneyCents::toDecimal($principalCents),
            'interest' => MoneyCents::toDecimal($interestCents),
            'fees' => MoneyCents::toDecimal($feesCents),
            'estimated_total' => MoneyCents::toDecimal($principalCents + $interestCents + $feesCents),
        ];
    }

    private function result(array $rows, int $totalCents, int $monthlyCents): array
    {
        $sum = array_sum(array_map(fn (array $row) => MoneyCents::fromDecimal($row['scheduled_amount']), $rows));
        if ($sum !== $totalCents || $rows === []) {
            throw new \LogicException('Government Loan schedule does not reconcile to the official total.');
        }
        $last = $rows[array_key_last($rows)];

        return [
            'rows' => $rows,
            'official_total_payable' => MoneyCents::toDecimal($totalCents),
            'official_monthly_amortization' => MoneyCents::toDecimal($monthlyCents),
            'month_count' => max(array_column($rows, 'monthly_sequence')),
            'cutoff_count' => count($rows),
            'planned_end' => ['year' => $last['year'], 'month' => $last['month'], 'cutoff' => $last['cutoff']],
            'final_payment' => $last['scheduled_amount'],
        ];
    }

    private function positiveMoney(string|int $value, string $field): int
    {
        try { $cents = MoneyCents::fromDecimal($value); }
        catch (\InvalidArgumentException $e) { throw ValidationException::withMessages([$field => $e->getMessage()]); }
        if ($cents <= 0) { throw ValidationException::withMessages([$field => 'The amount must be greater than zero.']); }
        return $cents;
    }

    private function validateFrequencyAndStart(string $frequency, PayrollCutoff $start): void
    {
        if (! in_array($frequency, self::FREQUENCIES, true)) {
            throw ValidationException::withMessages(['frequency' => 'The selected Government Loan frequency is invalid.']);
        }
        if ($frequency === 'monthly_first_cutoff' && $start->cutoff !== 1) {
            throw ValidationException::withMessages(['start_cutoff' => 'Monthly first-cutoff loans must start on cutoff 1.']);
        }
        if ($frequency === 'monthly_month_end' && $start->cutoff !== 2) {
            throw ValidationException::withMessages(['start_cutoff' => 'Monthly month-end loans must start on cutoff 2.']);
        }
    }

    private function cutoffsForMonth(string $frequency): array
    {
        return match ($frequency) {
            'semi_monthly' => [1, 2],
            'monthly_first_cutoff' => [1],
            'monthly_month_end' => [2],
        };
    }

    private function nextMonth(int $year, int $month): array
    {
        return $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
    }
}
