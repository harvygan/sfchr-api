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
        if (Schema::hasTable('employee_retention_transactions') && !Schema::hasColumn('employee_retention_transactions', 'retention_setting_id')) {
            Schema::table('employee_retention_transactions', fn (Blueprint $table) => $table->unsignedBigInteger('retention_setting_id')->nullable()->after('employee_id')->index('ert_setting_idx'));
        }

        if (Schema::hasTable('employee_retention_settings')) {
            foreach ([
                'stopped_at' => fn (Blueprint $table) => $table->dateTime('stopped_at')->nullable()->after('ended_at'),
                'stopped_by' => fn (Blueprint $table) => $table->unsignedInteger('stopped_by')->nullable()->after('stopped_at'),
                'stop_request_id' => fn (Blueprint $table) => $table->unsignedBigInteger('stop_request_id')->nullable()->after('stopped_by'),
            ] as $name => $definition) {
                if (!Schema::hasColumn('employee_retention_settings', $name)) {
                    Schema::table('employee_retention_settings', $definition);
                }
            }
            if (!$this->hasIndex('employee_retention_settings', 'ers_stop_status_idx')) {
                Schema::table('employee_retention_settings', fn (Blueprint $table) => $table->index(['employee_id', 'status', 'stopped_at'], 'ers_stop_status_idx'));
            }
        }

        if (!Schema::hasTable('employee_retention_stop_requests')) {
            Schema::create('employee_retention_stop_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('retention_request_id')->index('ersr_request_idx');
                $table->unsignedBigInteger('retention_setting_id')->index('ersr_setting_idx');
                $table->unsignedInteger('employee_id')->index('ersr_employee_idx');
                $table->unsignedBigInteger('operations_manager_employee_id')->nullable()->index('ersr_manager_idx');
                $table->string('reference_no', 50)->unique('ersr_reference_unique');
                $table->text('stop_reason');
                $table->string('status', 30)->default('pending_manager')->index('ersr_status_idx');
                $table->string('manager_status', 20)->nullable()->index('ersr_manager_status_idx');
                $table->unsignedInteger('manager_action_user_id')->nullable();
                $table->dateTime('manager_decided_at')->nullable();
                $table->text('manager_rejection_reason')->nullable();
                $table->string('hr_status', 20)->nullable()->index('ersr_hr_status_idx');
                $table->unsignedInteger('hr_action_user_id')->nullable();
                $table->dateTime('hr_decided_at')->nullable();
                $table->text('hr_rejection_reason')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->dateTime('effective_at')->nullable();
                $table->string('employee_snapshot')->nullable();
                $table->string('operations_manager_snapshot')->nullable();
                $table->timestamps();
                $table->index(['employee_id', 'status'], 'ersr_employee_status_idx');
                $table->index(['retention_setting_id', 'status'], 'ersr_setting_status_idx');
            });
        }

        $permissions = [
            ['employee retention stop filing', 'File Stop Retention Request', 'Retention Stop Requests', 'retention', 'Permission'],
            ['employee retention stop view', 'View Own Stop Retention Requests', 'Retention Stop Requests', 'retention', 'Page'],
            ['operations manager retention stop approvals view', 'Retention Stop Requests', 'Retention Stop Requests', 'retention', 'Page'],
            ['operations manager retention stop approvals approve', 'Approve Retention Stop Request', 'Retention Stop Requests', 'retention', 'Permission'],
            ['operations manager retention stop approvals reject', 'Reject Retention Stop Request', 'Retention Stop Requests', 'retention', 'Permission'],
            ['transaction retention stop requests view', 'Retention Stop Requests', 'Retention Stop Requests', 'transaction', 'Page'],
            ['transaction retention stop requests approve', 'Approve Retention Stop Request', 'Retention Stop Requests', 'transaction', 'Permission'],
            ['transaction retention stop requests reject', 'Reject Retention Stop Request', 'Retention Stop Requests', 'transaction', 'Permission'],
        ];
        foreach ($permissions as [$name, $fname, $subName, $group, $subGroup]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name, 'guard_name' => 'web'],
                ['fname' => $fname, 'sub_name' => $subName, 'group' => $group, 'sub_group' => $subGroup, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        // Forward-only: stop requests and setting traceability may be referenced by payroll history.
    }

    private function hasIndex(string $table, string $name): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', DB::raw('DATABASE()'))->where('table_name', $table)->where('index_name', $name)->exists();
    }
};
