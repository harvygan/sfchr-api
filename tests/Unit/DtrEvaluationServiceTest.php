<?php

namespace Tests\Unit;

use App\Services\DTR\DtrEvaluationService;
use App\Services\DTR\OvertimeRegularScheduleService;
use App\Models\DtrRec;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

class DtrEvaluationServiceTest extends TestCase
{
    private DtrEvaluationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new DtrEvaluationService(new OvertimeRegularScheduleService());
    }

    public function test_it_keeps_same_time_lunch_out_and_lunch_in_in_separate_slots(): void
    {
        $row = $this->classify([
            ['time' => '07:56:00', 'type' => 'in'],
            ['time' => '12:10:00', 'type' => 'out'],
            ['time' => '12:10:00', 'type' => 'in'],
            ['time' => '17:56:00', 'type' => 'out'],
        ]);

        $this->assertSame([
            'amin' => '07:56:00',
            'amout' => '12:10:00',
            'pmin' => '12:10:00',
            'pmout' => '17:56:00',
        ], $row);
    }

    public function test_it_uses_schedule_proximity_for_noisy_typed_punches(): void
    {
        $row = $this->classify([
            ['time' => '08:04:00', 'type' => 'in'],
            ['time' => '12:04:00', 'type' => 'out'],
            ['time' => '12:04:00', 'type' => 'in'],
            ['time' => '12:17:00', 'type' => 'out'],
            ['time' => '12:17:00', 'type' => 'in'],
            ['time' => '18:49:00', 'type' => 'out'],
            ['time' => '18:54:00', 'type' => 'in'],
        ]);

        $this->assertSame('08:04:00', $row['amin']);
        $this->assertSame('12:04:00', $row['amout']);
        $this->assertSame('12:17:00', $row['pmin']);
        $this->assertSame('18:49:00', $row['pmout']);
    }

    public function test_four_minutes_late_is_four_minutes_not_missing_punch_penalty(): void
    {
        $grace = new ReflectionProperty($this->service, 'lateGraceMinutes');
        $grace->setValue($this->service, 0);

        $method = new ReflectionMethod($this->service, 'lateFromIn');

        $this->assertSame(4, $method->invoke($this->service, '08:04:00', '08:00:00'));
        $this->assertSame(240, $method->invoke($this->service, null, '08:00:00'));
    }

    public function test_late_pm_out_is_capped_and_approved_ot_is_kept_separately(): void
    {
        $method = new ReflectionMethod($this->service, 'normalizeRegularAndOtPunches');

        $row = $method->invoke(
            $this->service,
            [
                'amin' => '09:20:00',
                'amout' => '12:00:00',
                'pmin' => '14:00:00',
                'pmout' => '19:00:00',
            ],
            [
                'am_in' => '08:00:00',
                'am_out' => '12:00:00',
                'pm_in' => '13:00:00',
                'pm_out' => '17:00:00',
            ],
            [['17:00:00', '19:00:00']]
        );

        $this->assertSame('17:00:00', $row['pmout']);
        $this->assertSame('17:00:00', $row['otin']);
        $this->assertSame('19:00:00', $row['otout']);
    }

    public function test_single_punch_is_treated_as_a_half_day_without_missing_punch_penalties(): void
    {
        $method = new ReflectionMethod($this->service, 'isSinglePunchHalfDayRow');

        $row = new DtrRec([
            'amin' => '07:56:00',
            'amout' => null,
            'pmin' => null,
            'pmout' => null,
        ]);

        $this->assertTrue($method->invoke($this->service, $row));

        $row->pmout = '17:00:00';
        $this->assertFalse($method->invoke($this->service, $row));
    }

    public function test_missing_pm_out_keeps_pm_half_missing_but_preserves_approved_ot(): void
    {
        $method = new ReflectionMethod($this->service, 'normalizeRegularAndOtPunches');

        $row = $method->invoke(
            $this->service,
            [
                'amin' => '09:20:00',
                'amout' => '12:00:00',
                'pmin' => '14:00:00',
                'pmout' => null,
            ],
            [
                'am_in' => '08:00:00',
                'am_out' => '12:00:00',
                'pm_in' => '13:00:00',
                'pm_out' => '17:00:00',
            ],
            [['17:00:00', '19:00:00']]
        );

        $this->assertNull($row['pmout']);
        $this->assertSame('17:00:00', $row['otin']);
        $this->assertSame('19:00:00', $row['otout']);
    }

    public function test_am_in_only_keeps_regular_day_absent_while_ot_can_still_be_saved(): void
    {
        $method = new ReflectionMethod($this->service, 'normalizeRegularAndOtPunches');

        $row = $method->invoke(
            $this->service,
            [
                'amin' => '09:20:00',
                'amout' => null,
                'pmin' => null,
                'pmout' => null,
            ],
            [
                'am_in' => '08:00:00',
                'am_out' => '12:00:00',
                'pm_in' => '13:00:00',
                'pm_out' => '17:00:00',
            ],
            [['17:00:00', '19:00:00']]
        );

        $this->assertSame('09:20:00', $row['amin']);
        $this->assertNull($row['amout']);
        $this->assertNull($row['pmin']);
        $this->assertNull($row['pmout']);
        $this->assertSame('17:00:00', $row['otin']);
        $this->assertSame('19:00:00', $row['otout']);
    }

    private function classify(array $logs): array
    {
        $method = new ReflectionMethod($this->service, 'classifyPunchesBySchedule');

        return $method->invoke(
            $this->service,
            new Collection($logs),
            [
                'am_in' => '08:00:00',
                'am_out' => '12:00:00',
                'pm_in' => '13:00:00',
                'pm_out' => '17:00:00',
            ]
        );
    }
}
