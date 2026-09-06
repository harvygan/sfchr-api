<?php

namespace Tests\Unit;

use App\Services\DTR\DtrEvaluationService;
use App\Services\DTR\EmployeeScheduleResolver;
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

        $resolver = new EmployeeScheduleResolver();
        $this->service = new DtrEvaluationService(new OvertimeRegularScheduleService($resolver), $resolver);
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

    public function test_it_preserves_the_final_biometric_out_instead_of_the_scheduled_out(): void
    {
        $row = $this->classify([
            ['time' => '08:30:00', 'type' => 'in'],
            ['time' => '12:00:00', 'type' => 'out'],
            ['time' => '13:00:00', 'type' => 'in'],
            ['time' => '17:00:00', 'type' => 'out'],
            ['time' => '21:00:00', 'type' => 'out'],
        ]);

        $this->assertSame('08:30:00', $row['amin']);
        $this->assertSame('12:00:00', $row['amout']);
        $this->assertSame('13:00:00', $row['pmin']);
        $this->assertSame('21:00:00', $row['pmout']);
    }

    public function test_four_minutes_late_is_four_minutes_not_missing_punch_penalty(): void
    {
        $grace = new ReflectionProperty($this->service, 'lateGraceMinutes');
        $grace->setValue($this->service, 0);

        $method = new ReflectionMethod($this->service, 'lateFromIn');

        $this->assertSame(4, $method->invoke($this->service, '08:04:00', '08:00:00'));
        $this->assertSame(240, $method->invoke($this->service, null, '08:00:00'));
    }

    public function test_late_grace_can_be_shared_across_time_ins_for_the_period(): void
    {
        (new ReflectionProperty($this->service, 'lateGraceMinutes'))->setValue($this->service, 30);
        (new ReflectionProperty($this->service, 'lateGracePerPunch'))->setValue($this->service, false);
        (new ReflectionProperty($this->service, 'lateGraceUsedMinutes'))->setValue($this->service, 0);
        $method = new ReflectionMethod($this->service, 'lateFromIn');

        $this->assertSame(0, $method->invoke($this->service, '08:20:00', '08:00:00'));
        $this->assertSame(10, $method->invoke($this->service, '08:20:00', '08:00:00'));
    }

    public function test_early_departures_are_counted_from_the_effective_schedule(): void
    {
        $method = new ReflectionMethod($this->service, 'lateFromOut');

        $this->assertSame(5, $method->invoke($this->service, '11:55:00', '12:00:00'));
        $this->assertSame(15, $method->invoke($this->service, '16:45:00', '17:00:00'));
        $this->assertSame(0, $method->invoke($this->service, '17:00:00', '17:00:00'));
        $this->assertSame(0, $method->invoke($this->service, '17:05:00', '17:00:00'));
    }

    public function test_undertime_grace_is_a_threshold_and_keeps_the_full_excess_departure(): void
    {
        $grace = new ReflectionProperty($this->service, 'undertimeGraceMinutes');
        $grace->setValue($this->service, 3);
        $method = new ReflectionMethod($this->service, 'lateFromOut');

        $this->assertSame(0, $method->invoke($this->service, '16:57:00', '17:00:00'));
        $this->assertSame(0, $method->invoke($this->service, '16:47:00', '16:50:00'));
        $this->assertSame(4, $method->invoke($this->service, '16:46:00', '16:50:00'));
    }

    public function test_undertime_grace_can_be_shared_across_time_outs_for_the_period(): void
    {
        (new ReflectionProperty($this->service, 'undertimeGraceMinutes'))->setValue($this->service, 3);
        (new ReflectionProperty($this->service, 'undertimeGracePerPunch'))->setValue($this->service, false);
        (new ReflectionProperty($this->service, 'undertimeGraceUsedMinutes'))->setValue($this->service, 0);
        $method = new ReflectionMethod($this->service, 'lateFromOut');

        $this->assertSame(0, $method->invoke($this->service, '16:48:00', '16:50:00'));
        $this->assertSame(4, $method->invoke($this->service, '16:46:00', '16:50:00'));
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

    public function test_actual_pm_out_is_preserved_when_there_is_no_processed_ot_window(): void
    {
        $method = new ReflectionMethod($this->service, 'normalizeRegularAndOtPunches');

        $row = $method->invoke(
            $this->service,
            [
                'amin' => '08:00:00',
                'amout' => '12:00:00',
                'pmin' => '13:00:00',
                'pmout' => '20:00:00',
            ],
            [
                'am_in' => '08:00:00',
                'am_out' => '12:00:00',
                'pm_in' => '13:00:00',
                'pm_out' => '17:00:00',
            ],
            []
        );

        $this->assertSame('20:00:00', $row['pmout']);
        $this->assertNull($row['otin']);
        $this->assertNull($row['otout']);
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

    public function test_complete_final_dtr_ot_pair_owns_the_adjusted_duration(): void
    {
        $method = new ReflectionMethod($this->service, 'finalDtrOtMinutes');

        $sixHours = new DtrRec([
            'otin' => '13:00:00',
            'otout' => '19:00:00',
        ]);
        $fourHours = new DtrRec([
            'otin' => '17:00:00',
            'otout' => '21:00:00',
        ]);

        $this->assertSame(360, $method->invoke($this->service, $sixHours));
        $this->assertSame(240, $method->invoke($this->service, $fourHours));
    }

    public function test_incomplete_final_dtr_ot_pair_falls_back_to_approved_evaluation(): void
    {
        $method = new ReflectionMethod($this->service, 'finalDtrOtMinutes');

        $this->assertNull($method->invoke($this->service, new DtrRec([
            'otin' => '18:00:00',
            'otout' => null,
        ])));
    }

    public function test_overnight_punches_keep_calendar_order_across_midnight(): void
    {
        $method = new ReflectionMethod($this->service, 'classifyPunchesBySchedule');
        $row = $method->invoke($this->service, new Collection([
            ['time' => '22:00:00', 'occurred_at' => '2026-09-02 22:00:00'],
            ['time' => '06:00:00', 'occurred_at' => '2026-09-03 06:00:00'],
        ]), [
            'am_in' => null,
            'am_out' => null,
            'pm_in' => '22:00:00',
            'pm_out' => '06:00:00',
            'is_overnight' => true,
            'is_rest_day' => false,
        ]);

        $this->assertSame('22:00:00', $row['pmin']);
        $this->assertSame('06:00:00', $row['pmout']);
    }

    public function test_rest_day_punches_are_recorded_but_not_turned_into_ot_by_classification(): void
    {
        $method = new ReflectionMethod($this->service, 'classifyPunchesBySchedule');
        $row = $method->invoke($this->service, new Collection([
            ['time' => '08:00:00', 'type' => 'in'],
            ['time' => '10:00:00', 'type' => 'out'],
        ]), [
            'am_in' => null,
            'am_out' => null,
            'pm_in' => null,
            'pm_out' => null,
            'is_overnight' => false,
            'is_rest_day' => true,
        ]);

        $this->assertSame('08:00:00', $row['amin']);
        $this->assertSame('10:00:00', $row['amout']);
        $this->assertNull($row['pmout']);
        $this->assertArrayNotHasKey('otin', $row);
    }

    public function test_afternoon_only_rest_day_punches_use_pm_columns(): void
    {
        $method = new ReflectionMethod($this->service, 'classifyPunchesBySchedule');
        $row = $method->invoke($this->service, new Collection([
            ['time' => '13:15:00', 'type' => 'in'],
            ['time' => '17:00:00', 'type' => 'out'],
        ]), [
            'am_in' => null,
            'am_out' => null,
            'pm_in' => null,
            'pm_out' => null,
            'is_overnight' => false,
            'is_rest_day' => true,
        ]);

        $this->assertNull($row['amin']);
        $this->assertNull($row['amout']);
        $this->assertSame('13:15:00', $row['pmin']);
        $this->assertSame('17:00:00', $row['pmout']);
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
