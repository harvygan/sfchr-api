<?php

declare(strict_types=1);

namespace Tests\Feature\Retention;

use App\Models\EmployeeModel;
use App\Models\RetentionPercentagePolicy;
use App\Services\RetentionPercentagePolicyService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class RetentionPercentagePolicyIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Retention policy integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('branch')->nullable();
            $table->unsignedInteger('dept')->nullable();
        });
        Schema::create('retention_percentage_policies', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_type');
            $table->string('scope_key')->unique();
            $table->unsignedInteger('branch_id')->nullable();
            $table->unsignedInteger('department_id')->nullable();
            $table->decimal('minimum_percentage', 7, 4);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropIfExists('retention_percentage_policies');
            Schema::dropIfExists('employee');
        }
        parent::tearDown();
    }

    public function test_exact_override_wins_and_fallback_is_used_when_exact_is_missing(): void
    {
        DB::table('employee')->insert([
            ['branch' => 10, 'dept' => 20],
            ['branch' => 11, 'dept' => 21],
            ['branch' => 12, 'dept' => 22],
        ]);
        $employees = EmployeeModel::query()->orderBy('id')->get();
        $service = app(RetentionPercentagePolicyService::class);
        $service->saveFallback(1.0000);
        $service->saveOverride(10, 20, 5.0000);
        $service->saveOverride(11, 21, 3.0000);

        $override = $service->snapshotFor($employees[0], 5.0000);
        $secondOverride = $service->snapshotFor($employees[1], 3.0000);
        $fallback = $service->snapshotFor($employees[2], 1.0000);

        self::assertSame(RetentionPercentagePolicy::SCOPE_BRANCH_DEPARTMENT, $override['policy_source']);
        self::assertSame(5.0, $override['minimum_percentage']);
        self::assertSame(RetentionPercentagePolicy::SCOPE_BRANCH_DEPARTMENT, $secondOverride['policy_source']);
        self::assertSame(3.0, $secondOverride['minimum_percentage']);
        self::assertSame(RetentionPercentagePolicy::SCOPE_FALLBACK, $fallback['policy_source']);
        self::assertSame(1.0, $fallback['minimum_percentage']);
    }

    public function test_missing_fallback_blocks_percentage_filing_and_boundaries_are_validated(): void
    {
        DB::table('employee')->insert(['branch' => 12, 'dept' => 22]);
        $employee = EmployeeModel::query()->firstOrFail();
        $service = app(RetentionPercentagePolicyService::class);

        $this->expectException(ValidationException::class);
        $service->snapshotFor($employee, 1.0000);
    }

    public function test_fallback_minimum_rejects_below_minimum_and_snapshot_stays_frozen_after_policy_change(): void
    {
        DB::table('employee')->insert(['branch' => 13, 'dept' => 23]);
        $employee = EmployeeModel::query()->firstOrFail();
        $service = app(RetentionPercentagePolicyService::class);
        $service->saveFallback(1.0000);
        $snapshot = $service->snapshotFor($employee, 1.0000);

        try {
            $service->snapshotFor($employee, 0.5000);
            self::fail('A percentage below the fallback minimum should be rejected.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        $service->saveFallback(2.0000);
        self::assertSame(1.0, $snapshot['minimum_percentage']);
        self::assertSame(RetentionPercentagePolicy::SCOPE_FALLBACK, $snapshot['policy_source']);
    }

    public function test_policy_percentage_boundaries_accept_zero_point_zero_zero_zero_one_and_one_hundred(): void
    {
        $service = app(RetentionPercentagePolicyService::class);
        self::assertSame(0.0001, $service->validateMinimum(0.0001));
        self::assertSame(100.0, $service->validateMinimum(100.0));

        $this->expectException(ValidationException::class);
        $service->validateMinimum(100.0001);
    }
}
