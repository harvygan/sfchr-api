<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use App\Models\DtrRec;
use App\Models\EmployeeModel;
use App\Services\DTR\DtrEvaluationService;
use App\Services\Payroll\NightDifferentialCalculator;
use App\Services\Payroll\PayrollDeductionCapacityService;
use App\Services\Payroll\PayrollSalaryGenerationService;
use App\ValueObjects\Payroll\PayrollDeductionCapacityInput;
use App\ValueObjects\Payroll\ProtectedDeductionCandidate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class DtrAttendancePayrollIntegrationTest extends TestCase
{
    private EmployeeModel $employee;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('DTR payroll integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createSchema();

        $employeeId = DB::table('employee')->insertGetId([
            'dtrid' => 9001,
            'employee_type' => 'regular',
            'emrem' => 1,
            'branch' => 1,
            'work_category' => 'non_office',
        ]);
        $this->employee = EmployeeModel::query()->findOrFail($employeeId);
    }

    public function test_final_evaluation_payload_scores_only_complete_attendance_pairs(): void
    {
        $single = $this->evaluationPayload(new DtrRec(['amin' => '07:56:00']));
        self::assertSame([0, 0, 0, 0], $this->penalties($single));

        $completeAm = $this->evaluationPayload(new DtrRec([
            'amin' => '08:00:00', 'amout' => '12:00:00',
        ]));
        self::assertSame([0, 0, 0, 0], $this->penalties($completeAm));

        $completePm = $this->evaluationPayload(new DtrRec([
            'pmin' => '13:00:00', 'pmout' => '17:00:00',
        ]));
        self::assertSame([0, 0, 0, 0], $this->penalties($completePm));

        $continuousIncomplete = $this->evaluationPayload(new DtrRec([
            'amin' => '08:00:00', 'pmout' => '16:30:00',
        ]));
        self::assertSame([0, 0, 0, 0], $this->penalties($continuousIncomplete));

        $lateAndUndertime = $this->evaluationPayload(new DtrRec([
            'amin' => '08:30:00', 'amout' => '11:30:00',
        ]));
        self::assertSame([30, 30, 0, 0], $this->penalties($lateAndUndertime));
    }

    public function test_complete_pairs_drive_days_present_and_salary_basis_correctly(): void
    {
        $this->recordAttendance('2026-08-10', '08:00:00', '12:00:00', null, null);
        $this->recordAttendance('2026-08-11', null, null, '13:00:00', '17:00:00');
        $this->recordAttendance('2026-08-12', '07:56:00', null, null, null);
        $this->recordAttendance('2026-08-13', '08:00:00', null, null, '17:00:00');

        self::assertSame(1.0, $this->daysPresent('2026-08-10', '2026-08-13'));

        $attendanceSalary = $this->basicSalary(
            (object) ['id' => $this->employee->id, 'dtrid' => 9001, 'employee_type' => 'regular', 'emstat' => 0],
            (object) ['dayamt' => 1200, 'sgamount' => 24000, 'sghalf' => 12000],
            '2026-08-10',
            '2026-08-13'
        );
        self::assertSame(1200.0, $attendanceSalary);

        $fixedSalary = $this->basicSalary(
            (object) ['id' => $this->employee->id, 'dtrid' => 9001, 'employee_type' => 'key_personnel', 'emstat' => 0],
            (object) ['dayamt' => 1200, 'sgamount' => 24000, 'sghalf' => 12000],
            '2026-08-10',
            '2026-08-13'
        );
        self::assertSame(12000.0, $fixedSalary);
    }

    public function test_per_day_benefit_uses_only_complete_attendance_pairs(): void
    {
        $this->recordAttendance('2026-08-10', '08:00:00', '12:00:00', null, null);
        $this->recordAttendance('2026-08-11', '07:56:00', null, null, null);

        $benefitId = DB::table('benefit')->insertGetId([
            'computation_type' => 'per_day_present',
            'per_day_half_day_mode' => 'half',
            'tax' => 0,
            'ssscon' => 0,
        ]);
        DB::table('embenefit')->insert(['emid' => $this->employee->id, 'benefitid' => $benefitId, 'amt' => 200]);
        DB::table('benesched')->insert(['beneid' => $benefitId, 'schedtype' => 1, 'benshare' => 100]);

        $method = new ReflectionMethod(PayrollSalaryGenerationService::class, 'scheduledBenefits');
        $rows = $method->invoke(
            app(PayrollSalaryGenerationService::class),
            $this->employee->id,
            9001,
            1,
            '2026-08-10',
            '2026-08-11'
        );

        self::assertCount(1, $rows);
        self::assertSame(100.0, (float) $rows->first()->amount);
    }

    public function test_valid_overnight_pair_counts_as_worked_and_night_differential_is_gross_earning(): void
    {
        $this->recordAttendance('2026-08-10', null, null, '22:00:00', '06:00:00');

        self::assertSame(1.0, $this->daysPresent('2026-08-10', '2026-08-10'));

        $calculator = app(NightDifferentialCalculator::class);
        self::assertSame(7.0, $calculator->hoursForEmployee($this->employee, '2026-08-10', '2026-08-10'));
        self::assertSame(70.0, $calculator->amountForEmployee($this->employee, 800, '2026-08-10', '2026-08-10'));

        $payrollSource = file_get_contents(app_path('Services/Payroll/PayrollSalaryGenerationService.php'));
        self::assertIsString($payrollSource);
        self::assertStringContainsString('addReleaseRow($releaseRows, 3, $nightDifferentialBenefitId, $nightDifferential', $payrollSource);
    }

    public function test_attendance_salary_changes_protected_capacity_without_bypassing_the_floor(): void
    {
        $this->recordAttendance('2026-08-10', '08:00:00', '12:00:00', null, null);
        $grossCents = (int) round($this->daysPresent('2026-08-10', '2026-08-10') * 1200 * 100);
        self::assertSame(60000, $grossCents);

        $candidate = new ProtectedDeductionCandidate(
            key: 'ca:attendance',
            type: ProtectedDeductionCandidate::TYPE_CASH_ADVANCE,
            sourceReference: 1,
            sequence: 1,
            currentDueCents: 10000,
        );
        $capacity = app(PayrollDeductionCapacityService::class)->evaluate(new PayrollDeductionCapacityInput(
            netBeforeProtectedCents: $grossCents,
            minimumTakeHomeCents: 50000,
            candidates: [$candidate],
        ));
        self::assertSame('deducted', $capacity->decisions[0]->status);
        self::assertSame(50000, $capacity->finalTakeHomeCents());

        DB::table('evaltime')->delete();
        DB::table('dtrrec')->delete();
        $this->recordAttendance('2026-08-10', '07:56:00', null, null, null);
        $incompleteGrossCents = (int) round($this->daysPresent('2026-08-10', '2026-08-10') * 1200 * 100);
        self::assertSame(0, $incompleteGrossCents);

        $blocked = app(PayrollDeductionCapacityService::class)->evaluate(new PayrollDeductionCapacityInput(
            netBeforeProtectedCents: $incompleteGrossCents,
            minimumTakeHomeCents: 50000,
            candidates: [$candidate],
        ));
        self::assertSame('deferred_minimum_take_home', $blocked->decisions[0]->status);
        self::assertSame(0, $blocked->finalTakeHomeCents());
    }

    private function evaluationPayload(DtrRec $row): array
    {
        $method = new ReflectionMethod(DtrEvaluationService::class, 'buildEvalPayload');

        return $method->invoke(
            app(DtrEvaluationService::class),
            $this->employee,
            '2026-08-10',
            $row,
            [
                'am_in' => '08:00:00',
                'am_out' => '12:00:00',
                'pm_in' => '13:00:00',
                'pm_out' => '17:00:00',
                'source' => 'regular',
            ],
            null
        );
    }

    private function penalties(array $payload): array
    {
        return [
            $payload['nlateam'],
            $payload['nlateoutam'],
            $payload['nlatepm'],
            $payload['nlateoutpm'],
        ];
    }

    private function recordAttendance(
        string $date,
        ?string $amIn,
        ?string $amOut,
        ?string $pmIn,
        ?string $pmOut
    ): void {
        DB::table('dtrrec')->insert([
            'emid' => 9001,
            'dtrdate' => $date,
            'amin' => $amIn,
            'amout' => $amOut,
            'pmin' => $pmIn,
            'pmout' => $pmOut,
        ]);
        DB::table('evaltime')->insert([
            'emdtrid' => 9001,
            'ddate' => $date,
            'nlateam' => 0,
            'nlateoutam' => 0,
            'nlatepm' => 0,
            'nlateoutpm' => 0,
            'otime' => 0,
            'nday' => date('D', strtotime($date)),
        ]);
    }

    private function daysPresent(string $from, string $to): float
    {
        $method = new ReflectionMethod(PayrollSalaryGenerationService::class, 'daysPresent');

        return $method->invoke(app(PayrollSalaryGenerationService::class), 9001, $from, $to, 'half');
    }

    private function basicSalary(object $employee, object $salaryGrade, string $from, string $to): float
    {
        $method = new ReflectionMethod(PayrollSalaryGenerationService::class, 'computeBasicSalary');

        return $method->invoke(app(PayrollSalaryGenerationService::class), $employee, $salaryGrade, $from, $to, 1, 'cutoff');
    }

    private function createSchema(): void
    {
        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('dtrid')->nullable();
            $table->string('employee_type')->nullable();
            $table->integer('emrem')->default(1);
            $table->integer('branch')->nullable();
            $table->string('work_category')->default('office');
        });
        Schema::create('dtrrec', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->date('dtrdate');
            foreach (['amin', 'amout', 'pmin', 'pmout', 'otin', 'otout'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('evaltime', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emdtrid');
            $table->date('ddate');
            foreach (['nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm', 'otime'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->string('nday')->nullable();
        });
        Schema::create('ovtimerec', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('dtremid')->nullable();
            $table->integer('otreq')->nullable();
            $table->date('ddate')->nullable();
            foreach (['inam', 'outam', 'inpm', 'outpm'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('ovtimereq', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emdtrid')->nullable();
            foreach (['appnoted', 'apphead', 'appreq', 'delclaim'] as $column) {
                $table->integer($column)->nullable();
            }
            $table->date('dincfdate')->nullable();
            $table->date('dinctdate')->nullable();
            foreach (['approved_payable_start_at', 'approved_payable_end_at', 'ot_start_at', 'ot_end_at'] as $column) {
                $table->dateTime($column)->nullable();
            }
        });
        Schema::create('ovtimereq_segments', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('ovtimereq_id');
            $table->dateTime('ot_start_at');
            $table->dateTime('ot_end_at');
        });
        Schema::create('attendance_settings', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('setting_key')->unique();
            $table->string('setting_value')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('benefit', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('computation_type')->default('fixed');
            $table->string('per_day_half_day_mode')->default('half');
            $table->integer('tax')->default(0);
            $table->integer('ssscon')->default(0);
        });
        Schema::create('embenefit', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->integer('benefitid');
            $table->decimal('amt', 12, 2)->default(0);
        });
        Schema::create('benesched', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('beneid');
            $table->integer('schedtype');
            $table->decimal('benshare', 12, 2)->default(0);
        });
    }
}
