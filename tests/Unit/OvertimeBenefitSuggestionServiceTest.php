<?php

namespace Tests\Unit;

use App\Models\EmployeeModel;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Services\DTR\OvertimeBenefitSuggestionService;
use PHPUnit\Framework\TestCase;

class OvertimeBenefitSuggestionServiceTest extends TestCase
{
    public function test_it_classifies_a_scheduled_day_as_regular_overtime(): void
    {
        $service = new OvertimeBenefitSuggestionService($this->resolver([
            '2026-09-03' => false,
        ]));

        self::assertSame(
            OvertimeBenefitSuggestionService::REGULAR,
            $service->classifyDates(new EmployeeModel, ['2026-09-03'])
        );
    }

    public function test_it_classifies_a_day_without_a_schedule_as_rest_day_overtime(): void
    {
        $service = new OvertimeBenefitSuggestionService($this->resolver([
            '2026-09-06' => true,
        ]));

        self::assertSame(
            OvertimeBenefitSuggestionService::REST_DAY,
            $service->classifyDates(new EmployeeModel, ['2026-09-06'])
        );
    }

    public function test_it_does_not_force_one_benefit_for_mixed_schedule_dates(): void
    {
        $service = new OvertimeBenefitSuggestionService($this->resolver([
            '2026-09-05' => false,
            '2026-09-06' => true,
        ]));

        self::assertSame(
            OvertimeBenefitSuggestionService::MIXED,
            $service->classifyDates(new EmployeeModel, ['2026-09-05', '2026-09-06'])
        );
    }

    private function resolver(array $restDays): EmployeeScheduleResolver
    {
        return new class($restDays) extends EmployeeScheduleResolver
        {
            public function __construct(private readonly array $restDays) {}

            public function resolve(EmployeeModel $employee, string $date): array
            {
                return ['is_rest_day' => $this->restDays[$date]];
            }
        };
    }
}
