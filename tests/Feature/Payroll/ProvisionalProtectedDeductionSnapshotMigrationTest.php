<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class ProvisionalProtectedDeductionSnapshotMigrationTest extends TestCase
{
    private object $migration;

    /** @var list<int> */
    private array $legacyRowIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Protected payroll snapshot migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        Schema::create('payrelease', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('emid');
            $table->unsignedInteger('payid')->default(1);
            $table->unsignedInteger('paytype')->default(1);
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('payprd');
            $table->boolean('payrel')->default(false);
            $table->decimal('eeamt', 12, 2)->default(0);
            $table->unsignedInteger('employee_retention_transaction_id')->nullable();
            $table->string('retention_source_type')->nullable();
            $table->unsignedInteger('employee_account_charge_id')->nullable();
            $table->unsignedInteger('employee_account_charge_schedule_id')->nullable();
            $table->string('charge_source_type')->nullable();
            $table->unsignedInteger('government_loan_id')->nullable();
            $table->unsignedInteger('government_loan_schedule_id')->nullable();
            $table->unsignedInteger('government_loan_transaction_id')->nullable();
            $table->string('payroll_run_key', 180)->nullable();
        });
        $this->legacyRowIds = [
            DB::table('payrelease')->insertGetId(['emid' => 41, 'lmnth' => 9, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 0, 'eeamt' => 12000]),
            DB::table('payrelease')->insertGetId(['emid' => 42, 'payid' => 60, 'paytype' => 6, 'lmnth' => 9, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 0, 'eeamt' => 200, 'employee_retention_transaction_id' => 7001, 'retention_source_type' => 'payroll_deduction', 'payroll_run_key' => 'legacy-retention-run']),
            DB::table('payrelease')->insertGetId(['emid' => 43, 'payid' => 50, 'paytype' => 5, 'lmnth' => 9, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 0, 'eeamt' => 500, 'employee_account_charge_id' => 9001, 'employee_account_charge_schedule_id' => 9101, 'charge_source_type' => 'cash_advance', 'payroll_run_key' => 'legacy-cash-advance-run']),
            DB::table('payrelease')->insertGetId(['emid' => 44, 'payid' => 0, 'paytype' => 7, 'lmnth' => 9, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 0, 'eeamt' => 700, 'government_loan_id' => 11001, 'government_loan_schedule_id' => 11101, 'government_loan_transaction_id' => 11201, 'payroll_run_key' => 'legacy-government-loan-run']),
            DB::table('payrelease')->insertGetId(['emid' => 45, 'lmnth' => 9, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 1, 'eeamt' => 12500]),
        ];
        $this->migration = require database_path('migrations/2026_09_25_000001_add_provisional_protected_deduction_snapshots_to_payrelease.php');
    }

    public function test_snapshot_migration_applies_rolls_back_and_reapplies_without_other_schema_effects(): void
    {
        $beforeColumns = Schema::getColumnListing('payrelease');
        $beforeRows = DB::table('payrelease')->orderBy('id')->get()->map(fn (object $row): array => [
            'id' => (int) $row->id,
            'emid' => (int) $row->emid,
            'paytype' => (int) $row->paytype,
            'payrel' => (int) $row->payrel,
            'eeamt' => (string) $row->eeamt,
        ])->all();

        $this->migration->up();

        self::assertTrue(Schema::hasColumns('payrelease', [
            'employee_retention_schedule_id',
            'protected_deduction_snapshot',
        ]));
        self::assertSame('bigint(20) unsigned', DB::selectOne("SHOW COLUMNS FROM payrelease WHERE Field='employee_retention_schedule_id'")->Type);
        $scheduleColumn = DB::selectOne("SHOW COLUMNS FROM payrelease WHERE Field='employee_retention_schedule_id'");
        self::assertSame('YES', $scheduleColumn->Null);
        self::assertNull($scheduleColumn->Default);
        self::assertContains(strtolower((string) DB::selectOne("SHOW COLUMNS FROM payrelease WHERE Field='protected_deduction_snapshot'")->Type), ['json', 'longtext']);
        $snapshotColumn = DB::selectOne("SHOW COLUMNS FROM payrelease WHERE Field='protected_deduction_snapshot'");
        self::assertSame('YES', $snapshotColumn->Null);
        self::assertNull($snapshotColumn->Default);
        self::assertSame(count($beforeColumns) + 2, count(DB::select('SHOW COLUMNS FROM payrelease')));
        self::assertSame($beforeRows, DB::table('payrelease')->orderBy('id')->get()->map(fn (object $row): array => [
            'id' => (int) $row->id,
            'emid' => (int) $row->emid,
            'paytype' => (int) $row->paytype,
            'payrel' => (int) $row->payrel,
            'eeamt' => (string) $row->eeamt,
        ])->all());
        self::assertSame(count($this->legacyRowIds), DB::table('payrelease')->whereNull('employee_retention_schedule_id')->whereNull('protected_deduction_snapshot')->count());
        $index = DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'payrelease')
            ->where('INDEX_NAME', 'payrelease_retention_schedule_idx')
            ->first();
        self::assertNotNull($index);
        self::assertSame('employee_retention_schedule_id', $index->COLUMN_NAME);
        self::assertSame(1, (int) $index->NON_UNIQUE);
        self::assertSame(0, DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'payrelease')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->count());

        $this->migration->down();
        self::assertFalse(Schema::hasColumn('payrelease', 'employee_retention_schedule_id'));
        self::assertFalse(Schema::hasColumn('payrelease', 'protected_deduction_snapshot'));
        self::assertTrue(Schema::hasTable('payrelease'));
        self::assertSame($beforeColumns, Schema::getColumnListing('payrelease'));
        self::assertSame($beforeRows, DB::table('payrelease')->orderBy('id')->get()->map(fn (object $row): array => [
            'id' => (int) $row->id,
            'emid' => (int) $row->emid,
            'paytype' => (int) $row->paytype,
            'payrel' => (int) $row->payrel,
            'eeamt' => (string) $row->eeamt,
        ])->all());

        $this->migration->up();
        self::assertTrue(Schema::hasColumns('payrelease', [
            'employee_retention_schedule_id',
            'protected_deduction_snapshot',
        ]));
        self::assertSame(count($this->legacyRowIds), DB::table('payrelease')->whereNull('employee_retention_schedule_id')->whereNull('protected_deduction_snapshot')->count());
    }
}
