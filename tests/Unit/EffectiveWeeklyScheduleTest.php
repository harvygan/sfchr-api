<?php

namespace Tests\Unit;

use App\Models\EmSched;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;

class EffectiveWeeklyScheduleTest extends TestCase
{
    public function test_it_returns_only_the_latest_applicable_version_for_each_weekday(): void
    {
        $legacyMonday = $this->schedule(95, 1, '08:00', null);
        $currentMonday = $this->schedule(95, 1, '09:00', '2026-07-24');
        $futureMonday = $this->schedule(95, 1, '10:00', '2026-09-01');
        $legacyTuesday = $this->schedule(95, 2, '08:30', null);

        $rows = EmSched::selectEffectiveWeeklySchedule(
            new Collection([$legacyMonday, $futureMonday, $currentMonday, $legacyTuesday]),
            '2026-08-18'
        );

        $this->assertCount(2, $rows);
        $this->assertSame([$currentMonday->id, $legacyTuesday->id], $rows->pluck('id')->all());
        $this->assertNotContains($legacyMonday->id, $rows->pluck('id')->all());
    }

    public function test_it_ignores_a_schedule_version_after_its_end_date(): void
    {
        $legacyMonday = $this->schedule(95, 1, '08:00', null);
        $expiredMonday = $this->schedule(95, 1, '09:00', '2026-07-01', '2026-07-31');

        $rows = EmSched::selectEffectiveWeeklySchedule(
            new Collection([$legacyMonday, $expiredMonday]),
            '2026-08-18'
        );

        $this->assertSame([$legacyMonday->id], $rows->pluck('id')->all());
        $this->assertNotContains($expiredMonday->id, $rows->pluck('id')->all());
    }

    private function schedule(
        int $employeeId,
        int $day,
        string $amIn,
        ?string $effectiveDate,
        ?string $endDate = null
    ): EmSched {
        static $id = 0;

        $schedule = new EmSched([
            'emid' => $employeeId,
            'sday' => $day,
            'sinam' => $amIn,
            'soutam' => '12:00',
            'sinpm' => '13:00',
            'soutpm' => '17:00',
            'effective_date' => $effectiveDate,
            'end_date' => $endDate,
        ]);

        $schedule->id = ++$id;

        return $schedule;
    }
}
