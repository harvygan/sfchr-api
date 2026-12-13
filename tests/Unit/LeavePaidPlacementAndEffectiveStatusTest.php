<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Services\Leave\LeaveDurationService;
use App\Services\Leave\LeaveEffectiveStatusResolver;
use App\Services\Leave\LeavePaidPlacementService;
use App\Services\Leave\LeaveWorkdayCalculator;
use Tests\TestCase;

final class LeavePaidPlacementAndEffectiveStatusTest extends TestCase
{
    public function test_paid_placement_is_available_only_for_an_exact_one_day_half_funding_split(): void
    {
        $scheduleResolver = $this->createMock(EmployeeScheduleResolver::class);
        $service = new LeavePaidPlacementService(
            new LeaveDurationService(),
            new LeaveWorkdayCalculator($scheduleResolver),
            $scheduleResolver,
        );
        $employee = new EmployeeModel();
        $employee->id = 67;
        $workdays = [
            'number_of_working_days' => 1.0,
            'days' => [[
                'is_workday' => true,
                'holiday' => false,
                'schedule' => [
                    'source' => 'weekly',
                    'am_in' => '08:00:00',
                    'am_out' => '12:00:00',
                    'pm_in' => '13:00:00',
                    'pm_out' => '17:00:00',
                ],
            ]],
        ];
        $funding = ['paid_total' => 0.5, 'unpaid' => 0.5, 'total' => 1.0, 'other' => 0.0];

        $eligible = $service->eligibility(
            $employee,
            '2026-12-03',
            '2026-12-03',
            LeaveDurationService::WHOLE_DAY,
            $workdays,
            $funding,
        );

        self::assertTrue($eligible['eligible']);
        self::assertSame('2026-12-03', $eligible['work_date']);
        self::assertSame(['am', 'pm'], array_column($eligible['segments'], 'key'));

        $notEligible = $service->eligibility(
            $employee,
            '2026-12-03',
            '2026-12-03',
            LeaveDurationService::WHOLE_DAY,
            $workdays,
            ['paid_total' => 0.75, 'unpaid' => 0.25, 'total' => 1.0, 'other' => 0.0],
        );
        self::assertFalse($notEligible['eligible']);
    }

    public function test_effective_status_preserves_approval_state_when_no_reconciliation_exists(): void
    {
        $resolver = new LeaveEffectiveStatusResolver();

        $approved = $resolver->resolve(new LeaveStatusFixture([
            'id' => 17,
            'apprec' => 1,
            'hrrev' => 1,
            'noworkday' => 1,
        ]));
        $pending = $resolver->resolve(new LeaveStatusFixture([
            'id' => 18,
            'apprec' => 0,
            'hrrev' => 0,
            'noworkday' => 1,
        ]));

        self::assertSame(LeaveEffectiveStatusResolver::APPROVED, $approved['status_code']);
        self::assertSame('Approved', $approved['status_label']);
        self::assertSame(LeaveEffectiveStatusResolver::PENDING, $pending['status_code']);
    }
}

final class LeaveStatusFixture extends LeaveFile
{
    public function __construct(private readonly array $fixture)
    {
    }

    public function getKey(): mixed
    {
        return $this->fixture['id'] ?? null;
    }

    public function getAttribute($key): mixed
    {
        return $this->fixture[$key] ?? null;
    }
}
