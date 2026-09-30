<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CashAdvanceCanonicalScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class CashAdvanceDynamicPayableTermMariaDbTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Cash Advance dynamic term tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropIfExists('payrelease');
        Schema::create('payrelease', function (Blueprint $table): void {
            $table->unsignedInteger('emid');
            $table->unsignedInteger('lyr');
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedTinyInteger('payprd');
            $table->boolean('payrel')->default(false);
            $table->string('payroll_coverage_type')->nullable();
        });
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropIfExists('payrelease');
        }

        parent::tearDown();
    }

    public function test_regular_calendar_month_matrix_and_year_end_boundary(): void
    {
        $service = app(CashAdvanceCanonicalScheduleService::class);

        self::assertSame(range(1, 12), $this->termOptions($service, '2026-01-05', [1, 2])['options']);
        self::assertSame(range(1, 4), $this->termOptions($service, '2026-09-05', [1, 2])['options']);

        $this->release(2026, 9, 1);
        self::assertSame(range(1, 4), $this->termOptions($service, '2026-09-05', [1, 2])['options']);

        self::assertSame(range(1, 3), $this->termOptions($service, '2026-09-05', [1])['options']);
        self::assertSame(10, $this->termOptions($service, '2026-09-05', [1])['first_usable_month']);

        $this->release(2026, 9, 2);
        self::assertSame(range(1, 3), $this->termOptions($service, '2026-09-05', [1, 2])['options']);
        self::assertSame(10, $this->termOptions($service, '2026-09-05', [1, 2])['first_usable_month']);

        self::assertSame(range(1, 2), $this->termOptions($service, '2026-11-05', [1, 2])['options']);
        self::assertSame([1], $this->termOptions($service, '2026-12-05', [1, 2])['options']);

        $this->release(2026, 12, 1);
        $this->release(2026, 12, 2);
        self::assertFalse($this->termOptions($service, '2026-12-05', [1, 2])['available']);

        $plan = $service->calculate(
            999,
            1000,
            'cutoff',
            [1, 2],
            3,
            CarbonImmutable::parse('2026-09-05', 'Asia/Manila'),
        );
        self::assertSame(2026, $plan['start']['year']);
        self::assertSame(2026, $plan['end']['year']);
        self::assertNotContains(2027, array_column($plan['occurrences'], 'year'));
    }

    public function test_weekly_selected_period_matrix_and_december_block(): void
    {
        $service = app(CashAdvanceCanonicalScheduleService::class);
        $this->release(2026, 9, 1, 'weekly');

        self::assertSame(
            range(1, 4),
            $this->termOptions($service, '2026-09-05', [4, 5, 6, 7], 'weekly')['options'],
        );

        $firstWeekOnly = $this->termOptions($service, '2026-09-05', [4], 'weekly');
        self::assertSame(range(1, 3), $firstWeekOnly['options']);
        self::assertSame(10, $firstWeekOnly['first_usable_month']);

        self::assertSame(
            range(1, 4),
            $this->termOptions($service, '2026-09-05', [4, 6], 'weekly')['options'],
        );

        $this->release(2026, 12, 1, 'weekly');
        $this->release(2026, 12, 2, 'weekly');
        $this->release(2026, 12, 3, 'weekly');
        $this->release(2026, 12, 4, 'weekly');

        self::assertFalse($this->termOptions($service, '2026-12-05', [4, 5, 6, 7], 'weekly')['available']);
    }

    public function test_manual_start_is_a_lower_bound_and_released_period_is_not_used(): void
    {
        $service = app(CashAdvanceCanonicalScheduleService::class);
        $this->release(2026, 9, 1);
        $manualStart = $service->resolveManualStart('cutoff', [
            'start_month' => '2026-09',
            'start_pay_period' => 1,
        ], [1, 2]);

        $options = $service->payableTermOptions(
            999,
            'cutoff',
            [1, 2],
            CarbonImmutable::parse('2026-09-01', 'Asia/Manila'),
            $manualStart,
        );

        self::assertSame(9, $options['first_eligible_period']['month']);
        self::assertSame(2, $options['first_eligible_period']['payroll_period']);
    }

    public function test_dynamic_payload_tampering_is_rejected(): void
    {
        $service = app(CashAdvanceCanonicalScheduleService::class);
        $options = $this->termOptions($service, '2026-09-05', [1, 2]);

        try {
            $service->validateTerm(12, (int) $options['maximum_term_months']);
            self::fail('A 12-month September payload should be rejected when the maximum is 4.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        try {
            $service->validateTerm(0, 4);
            self::fail('A zero-month payload should be rejected.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        try {
            $service->validateTerm(13, 12);
            self::fail('A new 13-month payload should be rejected.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
    }

    /** @return array<string, mixed> */
    private function termOptions(
        CashAdvanceCanonicalScheduleService $service,
        string $asOf,
        array $selectedPeriods,
        string $coverageType = 'cutoff',
    ): array {
        return $service->payableTermOptions(
            999,
            $coverageType,
            $selectedPeriods,
            CarbonImmutable::parse($asOf, 'Asia/Manila'),
        );
    }

    private function release(int $year, int $month, int $period, string $coverageType = 'cutoff'): void
    {
        DB::table('payrelease')->insert([
            'emid' => 999,
            'lyr' => $year,
            'lmnth' => $month,
            'payprd' => $period,
            'payrel' => 1,
            'payroll_coverage_type' => $coverageType,
        ]);
    }
}
