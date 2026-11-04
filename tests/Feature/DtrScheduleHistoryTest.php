<?php

namespace Tests\Feature;

use App\Http\Controllers\Pages\Transactions\Employee\DtrScheduleController;
use App\Models\EmSched;
use App\Services\DTR\DtrEvaluationService;
use App\Services\System\ActivityLogger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class DtrScheduleHistoryTest extends TestCase
{
    private ActivityLogger $logger;

    protected function setUp(): void
    {
        parent::setUp();
        // Use an isolated connection: this suite never migrates or clears the application database.
        config(['database.default' => 'schedule_history_test', 'database.connections.schedule_history_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('employee', function (Blueprint $table) {
            $table->increments('id');
            $table->string('dtrid');
            foreach (['ecode', 'fname', 'lname', 'mname'] as $field) $table->string($field)->nullable();
        });
        Schema::create('emsched', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('emid');
            $table->integer('sday');
            foreach (['sinam', 'soutam', 'sinpm', 'soutpm', 'sinot', 'soutot'] as $field) $table->string($field)->nullable();
            $table->date('effective_date')->nullable();
            $table->date('end_date')->nullable();
            $table->unsignedBigInteger('override_priority')->default(0);
        });
        DB::table('employee')->insert([
            ['id' => 1, 'dtrid' => '7001', 'fname' => 'Dante', 'lname' => 'Abalos'],
            ['id' => 2, 'dtrid' => '7002', 'fname' => 'Other', 'lname' => 'Employee'],
        ]);
        $this->logger = Mockery::mock(ActivityLogger::class);
        $this->logger->shouldReceive('write')->andReturnNull();
        $this->app->instance(ActivityLogger::class, $this->logger);
        $this->withoutMiddleware();
        Route::get('/_schedule/current', [DtrScheduleController::class, 'getSchedule']);
        Route::get('/_schedule/history', [DtrScheduleController::class, 'history']);
        Route::post('/_schedule/history', [DtrScheduleController::class, 'updateHistory']);
        Route::post('/_schedule/new', [DtrScheduleController::class, 'saveSchedule']);
    }

    public function test_opening_schedule_does_not_create_undated_history(): void
    {
        $row = $this->row('2026-10-01');
        $this->getJson('/_schedule/current?employee_id=1')->assertOk()->assertJsonCount(7, 'data');
        self::assertSame(1, EmSched::count());
        self::assertSame($row->id, EmSched::first()->id);
        $this->getJson('/_schedule/history?employee_id=1&on_date=2026-09-28')
            ->assertOk()->assertJsonPath('data.resolved.is_rest_day', true);
    }

    public function test_date_lookup_uses_previous_temporary_and_future_versions_correctly(): void
    {
        $this->row(null, null, '08:00');
        $this->row('2026-10-05', '2026-10-11', '07:30');
        $this->row('2026-10-19', null, '09:00');
        foreach (['2026-09-28' => '08:00:00', '2026-10-05' => '07:30:00', '2026-10-12' => '08:00:00', '2026-10-19' => '09:00:00'] as $date => $time) {
            $this->getJson('/_schedule/history?employee_id=1&on_date=' . $date)
                ->assertOk()->assertJsonCount(3, 'data.versions')->assertJsonPath('data.resolved.am_in', $time);
        }
    }

    public function test_month_filter_shows_only_applicable_weekly_periods_and_resumes_previous_rules(): void
    {
        $this->row(null, null, '08:00');
        $previous = $this->row('2026-09-28', null, '07:30');
        $temporary = $this->row('2026-10-09', '2026-10-15', '09:00');
        $this->row('2026-11-01', null, '10:00');
        $data = $this->getJson('/_schedule/history?employee_id=1&month=10&year=2026')->assertOk()
            ->assertJsonPath('data.month_label', 'October 2026')->assertJsonCount(2, 'data.versions')
            ->assertJsonCount(3, 'data.periods')->json('data');
        self::assertSame(['2026-10-01', '2026-10-09', '2026-10-16'], array_column($data['periods'], 'from'));
        self::assertSame(['2026-10-08', '2026-10-15', '2026-10-31'], array_column($data['periods'], 'to'));
        self::assertSame(['07:30', '09:00', '07:30'], array_map(fn ($period) => collect($period['rows'])->firstWhere('sday', 1)['sinam'], $data['periods']));
        self::assertEqualsCanonicalizing([$previous->id, $temporary->id], collect($data['versions'])->flatMap(fn ($version) => collect($version['rows'])->pluck('id'))->all());
        self::assertSame($data['periods'][0]['version_revisions'], $data['periods'][2]['version_revisions']);
    }

    public function test_month_filter_requires_valid_month_and_year_and_keeps_years_separate(): void
    {
        $this->row('2026-10-01');
        $this->getJson('/_schedule/history?employee_id=1&month=10')->assertUnprocessable();
        $this->getJson('/_schedule/history?employee_id=1&month=13&year=2026')->assertUnprocessable();
        $this->getJson('/_schedule/history?employee_id=1&month=10&year=2025')->assertOk()
            ->assertJsonCount(0, 'data.versions')->assertJsonPath('data.periods.0.from', '2025-10-01')
            ->assertJsonPath('data.periods.0.to', '2025-10-31')->assertJsonPath('data.periods.0.rows.0.has_schedule', false);
    }

    public function test_month_dates_match_calendar_weekdays_and_select_that_weekdays_hours(): void
    {
        foreach (range(1, 7) as $weekday) {
            $this->row('2026-09-01', null, '07:0' . $weekday, $weekday);
        }
        $periods = $this->getJson('/_schedule/history?employee_id=1&month=10&year=2026')
            ->assertOk()->json('data.periods');
        $days = collect($periods)->flatMap(fn ($period) => $period['rows'])->values();
        self::assertCount(31, $days);
        self::assertCount(31, $days->unique('date'));
        self::assertSame('2026-10-01', $days[0]['date']);
        self::assertSame(4, $days[0]['sday']);
        self::assertSame('07:04', $days[0]['sinam']);
        self::assertSame(1, $days->firstWhere('date', '2026-10-05')['sday']);
        self::assertSame('07:01', $days->firstWhere('date', '2026-10-05')['sinam']);
        self::assertSame('2026-10-31', $days[30]['date']);
        self::assertSame(6, $days[30]['sday']);
        self::assertSame('07:06', $days[30]['sinam']);
    }

    public function test_newly_saved_range_overrides_existing_later_start_and_preserves_outside_dates(): void
    {
        foreach (range(1, 7) as $weekday) {
            $this->row('2026-09-25', null, '07:30', $weekday);
            $this->row('2026-10-09', null, '09:00', $weekday);
        }
        $draft = $this->getJson('/_schedule/current?employee_id=1')->assertOk()->json('data');
        foreach ($draft as &$row) $row['sinam'] = '08:30';
        unset($row);
        $this->postJson('/_schedule/new', ['employee_id' => 1, 'effective_date' => '2026-10-05', 'end_date' => '2026-10-11', 'rows' => $draft])->assertOk();
        $periods = $this->getJson('/_schedule/history?employee_id=1&month=10&year=2026')->assertOk()->json('data.periods');
        self::assertSame(['2026-10-01', '2026-10-05', '2026-10-12'], array_column($periods, 'from'));
        self::assertSame(['2026-10-04', '2026-10-11', '2026-10-31'], array_column($periods, 'to'));
        foreach ($periods[1]['rows'] as $row) self::assertSame('08:30', $row['sinam']);
        self::assertSame('07:30', $periods[0]['rows'][0]['sinam']);
        self::assertSame('09:00', $periods[2]['rows'][0]['sinam']);
        $this->getJson('/_schedule/history?employee_id=1&on_date=2026-10-10')->assertOk()->assertJsonPath('data.resolved.am_in', '08:30:00');
        self::assertSame(21, EmSched::count());
    }

    public function test_dtr_monitoring_adjustments_and_payroll_read_the_same_override(): void
    {
        foreach (['2026-09-01', '2026-10-09'] as $date) {
            $this->row($date, null, '08:00', 5)->update(['sinam' => null, 'soutam' => null, 'sinpm' => null, 'soutpm' => null]);
        }
        $this->row('2026-10-05', '2026-10-11', '08:30', 5)->update(['override_priority' => 1]);
        $invoke = function (string $class, string $method, array $arguments) {
            $instance = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            return (new \ReflectionMethod($class, $method))->invokeArgs($instance, $arguments);
        };
        $record = $invoke(\App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrRecordController::class, 'resolveEmployeeScheduleRow', [1, '2026-10-09']);
        $monitor = $invoke(\App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrMonitoringController::class, 'scheduleForDate', [1, '2026-10-09']);
        self::assertSame('08:30', $record['sinam']);
        self::assertSame('08:30:00', $monitor['am_in']);
        self::assertSame(1.0, $invoke(\App\Services\Payroll\PayrollSalaryGenerationService::class, 'scheduledPaidDays', [1, '2026-10-09', '2026-10-09']));
        self::assertSame(0.0, $invoke(\App\Services\Payroll\PayrollSalaryGenerationService::class, 'scheduledPaidDays', [1, '2026-10-16', '2026-10-16']));
        $employee = \App\Models\EmployeeModel::findOrFail(1);
        self::assertFalse($invoke(\App\Services\Payroll\OvertimeComputationService::class, 'isRestDay', [$employee, '2026-10-09']));
        self::assertTrue($invoke(\App\Services\Payroll\OvertimeComputationService::class, 'isRestDay', [$employee, '2026-10-16']));
    }

    public function test_edit_corrects_only_selected_version_and_reevaluates_old_and_new_dates(): void
    {
        $baseline = $this->row(null);
        $version = $this->row('2026-10-05', '2026-10-11');
        $later = $this->row('2026-10-12', null, '09:00');
        Schema::create('dtrrec', function (Blueprint $table) {
            $table->increments('id'); $table->string('emid'); $table->date('dtrdate');
        });
        Schema::create('evaltime', fn (Blueprint $table) => $table->increments('id'));
        foreach (['2026-10-05', '2026-10-07', '2026-10-11', '2026-10-12'] as $date) {
            DB::table('dtrrec')->insert(['emid' => '7001', 'dtrdate' => $date]);
        }
        $evaluator = Mockery::mock(DtrEvaluationService::class);
        foreach (['2026-10-05', '2026-10-07', '2026-10-11'] as $date) {
            $evaluator->shouldReceive('reevaluateStoredDay')->once()->with('7001', $date);
        }
        $this->app->instance(DtrEvaluationService::class, $evaluator);
        $payload = $this->payload($version);
        $payload['effective_date'] = '2026-10-06';
        $payload['end_date'] = '2026-10-09';
        $payload['rows'][0]['sinam'] = '07:30';
        $this->postJson('/_schedule/history', $payload)->assertOk();
        self::assertSame(3, EmSched::count());
        self::assertSame('07:30', $version->fresh()->sinam);
        self::assertNull($baseline->fresh()->effective_date);
        self::assertSame('09:00', $later->fresh()->sinam);
        $this->logger->shouldHaveReceived('write')->withArgs(fn ($module, $action, $activity, $employee) =>
            $employee === 1 && str_contains($activity, 'Correct effective dates') && str_contains($activity, 'before') && str_contains($activity, 'after'));
    }

    public function test_date_lookup_reports_active_monthly_override_instead_of_weekly_hours(): void
    {
        $this->row(null);
        Schema::create('schedspecial', function (Blueprint $table) {
            $table->increments('id'); $table->string('emid'); $table->integer('lmnth'); $table->integer('lyr');
            $table->boolean('is_active'); $table->dateTime('initialized_from_weekly_at')->nullable();
        });
        Schema::create('schedspecialdet', function (Blueprint $table) {
            $table->increments('id'); $table->integer('schedspec'); $table->date('specdate');
            $table->string('day_type'); $table->boolean('is_overnight')->default(false);
            foreach (['amintime', 'amouttime', 'pmintime', 'pmouttime'] as $field) $table->string($field)->nullable();
        });
        DB::table('schedspecial')->insert(['id' => 1, 'emid' => '7001', 'lmnth' => 10, 'lyr' => 2026, 'is_active' => true]);
        DB::table('schedspecialdet')->insert(['schedspec' => 1, 'specdate' => '2026-10-05', 'day_type' => 'work', 'amintime' => '10:00', 'amouttime' => '14:00']);
        $this->getJson('/_schedule/history?employee_id=1&on_date=2026-10-05')->assertOk()
            ->assertJsonPath('data.resolved.source', 'monthly')->assertJsonPath('data.resolved.am_in', '10:00:00');
        DB::table('schedspecial')->update(['is_active' => false]);
        $this->getJson('/_schedule/history?employee_id=1&on_date=2026-10-05')->assertOk()
            ->assertJsonPath('data.resolved.source', 'weekly')->assertJsonPath('data.resolved.am_in', '08:00:00');
    }

    public function test_stale_revision_and_foreign_employee_rows_cannot_be_saved(): void
    {
        $version = $this->row('2026-10-05');
        $payload = $this->payload($version);
        $version->update(['sinam' => '09:00']);
        $this->postJson('/_schedule/history', $payload)->assertStatus(409);
        self::assertSame('09:00', $version->fresh()->sinam);
        $payload = $this->payload($version);
        $payload['employee_id'] = 2;
        $this->postJson('/_schedule/history', $payload)->assertStatus(422);
        self::assertSame(1, EmSched::count());
    }

    public function test_history_cannot_be_partially_replaced_or_moved_onto_another_version(): void
    {
        $version = $this->row('2026-10-05');
        $this->row('2026-10-05', null, '08:00', 2);
        $later = $this->row('2026-10-12');
        $payload = $this->payload($version);
        array_pop($payload['rows']);
        $this->postJson('/_schedule/history', $payload)->assertStatus(409);
        $payload = $this->payload($version);
        $payload['effective_date'] = $later->effective_date;
        $this->postJson('/_schedule/history', $payload)->assertUnprocessable();
        self::assertSame('2026-10-05', $version->fresh()->effective_date);
    }

    public function test_new_versions_preserve_history_and_reject_same_date_overwrite(): void
    {
        $old = $this->row('2026-10-05');
        $payload = $this->payload($old);
        $payload['rows'][0]['sday'] = 1;
        $payload['effective_date'] = '2026-10-12';
        $payload['rows'][0]['sinam'] = '07:30';
        $this->postJson('/_schedule/new', $payload)->assertOk();
        self::assertSame('08:00', $old->fresh()->sinam);
        $this->postJson('/_schedule/new', $payload)->assertUnprocessable();
        self::assertSame(2, EmSched::count());
    }

    public function test_a_new_employee_can_save_the_unsaved_draft_without_creating_a_legacy_fallback(): void
    {
        $rows = $this->getJson('/_schedule/current?employee_id=1')->assertOk()->json('data');
        self::assertSame(0, EmSched::count());
        $this->postJson('/_schedule/new', ['employee_id' => 1, 'effective_date' => '2026-10-05', 'rows' => $rows])->assertOk();
        self::assertSame(7, EmSched::count());
        self::assertSame(0, EmSched::whereNull('effective_date')->count());
    }

    public function test_blank_session_and_legacy_start_are_supported_but_partial_session_is_rejected(): void
    {
        $legacy = $this->row(null);
        $payload = $this->payload($legacy);
        $payload['end_date'] = '2026-10-11';
        $payload['rows'][0]['sinpm'] = null;
        $this->postJson('/_schedule/history', $payload)->assertUnprocessable();
        $payload['rows'][0]['soutpm'] = null;
        $this->postJson('/_schedule/history', $payload)->assertOk();
        self::assertNull($legacy->fresh()->sinpm);
        self::assertSame('2026-10-11', $legacy->fresh()->end_date);
    }

    private function row(?string $from, ?string $to = null, string $start = '08:00', int $weekday = 1): EmSched
    {
        return EmSched::create(['emid' => 1, 'sday' => $weekday, 'sinam' => $start, 'soutam' => '12:00',
            'sinpm' => '13:00', 'soutpm' => '17:00', 'effective_date' => $from, 'end_date' => $to]);
    }

    private function payload(EmSched $row): array
    {
        $versions = $this->getJson('/_schedule/history?employee_id=1&on_date=2026-10-05')->assertOk()->json('data.versions');
        $version = collect($versions)->first(fn ($version) => collect($version['rows'])->contains('id', $row->id));
        return ['employee_id' => 1, 'revision' => $version['revision'], 'reason' => 'Correct effective dates',
            'effective_date' => $version['effective_date'], 'end_date' => $version['end_date'], 'rows' => $version['rows']];
    }
}
