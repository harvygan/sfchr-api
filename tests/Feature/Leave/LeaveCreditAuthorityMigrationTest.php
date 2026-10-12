<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditAuthorityMigrationTest extends AuthorizationContextTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('ALTER TABLE employee MODIFY id INT NOT NULL AUTO_INCREMENT');
        DB::statement('ALTER TABLE muser MODIFY id INT NOT NULL AUTO_INCREMENT');
        Schema::create('emleaverec', static function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->integer('emid');
            $table->integer('yrleave');
        });

        foreach ([
            '2026_09_03_000001_create_leave_credit_policies_table.php',
            '2026_09_03_000002_create_leave_credit_policy_settings_table.php',
            '2026_09_03_000003_create_employee_leave_credit_policy_assignments_table.php',
            '2026_09_03_000004_create_leave_credit_year_snapshots_table.php',
            '2026_09_17_000001_add_leave_credit_value_and_dtr_policy_fields.php',
            '2026_09_17_000002_add_leave_credit_value_and_dtr_snapshot_fields.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    public function test_authority_migrations_up_and_down_cleanly_when_unused(): void
    {
        $dtr = $this->migration('2026_09_17_000003_add_dtr_multi_bucket_eligibility_fields.php');
        $cutoff = $this->migration('2026_09_17_000004_add_monetization_payroll_cutoff_fields.php');

        $dtr->up();
        $cutoff->up();

        foreach (['leave_credit_policies', 'leave_credit_year_snapshots'] as $table) {
            foreach (['vl', 'sl', 'sil'] as $bucket) {
                self::assertTrue(Schema::hasColumn($table, 'dtr_leave_credit_conversion_eligible_'.$bucket));
            }
            self::assertTrue(Schema::hasColumn($table, 'monetization_payroll_cutoff'));
        }

        $cutoff->down();
        $dtr->down();

        foreach (['leave_credit_policies', 'leave_credit_year_snapshots'] as $table) {
            foreach (['vl', 'sl', 'sil'] as $bucket) {
                self::assertFalse(Schema::hasColumn($table, 'dtr_leave_credit_conversion_eligible_'.$bucket));
            }
            self::assertFalse(Schema::hasColumn($table, 'monetization_payroll_cutoff'));
        }
    }

    public function test_down_guards_protect_frozen_dtr_eligibility_and_cutoff_values(): void
    {
        $dtr = $this->migration('2026_09_17_000003_add_dtr_multi_bucket_eligibility_fields.php');
        $cutoff = $this->migration('2026_09_17_000004_add_monetization_payroll_cutoff_fields.php');
        $dtr->up();
        $cutoff->up();

        $policyId = DB::table('leave_credit_policies')->insertGetId([
            'name' => 'Migration guard policy',
            'description' => null,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.000',
            'sl_credit_amount' => '1.000',
            'effectivity_basis' => 'calendar_year',
            'effectivity_month' => null,
            'annual_proration_method' => null,
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'is_active' => true,
            'created_by' => null,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('leave_credit_policies')->where('id', $policyId)->update([
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'vl',
        ]);

        $this->expectException(RuntimeException::class);
        $dtr->down();
    }

    public function test_cutoff_down_guard_rejects_configured_policy_value(): void
    {
        $dtr = $this->migration('2026_09_17_000003_add_dtr_multi_bucket_eligibility_fields.php');
        $cutoff = $this->migration('2026_09_17_000004_add_monetization_payroll_cutoff_fields.php');
        $dtr->up();
        $cutoff->up();

        $policyId = DB::table('leave_credit_policies')->insertGetId([
            'name' => 'Cutoff guard policy',
            'description' => null,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.000',
            'sl_credit_amount' => '1.000',
            'effectivity_basis' => 'calendar_year',
            'effectivity_month' => null,
            'annual_proration_method' => null,
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'is_active' => true,
            'created_by' => null,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('leave_credit_policies')->where('id', $policyId)->update([
            'monetization_payroll_cutoff' => 1,
        ]);

        try {
            $cutoff->down();
            self::fail('Configured payroll cutoff must block destructive rollback.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('configured values', $exception->getMessage());
        }
    }

    public function test_revision_reconciliation_migration_backfills_rolls_back_and_reapplies(): void
    {
        (require database_path('migrations/2026_09_03_000005_create_leave_credit_adjustments_table.php'))->up();

        $this->employee(301);
        $policyId = DB::table('leave_credit_policies')->insertGetId([
            'name' => 'Revision migration fixture',
            'description' => null,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.000',
            'sl_credit_amount' => '0.500',
            'effectivity_basis' => 'calendar_year',
            'effectivity_month' => null,
            'annual_proration_method' => null,
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'is_active' => true,
            'created_by' => null,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacyCreditId = DB::table('emleaverec')->insertGetId([
            'emid' => 301,
            'yrleave' => 2026,
        ]);
        $snapshotId = DB::table('leave_credit_year_snapshots')->insertGetId([
            'emleaverec_id' => $legacyCreditId,
            'employee_id' => 301,
            'employee_dtr_id_snapshot' => null,
            'employee_code_snapshot' => 'E301',
            'credit_year' => 2026,
            'policy_id' => $policyId,
            'policy_name_snapshot' => 'Revision migration fixture',
            'source' => 'policy',
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.000',
            'sl_credit_amount' => '0.500',
            'effectivity_basis' => 'calendar_year',
            'resolved_effectivity_month' => 1,
            'annual_proration_method' => null,
            'calculated_annual_grant_vl' => null,
            'calculated_annual_grant_sl' => null,
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'opening_vl' => '0.000',
            'opening_sl' => '0.000',
            'carryover_vl' => '0.000',
            'carryover_sl' => '0.000',
            'manual_opening_adjustment_vl' => '0.000',
            'manual_opening_adjustment_sl' => '0.000',
            'manual_opening_reason' => null,
            'initialized_by' => null,
            'initialized_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $adjustmentId = DB::table('leave_credit_adjustments')->insertGetId([
            'snapshot_id' => $snapshotId,
            'effective_date' => '2026-09-01',
            'vl_amount' => '0.125',
            'sl_amount' => '0.000',
            'reason' => 'Migration fixture',
            'created_by' => null,
            'created_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_10_09_000001_create_leave_credit_revision_reconciliation_tables.php');
        $migration->up();

        self::assertTrue(Schema::hasTable('employee_leave_credit_authority_revisions'));
        self::assertTrue(Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id'));
        self::assertTrue(Schema::hasColumn('leave_credit_adjustments', 'cycle_key'));
        self::assertSame(1, DB::table('leave_credit_policy_revisions')->count());
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->count());
        self::assertSame(1, DB::table('leave_credit_reconciliation_runs')->count(), 'Backfill must record an authority history run.');

        $authority = DB::table('employee_leave_credit_authority_revisions')->first();
        $adjustment = DB::table('leave_credit_adjustments')->where('id', $adjustmentId)->first();
        self::assertSame('initialized', $authority->state);
        self::assertSame((int) $authority->id, (int) $adjustment->authority_revision_id);
        self::assertSame($authority->cycle_key, $adjustment->cycle_key);

        // M08: a repeated invocation against the already-built disposable
        // schema must preserve the same authority/reconciliation rows.
        $migration->up();
        self::assertSame(1, DB::table('leave_credit_policy_revisions')->count());
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->count());
        self::assertSame(1, DB::table('leave_credit_reconciliation_runs')->count());
        self::assertSame(1, DB::table('leave_credit_adjustments')->where('id', $adjustmentId)->count());

        $migration->down();
        self::assertTrue(Schema::hasTable('leave_credit_year_snapshots'));
        self::assertFalse(Schema::hasTable('employee_leave_credit_authority_revisions'));
        self::assertFalse(Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id'));
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->where('id', $snapshotId)->count());
        self::assertSame(1, DB::table('leave_credit_adjustments')->where('id', $adjustmentId)->count());

        $migration->up();
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->count());
        self::assertSame(1, DB::table('leave_credit_policy_revisions')->count());
    }

    public function test_assignment_history_backfill_is_idempotent_and_rollback_scoped(): void
    {
        $this->employee(302);
        $policyId = DB::table('leave_credit_policies')->insertGetId([
            'name' => 'Assignment history fixture',
            'description' => null,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.000',
            'sl_credit_amount' => '1.000',
            'effectivity_basis' => 'calendar_year',
            'effectivity_month' => null,
            'annual_proration_method' => null,
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'is_active' => true,
            'created_by' => null,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $assignmentId = DB::table('employee_leave_credit_policy_assignments')->insertGetId([
            'employee_id' => 302,
            'policy_id' => $policyId,
            'effective_from_year' => 2026,
            'assigned_by' => null,
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $revisionMigration = require database_path('migrations/2026_10_09_000001_create_leave_credit_revision_reconciliation_tables.php');
        $revisionMigration->up();
        $migration = require database_path('migrations/2026_10_09_000002_backfill_leave_credit_policy_history.php');
        $migration->up();
        $migration->up();

        self::assertSame(1, DB::table('employee_leave_credit_policy_history')->where('assignment_id', $assignmentId)->count());
        self::assertSame('backfill', DB::table('employee_leave_credit_policy_history')->where('assignment_id', $assignmentId)->value('action'));

        $migration->down();
        self::assertSame(0, DB::table('employee_leave_credit_policy_history')->where('assignment_id', $assignmentId)->count());
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }
}
