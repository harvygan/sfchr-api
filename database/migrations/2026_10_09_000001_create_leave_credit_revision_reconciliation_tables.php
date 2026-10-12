<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leave_credit_policy_revisions')) {
            Schema::create('leave_credit_policy_revisions', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('policy_id');
                $table->unsignedSmallInteger('credit_year');
                $table->unsignedInteger('revision_no');
                $table->string('scope', 24);
                $table->char('revision_hash', 64);
                $table->json('payload');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->text('reason')->nullable();
                $table->timestamps();

                $table->unique(['policy_id', 'credit_year', 'revision_no'], 'lcpr_policy_year_revision_uq');
                $table->unique(['policy_id', 'credit_year', 'revision_hash'], 'lcpr_policy_year_hash_uq');
                $table->index(['policy_id', 'credit_year', 'scope'], 'lcpr_policy_year_scope_idx');
                $table->index('created_by', 'lcpr_created_by_idx');
            });
        }

        if (! Schema::hasTable('employee_leave_credit_authority_revisions')) {
            Schema::create('employee_leave_credit_authority_revisions', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedInteger('employee_id');
                $table->unsignedSmallInteger('credit_year');
                $table->unsignedInteger('revision_no');
                $table->string('state', 24);
                $table->char('cycle_key', 36);
                $table->unsignedBigInteger('policy_id')->nullable();
                $table->unsignedBigInteger('policy_revision_id')->nullable();
                $table->unsignedBigInteger('snapshot_id')->nullable();
                $table->unsignedBigInteger('supersedes_id')->nullable();
                $table->decimal('vl_entitlement', 11, 3)->default(0);
                $table->decimal('sl_entitlement', 11, 3)->default(0);
                $table->decimal('sil_entitlement', 11, 3)->default(0);
                $table->json('payload');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->text('reason')->nullable();
                $table->boolean('is_current')->default(true);
                $table->timestamps();

                $table->unique(['employee_id', 'credit_year', 'revision_no'], 'lcar_employee_year_revision_uq');
                $table->unique(['employee_id', 'credit_year', 'cycle_key'], 'lcar_employee_year_cycle_uq');
                $table->index(['employee_id', 'credit_year', 'is_current'], 'lcar_employee_year_current_idx');
                $table->index(['policy_id', 'credit_year'], 'lcar_policy_year_idx');
                $table->index('supersedes_id', 'lcar_supersedes_idx');
            });
        }

        if (! Schema::hasTable('employee_leave_credit_policy_history')) {
            Schema::create('employee_leave_credit_policy_history', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('assignment_id')->nullable();
                $table->unsignedInteger('employee_id');
                $table->unsignedBigInteger('policy_id')->nullable();
                $table->unsignedSmallInteger('effective_from_year');
                $table->string('action', 24);
                $table->unsignedBigInteger('authority_revision_id')->nullable();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->text('reason')->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'effective_from_year'], 'elcph_employee_year_idx');
                $table->index(['policy_id', 'effective_from_year'], 'elcph_policy_year_idx');
                $table->index('assignment_id', 'elcph_assignment_idx');
            });
        }

        if (! Schema::hasTable('leave_credit_reconciliation_runs')) {
            Schema::create('leave_credit_reconciliation_runs', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedInteger('employee_id');
                $table->unsignedSmallInteger('credit_year');
                $table->unsignedBigInteger('authority_revision_id');
                $table->string('trigger', 32);
                $table->char('idempotency_key', 64);
                $table->string('status', 24);
                $table->json('before_state')->nullable();
                $table->json('after_state')->nullable();
                $table->json('payroll_state')->nullable();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->text('reason')->nullable();
                $table->dateTime('completed_at')->nullable();
                $table->timestamps();

                $table->unique('idempotency_key', 'lcrr_idempotency_uq');
                $table->index(['employee_id', 'credit_year', 'created_at'], 'lcrr_employee_year_created_idx');
                $table->index(['authority_revision_id', 'status'], 'lcrr_authority_status_idx');
            });
        }

        if (! Schema::hasTable('leave_credit_reconciliation_items')) {
            Schema::create('leave_credit_reconciliation_items', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('reconciliation_run_id');
                $table->string('source_type', 32);
                $table->string('source_id', 96);
                $table->date('effective_date')->nullable();
                $table->dateTime('event_timestamp')->nullable();
                $table->unsignedSmallInteger('source_order');
                $table->decimal('actual_units', 11, 3)->default(0);
                $table->decimal('old_funded_units', 11, 3)->default(0);
                $table->decimal('new_funded_units', 11, 3)->default(0);
                $table->decimal('old_unfunded_units', 11, 3)->default(0);
                $table->decimal('new_unfunded_units', 11, 3)->default(0);
                $table->json('old_allocations')->nullable();
                $table->json('new_allocations')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->unique(['reconciliation_run_id', 'source_type', 'source_id'], 'lcri_run_source_uq');
                $table->index(['source_type', 'source_id'], 'lcri_source_idx');
                $table->index(['effective_date', 'event_timestamp'], 'lcri_order_idx');
            });
        }

        if (! Schema::hasTable('leave_credit_payroll_impacts')) {
            Schema::create('leave_credit_payroll_impacts', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('reconciliation_run_id');
                $table->unsignedInteger('employee_id');
                $table->unsignedSmallInteger('credit_year');
                $table->string('source_type', 32);
                $table->string('source_id', 96);
                $table->unsignedBigInteger('payroll_id')->nullable();
                $table->string('payroll_state', 24);
                $table->decimal('old_funded_units', 11, 3)->default(0);
                $table->decimal('new_funded_units', 11, 3)->default(0);
                $table->decimal('difference_units', 11, 3)->default(0);
                $table->string('direction', 24);
                $table->string('status', 24)->default('open');
                $table->text('reason')->nullable();
                $table->json('metadata')->nullable();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->timestamps();

                $table->unique(['reconciliation_run_id', 'source_type', 'source_id', 'payroll_id'], 'lcpi_run_source_payroll_uq');
                $table->index(['employee_id', 'credit_year', 'status'], 'lcpi_employee_year_status_idx');
                $table->index(['payroll_id', 'payroll_state'], 'lcpi_payroll_state_idx');
            });
        }

        if (Schema::hasTable('leave_credit_adjustments')) {
            if (! Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id')) {
                Schema::table('leave_credit_adjustments', static function (Blueprint $table): void {
                    $table->unsignedBigInteger('authority_revision_id')->nullable()->after('snapshot_id');
                    $table->index('authority_revision_id', 'lca_authority_revision_idx');
                });
            }
            if (! Schema::hasColumn('leave_credit_adjustments', 'cycle_key')) {
                Schema::table('leave_credit_adjustments', static function (Blueprint $table): void {
                    $table->char('cycle_key', 36)->nullable()->after('authority_revision_id');
                    $table->index('cycle_key', 'lca_cycle_key_idx');
                });
            }
        }

        $this->backfillLegacyAuthorityHistory();
    }

    public function down(): void
    {
        foreach ([
            'leave_credit_payroll_impacts',
            'leave_credit_reconciliation_items',
            'leave_credit_reconciliation_runs',
            'employee_leave_credit_policy_history',
            'employee_leave_credit_authority_revisions',
            'leave_credit_policy_revisions',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasTable('leave_credit_adjustments')) {
            Schema::table('leave_credit_adjustments', static function (Blueprint $table): void {
                if (Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id')) {
                    $table->dropIndex('lca_authority_revision_idx');
                    $table->dropColumn('authority_revision_id');
                }
                if (Schema::hasColumn('leave_credit_adjustments', 'cycle_key')) {
                    $table->dropIndex('lca_cycle_key_idx');
                    $table->dropColumn('cycle_key');
                }
            });
        }
    }

    private function backfillLegacyAuthorityHistory(): void
    {
        if (! Schema::hasTable('leave_credit_year_snapshots')
            || ! Schema::hasTable('employee_leave_credit_authority_revisions')) {
            return;
        }

        $now = now();
        $policyRevisionIds = [];
        $policyYears = DB::table('leave_credit_year_snapshots')
            ->whereNotNull('policy_id')
            ->select('policy_id', 'credit_year')
            ->distinct()
            ->get();
        $policyYears->push((object) ['policy_id' => null, 'credit_year' => (int) $now->year]);

        foreach ($policyYears as $policyYear) {
            if ($policyYear->policy_id === null) {
                continue;
            }
            $policy = DB::table('leave_credit_policies')->where('id', $policyYear->policy_id)->first();
            if ($policy === null) {
                continue;
            }
            $payload = [];
            foreach ((array) $policy as $key => $value) {
                if (in_array($key, ['id', 'created_at', 'updated_at'], true)) {
                    continue;
                }
                $payload[$key] = $value;
            }
            $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
            $existing = DB::table('leave_credit_policy_revisions')
                ->where('policy_id', $policyYear->policy_id)
                ->where('credit_year', $policyYear->credit_year)
                ->where('revision_hash', $hash)
                ->first();
            if ($existing !== null) {
                $policyRevisionIds[$policyYear->policy_id.'|'.$policyYear->credit_year] = (int) $existing->id;
                continue;
            }
            $revisionNo = ((int) DB::table('leave_credit_policy_revisions')
                ->where('policy_id', $policyYear->policy_id)
                ->where('credit_year', $policyYear->credit_year)
                ->max('revision_no')) + 1;
            $id = DB::table('leave_credit_policy_revisions')->insertGetId([
                'policy_id' => $policyYear->policy_id,
                'credit_year' => $policyYear->credit_year,
                'revision_no' => $revisionNo,
                'scope' => 'backfill',
                'revision_hash' => $hash,
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'created_by' => null,
                'reason' => 'Immutable authority backfill from the pre-revision policy state.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $policyRevisionIds[$policyYear->policy_id.'|'.$policyYear->credit_year] = (int) $id;
        }

        $currentAuthorities = DB::table('employee_leave_credit_authority_revisions')
            ->where('is_current', true)
            ->get(['employee_id', 'credit_year', 'id'])
            ->keyBy(fn ($row): string => $row->employee_id.'|'.$row->credit_year);

        foreach (DB::table('leave_credit_year_snapshots')->orderBy('id')->get() as $snapshot) {
            $key = $snapshot->employee_id.'|'.$snapshot->credit_year;
            $existing = DB::table('employee_leave_credit_authority_revisions')
                ->where('snapshot_id', $snapshot->id)
                ->first();
            if ($existing !== null) {
                continue;
            }

            $payload = (array) $snapshot;
            unset($payload['id']);
            $payload['authority_state'] = 'initialized';
            $payload['override_zero'] = false;
            $revisionNo = ((int) DB::table('employee_leave_credit_authority_revisions')
                ->where('employee_id', $snapshot->employee_id)
                ->where('credit_year', $snapshot->credit_year)
                ->max('revision_no')) + 1;
            $isCurrent = ! $currentAuthorities->has($key);
            $cycleKey = sprintf(
                '%08x-%04x-%04x-%04x-%012x',
                random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0x0fff) | 0x4000,
                random_int(0, 0x3fff) | 0x8000, random_int(0, 0xffffffffffff),
            );
            $authorityId = DB::table('employee_leave_credit_authority_revisions')->insertGetId([
                'employee_id' => $snapshot->employee_id,
                'credit_year' => $snapshot->credit_year,
                'revision_no' => $revisionNo,
                'state' => 'initialized',
                'cycle_key' => $cycleKey,
                'policy_id' => $snapshot->policy_id,
                'policy_revision_id' => $snapshot->policy_id === null ? null : ($policyRevisionIds[$snapshot->policy_id.'|'.$snapshot->credit_year] ?? null),
                'snapshot_id' => $snapshot->id,
                'supersedes_id' => null,
                'vl_entitlement' => $snapshot->vl_credit_amount ?? 0,
                'sl_entitlement' => $snapshot->sl_credit_amount ?? 0,
                'sil_entitlement' => $snapshot->sil_credit_amount ?? 0,
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'created_by' => $snapshot->initialized_by ?? null,
                'reason' => 'Immutable authority backfill from the pre-revision initialization state.',
                'is_current' => $isCurrent,
                'created_at' => $snapshot->created_at ?? $now,
                'updated_at' => $now,
            ]);
            $runKey = hash('sha256', implode('|', ['backfill', $snapshot->employee_id, $snapshot->credit_year, $authorityId]));
            DB::table('leave_credit_reconciliation_runs')->insertOrIgnore([
                'employee_id' => $snapshot->employee_id,
                'credit_year' => $snapshot->credit_year,
                'authority_revision_id' => $authorityId,
                'trigger' => 'backfill',
                'idempotency_key' => $runKey,
                'status' => 'completed',
                'before_state' => json_encode([], JSON_THROW_ON_ERROR),
                'after_state' => json_encode([], JSON_THROW_ON_ERROR),
                'payroll_state' => json_encode(['released' => false, 'draft' => false, 'ids' => []], JSON_THROW_ON_ERROR),
                'actor_user_id' => null,
                'reason' => 'Legacy leave-credit authority history backfill.',
                'completed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($isCurrent) {
                $currentAuthorities->put($key, (object) ['id' => $authorityId]);
            }
        }

        if (Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id')) {
            DB::table('leave_credit_adjustments as a')
                ->join('leave_credit_year_snapshots as s', 's.id', '=', 'a.snapshot_id')
                ->whereNull('a.authority_revision_id')
                ->orderBy('a.id')
                ->get(['a.id', 's.employee_id', 's.credit_year'])
                ->each(function ($row): void {
                    $authority = DB::table('employee_leave_credit_authority_revisions')
                        ->where('employee_id', $row->employee_id)
                        ->where('credit_year', $row->credit_year)
                        ->where('is_current', true)
                        ->first(['id', 'cycle_key']);
                    if ($authority === null) {
                        return;
                    }
                    $values = ['authority_revision_id' => $authority->id];
                    if (Schema::hasColumn('leave_credit_adjustments', 'cycle_key')) {
                        $values['cycle_key'] = $authority->cycle_key;
                    }
                    DB::table('leave_credit_adjustments')->where('id', $row->id)->update($values);
                });
        }
    }
};
