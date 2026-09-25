<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\CashAdvanceCanonicalScheduleService;
use App\Services\GovernmentLoanScheduleCalculator;
use App\Services\PayrollDeductionScheduleService;
use App\Services\RetentionScheduleCalculator;
use App\ValueObjects\Payroll\PayrollDeductionArrearRequest;
use App\ValueObjects\Payroll\PayrollDeductionArrearSource;
use App\Models\PayrollDeductionArrear;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WholeMonthProtectedDeductionTest extends TestCase
{
    public function test_government_loan_whole_month_has_one_period_three_row_per_month_and_reconciles(): void
    {
        $result = (new GovernmentLoanScheduleCalculator())->fromCoverage(
            total: '10000.01',
            monthly: '3333.34',
            termMonths: null,
            coverageType: GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH,
            selectedPeriods: [],
            start: new WholeMonthPayrollPeriod(2026, 9),
        );

        self::assertSame([3, 3, 3], array_column($result['rows'], 'cutoff'));
        self::assertSame([2026, 2026, 2026], array_column($result['rows'], 'year'));
        self::assertSame(['3333.34', '3333.34', '3333.33'], array_column($result['rows'], 'scheduled_amount'));
        self::assertSame('10000.01', $result['official_total_payable']);
    }

    public function test_government_loan_fixed_whole_month_end_is_inclusive_and_cent_safe(): void
    {
        $result = (new GovernmentLoanScheduleCalculator())->fromFixedEnd(
            total: '100.01',
            coverageType: GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH,
            selectedPeriods: [],
            start: new WholeMonthPayrollPeriod(2026, 10),
            end: new WholeMonthPayrollPeriod(2026, 12),
        );

        self::assertSame([10, 11, 12], array_column($result['rows'], 'month'));
        self::assertSame(['33.33', '33.33', '33.35'], array_column($result['rows'], 'scheduled_amount'));
        self::assertSame(3, $result['month_count']);
        self::assertSame('100.01', $result['official_total_payable']);
    }

    public function test_whole_month_rejects_atomic_period_selection(): void
    {
        $this->expectException(ValidationException::class);

        (new GovernmentLoanScheduleCalculator())->normalizePeriods(
            GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH,
            [1],
        );
    }

    public function test_cash_advance_whole_month_has_no_period_selection_authority(): void
    {
        $service = new CashAdvanceCanonicalScheduleService(new PayrollDeductionScheduleService());

        self::assertSame([], $service->normalizeSelections('whole_month'));

        $this->expectException(ValidationException::class);
        $service->normalizeSelections('whole_month', canonicalPeriods: [3]);
    }

    public function test_retention_whole_month_schedule_uses_one_period_three_row_per_month(): void
    {
        $rows = (new RetentionScheduleCalculator(new PayrollDeductionScheduleService()))->scheduleWholeMonth(
            new WholeMonthPayrollPeriod(2026, 9),
            new WholeMonthPayrollPeriod(2026, 11),
            1000.00,
        );

        self::assertSame([3, 3, 3], array_column($rows, 'cutoff'));
        self::assertSame([1, 2, 3], array_column($rows, 'installment'));
        self::assertSame([1000.0, 1000.0, 1000.0], array_column($rows, 'amount'));
    }

    public function test_only_explicit_whole_month_protected_schedule_may_create_period_three_arrears(): void
    {
        $source = new PayrollDeductionArrearSource(
            sourceType: PayrollDeductionArrear::SOURCE_GOVERNMENT_LOAN,
            governmentLoanId: 10,
            governmentLoanScheduleId: 20,
        );

        new PayrollDeductionArrearRequest(
            employeeId: 1,
            source: $source,
            originalYear: 2026,
            originalMonth: 9,
            originalCutoff: 3,
            amountDeferredCents: 100,
            reasonCode: 'protected_capacity',
            payrollRunKey: '2026-09-3',
            allowWholeMonthPeriod3: true,
        );

        $this->expectException(\InvalidArgumentException::class);
        new PayrollDeductionArrearRequest(
            employeeId: 1,
            source: $source,
            originalYear: 2026,
            originalMonth: 9,
            originalCutoff: 3,
            amountDeferredCents: 100,
            reasonCode: 'protected_capacity',
            payrollRunKey: '2026-09-3-atomic',
        );
    }
}
