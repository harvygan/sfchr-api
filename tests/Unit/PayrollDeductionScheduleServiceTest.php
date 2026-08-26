<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\PayrollDeductionScheduleService;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PayrollDeductionScheduleServiceTest extends TestCase
{
    private PayrollDeductionScheduleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PayrollDeductionScheduleService();
    }

    public function test_canonical_cutoff_order_advances_across_month_and_year(): void
    {
        $this->assertSame('2026-08-2', (new PayrollCutoff(2026, 8, 1))->next()->key());
        $this->assertSame('2026-09-1', (new PayrollCutoff(2026, 8, 2))->next()->key());
        $this->assertSame('2027-01-1', (new PayrollCutoff(2026, 12, 2))->next()->key());
    }

    public function test_manila_filing_windows_map_to_canonical_cutoffs(): void
    {
        foreach ([
            '2026-07-28' => '2026-08-1',
            '2026-08-01' => '2026-08-1',
            '2026-08-11' => '2026-08-1',
            '2026-08-12' => '2026-08-2',
            '2026-08-27' => '2026-08-2',
            '2026-08-28' => '2026-09-1',
            '2026-09-11' => '2026-09-1',
            '2026-09-12' => '2026-09-2',
            '2026-12-28' => '2027-01-1',
        ] as $date => $expected) {
            $this->assertSame($expected, $this->service->filingWindowCandidate($date)->key(), $date);
        }
    }

    public function test_frequency_is_applied_after_the_filing_window_anchor(): void
    {
        $first = $this->service->filingWindowCandidate('2026-08-05');
        $second = $this->service->filingWindowCandidate('2026-08-20');

        $this->assertSame('2026-08-1', $this->service->nextEligible($first, 'semi_monthly')->key());
        $this->assertSame('2026-08-2', $this->service->nextEligible($first, 'monthly_month_end')->key());
        $this->assertSame('2026-09-1', $this->service->nextEligible($second, 'monthly_first_cutoff')->key());
        $this->assertSame('2026-08-2', $this->service->nextEligible($second, 'monthly_month_end')->key());
    }

    public function test_required_august_to_december_fixed_example_has_nine_cutoffs_and_1800_total(): void
    {
        $rows = $this->service->enumerate(
            new PayrollCutoff(2026, 8, 2),
            new PayrollCutoff(2026, 12, 2),
            PayrollDeductionScheduleService::FREQUENCY_SEMI_MONTHLY
        );

        $this->assertSame([
            '2026-08-2', '2026-09-1', '2026-09-2', '2026-10-1', '2026-10-2',
            '2026-11-1', '2026-11-2', '2026-12-1', '2026-12-2',
        ], array_map(fn (PayrollCutoff $cutoff) => $cutoff->key(), $rows));
        $this->assertCount(9, $rows);
        $this->assertSame(1800.0, count($rows) * 200.0);
    }

    public function test_first_only_and_second_only_frequency_are_inclusive(): void
    {
        $first = $this->service->enumerate(new PayrollCutoff(2026, 8, 1), new PayrollCutoff(2026, 10, 1), 'monthly_first_cutoff');
        $second = $this->service->enumerate(new PayrollCutoff(2026, 8, 2), new PayrollCutoff(2026, 10, 2), 'monthly_month_end');

        $this->assertSame(['2026-08-1', '2026-09-1', '2026-10-1'], array_map(fn ($row) => $row->key(), $first));
        $this->assertSame(['2026-08-2', '2026-09-2', '2026-10-2'], array_map(fn ($row) => $row->key(), $second));
    }

    public function test_incompatible_end_cutoff_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->enumerate(new PayrollCutoff(2026, 8, 1), new PayrollCutoff(2026, 10, 2), 'monthly_first_cutoff');
    }

    public function test_matching_is_canonical_and_ignores_flexible_coverage_dates(): void
    {
        $scheduled = new PayrollCutoff(2026, 8, 2);
        $this->assertTrue($this->service->matchesPayroll($scheduled, 2026, 8, 2, 'cutoff'));
        $this->assertFalse($this->service->matchesPayroll($scheduled, 2026, 8, 1, 'cutoff'));
        $this->assertTrue($this->service->matchesPayroll($scheduled, 2026, 8, 2, 'custom'));
        $this->assertTrue($this->service->matchesPayroll($scheduled, 2026, 8, 2, 'weekly'));
    }
}
