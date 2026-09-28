<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeChargeAuthorizationRequest;
use App\Services\GeneralChargeAuthorizationService;
use App\Services\Payroll\PayrollDeductionCapacityService;
use App\ValueObjects\Payroll\PayrollDeductionCapacityInput;
use App\ValueObjects\Payroll\ProtectedDeductionCandidate;
use Tests\TestCase;

final class GeneralChargeAuthorizationServiceTest extends TestCase
{
    public function test_regular_cutoff_installment_count_reconciles_exactly_across_year_boundaries(): void
    {
        $rows = app(GeneralChargeAuthorizationService::class)->previewPeriodsFromTerms($this->terms([
            'total_amount' => '1000.01',
            'number_of_installments' => 4,
        ]));

        self::assertSame(['250.00', '250.00', '250.00', '250.01'], array_column($rows, 'amount'));
        self::assertSame([[2026, 9, 1], [2026, 9, 2], [2026, 10, 1], [2026, 10, 2]], array_map(
            static fn (array $row): array => [$row['year'], $row['month'], $row['cutoff']],
            $rows,
        ));
        self::assertSame(100001, array_sum(array_column($rows, 'amount_cents')));
    }

    public function test_thousand_peso_three_installment_preview_reconciles_to_the_exact_total(): void
    {
        $rows = app(GeneralChargeAuthorizationService::class)->previewPeriodsFromTerms($this->terms([
            'total_amount' => '1000.00',
            'number_of_installments' => 3,
        ]));

        self::assertSame(['333.33', '333.33', '333.34'], array_column($rows, 'amount'));
        self::assertSame(100000, array_sum(array_column($rows, 'amount_cents')));
    }

    public function test_weekly_installments_use_canonical_week_periods(): void
    {
        $rows = app(GeneralChargeAuthorizationService::class)->previewPeriodsFromTerms($this->terms([
            'total_amount' => '100.00',
            'number_of_installments' => 3,
            'frequency' => EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY,
            'start_week' => 1,
        ]));

        self::assertSame(['33.33', '33.33', '33.34'], array_column($rows, 'amount'));
        self::assertSame([4, 5, 6], array_column($rows, 'payroll_period'));
        self::assertSame(['2026-09-07', '2026-09-14', '2026-09-21'], array_column($rows, 'canonical_date'));
    }

    public function test_requested_count_cannot_exceed_available_cents(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(GeneralChargeAuthorizationService::class)->previewPeriodsFromTerms($this->terms([
            'total_amount' => '0.02', 'number_of_installments' => 3,
        ]));
    }

    public function test_general_charge_is_between_cash_advance_and_retention_in_real_capacity_order(): void
    {
        $candidate = static fn (string $key, string $type): ProtectedDeductionCandidate => new ProtectedDeductionCandidate(
            key: $key,
            type: $type,
            sourceReference: $key,
            sequence: 1,
            currentDueCents: 20000,
        );

        $result = app(PayrollDeductionCapacityService::class)->evaluate(new PayrollDeductionCapacityInput(
            netBeforeProtectedCents: 55000,
            minimumTakeHomeCents: 0,
            // Intentionally reverse order: the evaluator must enforce the business priority.
            candidates: [
                $candidate('retention', ProtectedDeductionCandidate::TYPE_RETENTION),
                $candidate('general', ProtectedDeductionCandidate::TYPE_GENERAL_CHARGE),
                $candidate('cash-advance', ProtectedDeductionCandidate::TYPE_CASH_ADVANCE),
                $candidate('government-loan', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN),
            ],
        ));

        self::assertSame(['government-loan', 'cash-advance', 'general', 'retention'], array_map(
            static fn ($decision): string => $decision->candidateKey,
            $result->decisions,
        ));
        self::assertSame('deducted', $result->decisionFor('government-loan')?->status);
        self::assertSame('deducted', $result->decisionFor('cash-advance')?->status);
        self::assertSame('deferred_minimum_take_home', $result->decisionFor('general')?->status);
        self::assertSame('blocked_by_higher_priority', $result->decisionFor('retention')?->status);
        self::assertSame('general', $result->decisionFor('retention')?->blockedByCandidateKey);
    }

    private function terms(array $overrides = []): array
    {
        return array_replace([
            'total_amount' => '1000.00',
            'number_of_installments' => 4,
            'frequency' => EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR,
            'start_year' => 2026,
            'start_month' => 9,
            'start_cutoff' => 1,
        ], $overrides);
    }
}
