<?php

declare(strict_types=1);

namespace Tests\Feature\GovernmentLoan;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class GovernmentLoanMigrationTest extends TestCase
{
    private array $migrations;
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') { $this->markTestSkipped('Government Loan migration tests require disposable MariaDB.'); }
        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        Schema::create('permissions', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('guard_name'), $t->string('permission_context', 16), $t->string('fname')->nullable(), $t->string('sub_name')->nullable(), $t->string('group')->nullable(), $t->string('sub_group')->nullable(), $t->timestamps(), $t->unique(['name','guard_name'])]);
        DB::statement("ALTER TABLE permissions ADD CONSTRAINT permissions_context_chk CHECK (permission_context IN ('admin','employee','shared'))");
        Schema::create('employee', fn (Blueprint $t) => [$t->integer('id')->primary()]);
        Schema::create('muser', fn (Blueprint $t) => [$t->increments('id')]);
        Schema::create('emloan', fn (Blueprint $t) => [$t->integer('id')->primary()]);
        Schema::create('emloansched', fn (Blueprint $t) => [$t->integer('id')->primary()]);
        $this->migrations = [
            require database_path('migrations/2026_08_28_000001_create_government_loan_masters.php'),
            require database_path('migrations/2026_08_28_000002_create_government_loans_table.php'),
            require database_path('migrations/2026_08_28_000003_create_government_loan_support_tables.php'),
        ];
        foreach ($this->migrations as $migration) { $migration->up(); }
    }

    public function test_schema_master_data_and_real_key_types_are_compatible(): void
    {
        self::assertSame(['PAGIBIG','SSS'], DB::table('government_loan_agencies')->orderBy('code')->pluck('code')->all());
        self::assertSame(4, DB::table('government_loan_types')->count());
        self::assertSame('int(11)', DB::selectOne("SHOW COLUMNS FROM government_loans WHERE Field='employee_id'")->Type);
        self::assertTrue(Schema::hasTable('government_loan_schedules'));
        self::assertTrue(Schema::hasTable('government_loan_transactions'));
        self::assertTrue(Schema::hasTable('government_loan_attachments'));
        self::assertSame(0, DB::table('government_loan_transactions')->count());
        self::assertTrue(Schema::hasTable('emloan'));
        self::assertTrue(Schema::hasTable('emloansched'));
        $contexts = DB::table('permissions')->where('name', 'like', '%government loan%')->orderBy('name')->pluck('permission_context', 'name')->all();
        self::assertSame([
            'employee government loan approvals approve' => 'employee',
            'employee government loan approvals reject' => 'employee',
            'employee government loan approvals view' => 'employee',
            'employee government loan filing' => 'employee',
            'employee government loan view' => 'employee',
            'transaction government loan manage' => 'admin',
        ], $contexts);
        $contextColumn = DB::selectOne("SELECT IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'permissions' AND COLUMN_NAME = 'permission_context'", [DB::getDatabaseName()]);
        self::assertSame('NO', $contextColumn->IS_NULLABLE);
        self::assertNull($contextColumn->COLUMN_DEFAULT);
    }

    public function test_unique_constraints_and_foreign_keys_exist(): void
    {
        $constraints = DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->whereIn('TABLE_NAME', ['government_loan_types','government_loans','government_loan_schedules','government_loan_transactions'])->pluck('CONSTRAINT_NAME');
        self::assertContains('gl_type_agency_code_unique', $constraints);
        self::assertContains('gl_agency_official_ref_unique', $constraints);
        self::assertContains('gls_loan_period_unique', $constraints);
        self::assertGreaterThanOrEqual(7, $constraints->filter(fn ($name) => str_contains((string) $name, '_foreign'))->count());
    }

    public function test_rollback_and_reapply_preserve_legacy_loan_tables(): void
    {
        DB::table('permissions')->insert([
            'name' => 'unrelated migration safety permission',
            'guard_name' => 'web',
            'permission_context' => 'admin',
        ]);
        foreach (array_reverse($this->migrations) as $migration) { $migration->down(); }
        self::assertFalse(Schema::hasTable('government_loans'));
        self::assertTrue(Schema::hasTable('emloan'));
        self::assertTrue(Schema::hasTable('emloansched'));
        self::assertSame(0, DB::table('permissions')->where('name', 'like', '%government loan%')->count());
        self::assertSame(1, DB::table('permissions')->where('name', 'unrelated migration safety permission')->count());
        foreach ($this->migrations as $migration) { $migration->up(); }
        self::assertTrue(Schema::hasTable('government_loans'));
        self::assertSame(2, DB::table('government_loan_agencies')->count());
        self::assertSame(4, DB::table('government_loan_types')->count());
        self::assertSame(6, DB::table('permissions')->where('name', 'like', '%government loan%')->count());
        self::assertSame(6, DB::table('permissions')->where('name', 'like', '%government loan%')->distinct()->count('name'));
        self::assertSame(1, DB::table('permissions')->where('name', 'unrelated migration safety permission')->count());
    }
}
