<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Services\Leave\LeaveCreditBalanceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class LeaveCreditPooledConsumptionIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Leave-credit integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createSchema();
    }

    public function test_normalized_final_pooled_consumption_reduces_each_source_ledger(): void
    {
        DB::table('employee')->insert([
            'id' => 1,
            'dtrid' => 101,
            'ecode' => 'POOL-001',
            'fname' => 'Pooled',
            'lname' => 'Tester',
        ]);
        DB::table('emleaverec')->insert([
            'emid' => 101,
            'yrleave' => 2026,
            'remvleave' => 2,
            'remsleave' => 2,
            'vacleave' => 0,
            'sickleave' => 0,
            'montheffect' => 1,
        ]);
        DB::table('leavefile')->insert([
            'id' => 1,
            'emid' => 1,
            'emdtrid' => 101,
            'filingdate' => '2026-01-10',
            'dincfdate' => '2026-02-10',
            'dinctdate' => '2026-02-10',
            'modleave' => 1,
            'noworkday' => 1,
            'vlnoday' => .500,
            'slnoday' => .500,
            'silnoday' => 0,
            'leavenoday' => 1,
            'apprec' => 1,
            'hrrev' => 1,
            'leave_credit_bucket' => null,
        ]);
        DB::table('leaveconsume')->insert([
            'leavefile' => 1,
            'datefile' => '2026-01-10',
            'dateeffect' => '2026-02-10',
            'emid' => 1,
            'vl' => .500,
            'sl' => .500,
            'sil' => 0,
        ]);
        DB::table('leave_request_funding_allocations')->insert([
            [
                'leavefile_id' => 1,
                'stage' => 'final',
                'version' => 1,
                'funding_kind' => 'leave_credit',
                'bucket' => 'vl',
                'bucket_key' => 'vl',
                'days' => .500,
                'status' => 'active',
            ],
            [
                'leavefile_id' => 1,
                'stage' => 'final',
                'version' => 1,
                'funding_kind' => 'leave_credit',
                'bucket' => 'sl',
                'bucket_key' => 'sl',
                'days' => .500,
                'status' => 'active',
            ],
        ]);

        $balance = app(LeaveCreditBalanceService::class)->calculate(
            EmployeeModel::query()->findOrFail(1),
            2026,
            '2026-03-01',
        );

        self::assertSame(.500, $balance['consumed_vl']);
        self::assertSame(.500, $balance['consumed_sl']);
        self::assertSame(1.500, $balance['remaining_vl']);
        self::assertSame(1.500, $balance['remaining_sl']);
    }

    private function createSchema(): void
    {
        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('dtrid')->nullable();
            $table->string('ecode')->nullable();
            $table->string('fname')->nullable();
            $table->string('lname')->nullable();
        });
        Schema::create('emleaverec', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->integer('yrleave');
            $table->decimal('remvleave', 11, 3)->default(0);
            $table->decimal('remsleave', 11, 3)->default(0);
            $table->decimal('vacleave', 11, 3)->default(0);
            $table->decimal('sickleave', 11, 3)->default(0);
            $table->integer('montheffect')->nullable();
        });
        Schema::create('leavefile', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->unsignedInteger('emdtrid')->nullable();
            $table->date('filingdate')->nullable();
            $table->date('dincfdate')->nullable();
            $table->date('dinctdate')->nullable();
            $table->integer('modleave')->nullable();
            $table->decimal('noworkday', 11, 3)->default(0);
            $table->decimal('vlnoday', 11, 3)->default(0);
            $table->decimal('slnoday', 11, 3)->default(0);
            $table->decimal('silnoday', 11, 3)->default(0);
            $table->decimal('leavenoday', 11, 3)->default(0);
            $table->integer('apprec')->nullable();
            $table->integer('hrrev')->nullable();
            $table->string('leave_credit_bucket', 3)->nullable();
        });
        Schema::create('leaveconsume', function (Blueprint $table): void {
            $table->increments('int');
            $table->unsignedInteger('leavefile')->nullable();
            $table->date('datefile')->nullable();
            $table->date('dateeffect')->nullable();
            $table->unsignedInteger('emid');
            $table->decimal('vl', 11, 3)->default(0);
            $table->decimal('sl', 11, 3)->default(0);
            $table->decimal('sil', 11, 3)->default(0);
        });
        Schema::create('leave_request_funding_allocations', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('leavefile_id');
            $table->string('stage', 16);
            $table->unsignedInteger('version');
            $table->string('funding_kind', 16);
            $table->string('bucket', 3)->nullable();
            $table->string('bucket_key', 16);
            $table->decimal('days', 10, 3);
            $table->string('status', 16)->default('active');
        });
    }
}
