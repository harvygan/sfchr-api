<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REASON = 'Legacy employee policy assignment history backfill.';

    public function up(): void
    {
        if (! Schema::hasTable('employee_leave_credit_policy_assignments')
            || ! Schema::hasTable('employee_leave_credit_policy_history')) {
            return;
        }

        DB::table('employee_leave_credit_policy_assignments')
            ->orderBy('id')
            ->get()
            ->each(function (object $assignment): void {
                $exists = DB::table('employee_leave_credit_policy_history')
                    ->where('assignment_id', $assignment->id)
                    ->where('action', 'backfill')
                    ->where('reason', self::REASON)
                    ->exists();
                if ($exists) {
                    return;
                }

                $authorityId = null;
                if (Schema::hasTable('employee_leave_credit_authority_revisions')) {
                    $authorityId = DB::table('employee_leave_credit_authority_revisions')
                        ->where('employee_id', $assignment->employee_id)
                        ->where('credit_year', $assignment->effective_from_year)
                        ->where('is_current', true)
                        ->value('id');
                }

                $now = now();
                DB::table('employee_leave_credit_policy_history')->insert([
                    'assignment_id' => $assignment->id,
                    'employee_id' => $assignment->employee_id,
                    'policy_id' => $assignment->policy_id,
                    'effective_from_year' => $assignment->effective_from_year,
                    'action' => 'backfill',
                    'authority_revision_id' => $authorityId,
                    'actor_user_id' => $assignment->assigned_by,
                    'reason' => self::REASON,
                    'created_at' => $assignment->assigned_at ?? $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('employee_leave_credit_policy_history')) {
            return;
        }

        DB::table('employee_leave_credit_policy_history')
            ->where('action', 'backfill')
            ->where('reason', self::REASON)
            ->delete();
    }
};
