<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Services\Leave\LeaveCreditBalanceService;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class LeaveCreditBalanceIntegrationTest extends TestCase
{
    private LeaveCreditBalanceService $service;
    private EmployeeModel $employee;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Leave-credit integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createSchema();

        $this->employee = EmployeeModel::query()->create([
            'dtrid' => 7001,
            'ecode' => 'LC-001',
            'fname' => 'Leave',
            'lname' => 'Tester',
        ]);
        $this->service = app(LeaveCreditBalanceService::class);
    }

    public function test_exact_year_is_selected_and_opening_plus_inclusive_accrual_is_calculated(): void
    {
        $this->credit(2025, 99, 99, 9, 9, 1);
        $this->credit(2026, 1, 2, .5, .25, 3);

        $balance = $this->service->calculate($this->employee, 2026, '2026-03-01');

        self::assertTrue($balance['configured']);
        self::assertSame(1, $balance['earned_months']);
        self::assertSame(1.5, $balance['earned_vl']);
        self::assertSame(2.25, $balance['earned_sl']);
    }

    public function test_missing_year_is_unconfigured_without_historical_fallback(): void
    {
        $this->credit(2025, 10, 10, 1, 1, 1);

        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        self::assertFalse($balance['configured']);
        self::assertSame(0.0, $balance['display_available_vl']);
        self::assertStringContainsString('not configured for 2026', $balance['integrity_warnings'][0]);
    }

    public function test_duplicate_employee_year_is_an_integrity_error(): void
    {
        $this->credit(2026, 1, 1, 0, 0, 1);
        $this->credit(2026, 2, 2, 0, 0, 1);

        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        self::assertFalse($balance['configured']);
        self::assertTrue($balance['integrity_error']);
        self::assertStringContainsString('Multiple leave-credit records', $balance['integrity_warnings'][0]);
    }

    public function test_effectivity_month_is_inclusive_and_null_means_january(): void
    {
        $this->credit(2026, 0, 0, 1, 2, null);

        $balance = $this->service->calculate($this->employee, 2026, '2026-03-31');

        self::assertSame(1, $balance['effectivity_month']);
        self::assertNull($balance['stored_effectivity_month']);
        self::assertSame(3, $balance['earned_months']);
        self::assertSame(3.0, $balance['earned_vl']);
        self::assertSame(6.0, $balance['earned_sl']);
    }

    public function test_projected_year_accrual_respects_effectivity(): void
    {
        $this->credit(2026, 1, 2, .5, .25, 3);

        $balance = $this->service->calculate($this->employee, 2026, '2026-03-01');

        self::assertSame(5.0, $balance['projected_year_vl']);
        self::assertSame(2.5, $balance['projected_year_sl']);
        self::assertSame(7.5, $balance['projected_year_total']);
        self::assertSame(10.5, $balance['projected_year_entitlement']);
    }

    public function test_final_leave_consumption_reduces_the_matching_bucket_through_as_of_date(): void
    {
        $this->credit(2026, 10, 10, 0, 0, 1);
        DB::table('leaveconsume')->insert([
            ['leavefile' => 1, 'datefile' => '2026-02-01', 'dateeffect' => '2026-02-10', 'emid' => $this->employee->id, 'vl' => 1.250, 'sl' => 0],
            ['leavefile' => 2, 'datefile' => '2026-03-01', 'dateeffect' => '2026-03-10', 'emid' => $this->employee->id, 'vl' => 0, 'sl' => .500],
            ['leavefile' => 3, 'datefile' => '2026-12-01', 'dateeffect' => '2026-12-10', 'emid' => $this->employee->id, 'vl' => 5, 'sl' => 5],
        ]);

        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        self::assertSame(1.25, $balance['consumed_vl']);
        self::assertSame(.5, $balance['consumed_sl']);
        self::assertSame(8.75, $balance['remaining_vl']);
        self::assertSame(9.5, $balance['remaining_sl']);
    }

    public function test_pending_department_and_hr_requests_reserve_but_disapproved_requests_do_not(): void
    {
        $this->credit(2026, 10, 10, 0, 0, 1);
        $this->leave(['vlnoday' => 1, 'apprec' => 0, 'hrrev' => 0]);
        $this->leave(['slnoday' => 2, 'apprec' => 1, 'hrrev' => 0]);
        $this->leave(['vlnoday' => 4, 'apprec' => 2, 'hrrev' => 0]);
        $this->leave(['slnoday' => 4, 'apprec' => 1, 'hrrev' => 2]);

        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        self::assertSame(1.0, $balance['reserved_vl']);
        self::assertSame(2.0, $balance['reserved_sl']);
        self::assertSame(9.0, $balance['available_vl']);
        self::assertSame(8.0, $balance['available_sl']);
    }

    public function test_edit_excludes_its_own_reservation(): void
    {
        $this->credit(2026, 2, 2, 0, 0, 1);
        $leaveId = $this->leave(['vlnoday' => 1, 'apprec' => 0, 'hrrev' => 0]);

        $normal = $this->service->calculate($this->employee, 2026, '2026-06-01');
        $editing = $this->service->calculate($this->employee, 2026, '2026-06-01', $leaveId);

        self::assertSame(1.0, $normal['available_vl']);
        self::assertSame(2.0, $editing['available_vl']);
    }

    public function test_final_approved_future_leave_is_reserved_until_its_effective_date(): void
    {
        $this->credit(2026, 5, 5, 0, 0, 1);
        $leaveId = $this->leave([
            'vlnoday' => 1,
            'apprec' => 1,
            'hrrev' => 1,
            'dincfdate' => '2026-09-01',
            'dinctdate' => '2026-09-01',
        ]);
        DB::table('leaveconsume')->insert([
            'leavefile' => $leaveId,
            'datefile' => '2026-02-01',
            'dateeffect' => '2026-09-01',
            'emid' => $this->employee->id,
            'vl' => 1,
            'sl' => 0,
        ]);

        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        self::assertSame(0.0, $balance['consumed_vl']);
        self::assertSame(1.0, $balance['reserved_vl']);
        self::assertSame(4.0, $balance['available_vl']);
    }

    public function test_finalized_leaveconsume_is_not_also_counted_as_a_pending_reservation(): void
    {
        $this->credit(2026, 5, 5, 0, 0, 1);
        $leaveId = $this->leave([
            'vlnoday' => 1,
            'apprec' => 1,
            'hrrev' => 0,
            'dincfdate' => '2026-05-01',
            'dinctdate' => '2026-05-01',
        ]);
        DB::table('leaveconsume')->insert([
            'leavefile' => $leaveId,
            'datefile' => '2026-02-01',
            'dateeffect' => '2026-05-01',
            'emid' => $this->employee->id,
            'vl' => 1,
            'sl' => 0,
        ]);

        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        self::assertSame(1.0, $balance['consumed_vl']);
        self::assertSame(0.0, $balance['reserved_vl']);
        self::assertSame(4.0, $balance['available_vl']);
    }

    public function test_late_conversion_type_five_is_included_once_and_type_one_is_excluded(): void
    {
        $this->credit(2026, 10, 10, 0, 0, 1);
        $postId = DB::table('laterecordpost')->insertGetId(['postdate' => '2026-04-01']);
        DB::table('leavecreditrec')->insert([
            ['emdtrid' => $this->employee->dtrid, 'recid' => $postId, 'typerec' => 5, 'vacrec' => .500, 'sickrec' => .250, 'yrlv' => 2026],
            ['emdtrid' => $this->employee->dtrid, 'recid' => $postId, 'typerec' => 5, 'vacrec' => .500, 'sickrec' => .250, 'yrlv' => 2026],
            ['emdtrid' => $this->employee->dtrid, 'recid' => 999, 'typerec' => 1, 'vacrec' => 9, 'sickrec' => 9, 'yrlv' => 2026],
        ]);

        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        self::assertSame(.5, $balance['consumed_vl']);
        self::assertSame(.25, $balance['consumed_sl']);
        self::assertStringContainsString('deduplicated', implode(' ', $balance['integrity_warnings']));
    }

    public function test_server_owned_mapping_accepts_vacation_forced_and_sick_allocations(): void
    {
        $this->credit(2026, 2, 2, 0, 0, 1);
        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        self::assertSame([0.0, .5, .5], $this->service->validateFilingAllocation('Vacation Leave', '.500', '.500', 0, $balance));
        self::assertSame([0.0, .5, .5], $this->service->validateFilingAllocation('Forced Leave', '.500', '.500', 0, $balance));
        self::assertSame([.5, 0.0, .5], $this->service->validateFilingAllocation('Sick Leave', '.500', 0, '.500', $balance));
    }

    public function test_forged_cross_bucket_and_excess_allocations_are_rejected(): void
    {
        $this->credit(2026, 1, 1, 0, 0, 1);
        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        foreach ([
            ['Sick Leave', 1, 1, 0],
            ['Vacation Leave', 1, 0, 1],
            ['Vacation Leave', 2, 2, 0],
            ['Maternity/Paternity', 1, 1, 0],
        ] as [$type, $days, $vl, $sl]) {
            try {
                $this->service->validateFilingAllocation($type, $days, $vl, $sl, $balance);
                self::fail('Expected invalid leave allocation to be rejected.');
            } catch (\DomainException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_non_credit_leave_preserves_days_without_consuming_vl_or_sl(): void
    {
        $balance = $this->service->calculate($this->employee, 2026, '2026-06-01');

        self::assertSame([0.0, 0.0, 1.25], $this->service->validateFilingAllocation(
            'Maternity/Paternity',
            '1.250',
            0,
            0,
            $balance
        ));
    }

    public function test_remaining_leave_value_uses_remaining_not_projected_or_reserved_credit(): void
    {
        $this->credit(2026, 2, 3, 1, 1, 1);
        DB::table('salarygrade')->insert(['id' => 1, 'dayamt' => 100]);
        DB::table('emsalary')->insert(['emid' => $this->employee->id, 'salid' => 1]);
        DB::table('leaveconsume')->insert(['leavefile' => 999, 'datefile' => '2026-01-01', 'dateeffect' => '2026-02-01', 'emid' => $this->employee->id, 'vl' => 1, 'sl' => 0]);
        $this->leave(['slnoday' => 2, 'apprec' => 0, 'hrrev' => 0]);

        $balance = $this->service->calculate($this->employee, 2026, '2026-03-01');

        self::assertSame(10.0, $balance['remaining_vl'] + $balance['remaining_sl']);
        self::assertSame(8.0, $balance['available_vl'] + $balance['available_sl']);
        self::assertSame(1000.0, $balance['remaining_leave_value']);
    }

    public function test_filing_date_as_of_does_not_spend_future_accrual(): void
    {
        $this->credit(2026, 0, 0, 1, 0, 1);

        $september = $this->service->calculate($this->employee, 2026, '2026-09-01');

        self::assertSame(9.0, $september['earned_vl']);
        self::assertSame(9.0, $september['available_vl']);
        self::assertSame(12.0, $september['projected_year_vl']);
    }

    public function test_final_hr_approval_revalidates_and_refuses_an_exhausted_balance(): void
    {
        $this->credit(2026, 1, 0, 0, 0, 1);
        DB::table('leaveconsume')->insert([
            'leavefile' => 999,
            'datefile' => '2026-01-01',
            'dateeffect' => '2026-01-10',
            'emid' => $this->employee->id,
            'vl' => 1,
            'sl' => 0,
        ]);
        $leaveId = $this->leave([
            'modleave' => 1,
            'noworkday' => 1,
            'vlnoday' => 1,
            'leavenoday' => 1,
            'apprec' => 1,
            'hrrev' => 0,
        ]);
        $this->authenticateApprover();

        try {
            app(\App\Http\Controllers\Pages\Transactions\DtrFilling\LeaveController::class)
                ->approve(Request::create('/transaction/leave/approve', 'POST', ['id' => $leaveId]));
            self::fail('Final approval should fail after another request consumes the balance.');
        } catch (ValidationException $exception) {
            self::assertStringContainsString('available balance', $exception->getMessage());
        }

        self::assertSame(0, (int) DB::table('leavefile')->where('id', $leaveId)->value('hrrev'));
        self::assertSame(1, DB::table('leaveconsume')->count());
    }

    public function test_final_hr_approval_preserves_half_day_and_does_not_double_reserve_itself(): void
    {
        $this->credit(2026, .5, 0, 0, 0, 1);
        $leaveId = $this->leave([
            'modleave' => 1,
            'noworkday' => .5,
            'vlnoday' => .5,
            'leavenoday' => .5,
            'apprec' => 1,
            'hrrev' => 0,
        ]);
        $this->authenticateApprover();

        $response = app(\App\Http\Controllers\Pages\Transactions\DtrFilling\LeaveController::class)
            ->approve(Request::create('/transaction/leave/approve', 'POST', ['id' => $leaveId]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, (int) DB::table('leavefile')->where('id', $leaveId)->value('hrrev'));
        self::assertSame('0.500', (string) DB::table('leaveconsume')->where('leavefile', $leaveId)->value('vl'));
        self::assertSame(1, DB::table('leaveconsume')->where('leavefile', $leaveId)->count());
    }

    private function credit(int $year, float $openingVl, float $openingSl, float $monthlyVl, float $monthlySl, ?int $effectivity): void
    {
        DB::table('emleaverec')->insert([
            'emid' => $this->employee->dtrid,
            'yrleave' => $year,
            'remvleave' => $openingVl,
            'remsleave' => $openingSl,
            'vacleave' => $monthlyVl,
            'sickleave' => $monthlySl,
            'montheffect' => $effectivity,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function leave(array $overrides): int
    {
        return (int) DB::table('leavefile')->insertGetId(array_merge([
            'emid' => $this->employee->id,
            'emdtrid' => $this->employee->dtrid,
            'filingdate' => '2026-06-01',
            'dincfdate' => '2026-07-01',
            'dinctdate' => '2026-07-01',
            'vlnoday' => 0,
            'slnoday' => 0,
            'leavenoday' => 0,
            'noworkday' => 0,
            'modleave' => 1,
            'apprec' => 0,
            'hrrev' => 0,
        ], $overrides));
    }

    private function createSchema(): void
    {
        Schema::create('employee', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->unsignedInteger('dtrid')->nullable(),
            $table->string('ecode')->nullable(),
            $table->string('fname')->nullable(),
            $table->string('mname')->nullable(),
            $table->string('lname')->nullable(),
        ]);
        Schema::create('emleaverec', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->unsignedInteger('emid'),
            $table->integer('yrleave'),
            $table->decimal('remvleave', 11, 3)->default(0),
            $table->decimal('remsleave', 11, 3)->default(0),
            $table->decimal('vacleave', 11, 3)->default(0),
            $table->decimal('sickleave', 11, 3)->default(0),
            $table->integer('montheffect')->nullable(),
        ]);
        Schema::create('leavefile', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->unsignedInteger('emid'),
            $table->unsignedInteger('emdtrid')->nullable(),
            $table->date('filingdate')->nullable(),
            $table->date('dincfdate')->nullable(),
            $table->date('dinctdate')->nullable(),
            $table->integer('modleave')->nullable(),
            $table->decimal('noworkday', 11, 3)->default(0),
            $table->decimal('vlnoday', 11, 3)->default(0),
            $table->decimal('slnoday', 11, 3)->default(0),
            $table->decimal('leavenoday', 11, 3)->default(0),
            $table->decimal('appday', 11, 3)->default(0),
            $table->decimal('appwpay', 11, 3)->default(0),
            $table->decimal('appother', 11, 3)->default(0),
            $table->string('appdayname')->nullable(),
            $table->string('apprecname')->nullable(),
            $table->integer('apprec')->nullable(),
            $table->integer('hrrev')->nullable(),
        ]);
        Schema::create('leavehrapp', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->unsignedInteger('leavefile'),
            $table->integer('rem')->nullable(),
            $table->decimal('slapp', 11, 3)->default(0),
            $table->decimal('vlapp', 11, 3)->default(0),
        ]);
        Schema::create('leaveconsume', fn (Blueprint $table) => [
            $table->increments('int'),
            $table->unsignedInteger('leavefile')->nullable(),
            $table->date('datefile')->nullable(),
            $table->date('dateeffect')->nullable(),
            $table->unsignedInteger('emid'),
            $table->decimal('vl', 11, 3)->default(0),
            $table->decimal('sl', 11, 3)->default(0),
        ]);
        Schema::create('laterecordpost', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->date('postdate')->nullable(),
        ]);
        Schema::create('leavecreditrec', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->unsignedInteger('emdtrid'),
            $table->unsignedInteger('recid'),
            $table->integer('typerec'),
            $table->decimal('vacrec', 11, 3)->default(0),
            $table->decimal('sickrec', 11, 3)->default(0),
            $table->integer('yrlv'),
        ]);
        Schema::create('salarygrade', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->decimal('dayamt', 12, 2)->default(0),
        ]);
        Schema::create('emsalary', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->unsignedInteger('emid'),
            $table->unsignedInteger('salid')->nullable(),
            $table->integer('emstat')->default(0),
        ]);
        Schema::create('obtime', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->unsignedInteger('dtremid')->nullable(),
            $table->date('filingdate')->nullable(),
            $table->date('dfdate')->nullable(),
            $table->date('dtdate')->nullable(),
            $table->text('lpurpos')->nullable(),
            $table->integer('typerec')->nullable(),
            $table->decimal('noday', 10, 3)->nullable(),
            $table->decimal('slnoday', 10, 3)->nullable(),
            $table->decimal('vlnoday', 10, 3)->nullable(),
            $table->string('tinam')->nullable(),
            $table->string('toutam')->nullable(),
            $table->string('tinpm')->nullable(),
            $table->string('toutpm')->nullable(),
            $table->integer('klev')->nullable(),
            $table->integer('obtype')->nullable(),
            $table->integer('emreq')->nullable(),
            $table->integer('aplv')->nullable(),
            $table->string('typeofleave')->nullable(),
            $table->date('dateresume')->nullable(),
            $table->integer('superid')->nullable(),
            $table->integer('saplv')->nullable(),
            $table->string('placevisit')->nullable(),
            $table->integer('leavefile')->nullable(),
            $table->integer('leavefileapp')->nullable(),
        ]);
        Schema::create('obtimerec', fn (Blueprint $table) => [
            $table->increments('id'),
            $table->unsignedInteger('emdtrid')->nullable(),
            $table->unsignedInteger('obtimeid')->nullable(),
            $table->integer('typerec')->nullable(),
            $table->date('ddate')->nullable(),
            $table->string('tinam')->nullable(),
            $table->string('toutam')->nullable(),
            $table->string('tinpm')->nullable(),
            $table->string('toutpm')->nullable(),
            $table->integer('obtype')->nullable(),
        ]);
    }

    private function authenticateApprover(): void
    {
        Auth::setUser(new class extends Authenticatable {
            public function can($abilities, $arguments = []): bool
            {
                return true;
            }
        });
    }
}
