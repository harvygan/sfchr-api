<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Leave\LeaveDurationService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class LeaveDurationServiceTest extends TestCase
{
    private LeaveDurationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LeaveDurationService();
    }

    public function test_duration_values_are_semantic_and_labels_are_conventional(): void
    {
        self::assertSame('first_half', $this->service->normalize('AM'));
        self::assertSame('second_half', $this->service->normalize('pm'));
        self::assertSame('Half Day - First Half (AM)', $this->service->label('first_half'));
        self::assertSame(0.5, $this->service->units('second_half'));
    }

    public function test_half_day_is_supported_for_forced_leave_and_others(): void
    {
        foreach (['Forced Leave', 'Others'] as $leaveType) {
            self::assertSame(
                LeaveDurationService::FIRST_HALF,
                $this->service->validate($leaveType, LeaveDurationService::FIRST_HALF, '2026-09-24', '2026-09-24'),
            );
        }
    }

    public function test_half_day_still_rejects_unsupported_leave_types(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->validate('Maternity/Paternity', LeaveDurationService::FIRST_HALF, '2026-09-24', '2026-09-24');
    }

    public function test_half_day_still_requires_one_leave_date(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->validate('Forced Leave', LeaveDurationService::FIRST_HALF, '2026-09-24', '2026-09-25');
    }

    public function test_first_and_second_segments_follow_schedule_slots(): void
    {
        $schedule = [
            'am_in' => '08:00:00', 'am_out' => '12:00:00',
            'pm_in' => '13:00:00', 'pm_out' => '17:00:00',
        ];

        self::assertSame('am', $this->service->selectedSegment($schedule, 'first_half')['key']);
        self::assertSame('pm', $this->service->selectedSegment($schedule, 'second_half')['key']);
    }
}
