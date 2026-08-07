<?php

namespace Tests\Unit;

use App\Services\DTR\DtrEvaluationService;
use App\Services\DTR\OvertimeRegularScheduleService;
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
