<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSION = 'transaction company loan setup manage';

    public function up(): void
    {
        if (Schema::hasTable('company_loan_requests')) {
            Schema::table('company_loan_requests', function (Blueprint $table): void {
                $columns = [
                    'purpose_id' => fn () => $table->unsignedBigInteger('purpose_id')->nullable(),
                    'purpose_name_snapshot' => fn () => $table->string('purpose_name_snapshot', 160)->nullable(),
                    'purpose_is_priority_snapshot' => fn () => $table->boolean('purpose_is_priority_snapshot')->nullable(),
                    'purpose_specify' => fn () => $table->text('purpose_specify')->nullable(),
                    'filing_gate_status' => fn () => $table->string('filing_gate_status', 20)->default('actionable'),
                    'held_at' => fn () => $table->dateTime('held_at')->nullable(),
                    'released_at' => fn () => $table->dateTime('released_at')->nullable(),
                    'hold_reason' => fn () => $table->string('hold_reason', 200)->nullable(),
                    'released_by_user_id' => fn () => $table->unsignedInteger('released_by_user_id')->nullable(),
                    'company_loan_letter_path' => fn () => $table->string('company_loan_letter_path', 500)->nullable(),
                    'company_loan_letter_original_name' => fn () => $table->string('company_loan_letter_original_name', 255)->nullable(),
                    'company_loan_letter_mime_type' => fn () => $table->string('company_loan_letter_mime_type', 120)->nullable(),
                    'company_loan_letter_size_bytes' => fn () => $table->unsignedBigInteger('company_loan_letter_size_bytes')->nullable(),
                    'company_loan_letter_checksum_sha256' => fn () => $table->char('company_loan_letter_checksum_sha256', 64)->nullable(),
                ];
                foreach ($columns as $column => $add) {
                    if (! Schema::hasColumn('company_loan_requests', $column)) $add();
                }
            });
        }

        if (! Schema::hasTable('company_loan_purposes')) {
            Schema::create('company_loan_purposes', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 80)->unique();
                $table->string('name', 160);
                $table->boolean('is_active')->default(true)->index();
                $table->boolean('is_priority')->default(false);
                $table->boolean('requires_specify')->default(false);
                $table->unsignedInteger('created_by_user_id')->nullable();
                $table->unsignedInteger('updated_by_user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('company_loan_filing_settings')) {
            Schema::create('company_loan_filing_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('scope_type', 30)->default('global');
                $table->string('scope_key', 80)->unique();
                $table->string('filing_status', 20)->default('open');
                $table->string('approval_gate_status', 20)->default('open');
                $table->unsignedInteger('changed_by_user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('company_loan_request_histories')) {
            Schema::create('company_loan_request_histories', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('company_loan_request_id')->index();
                $table->unsignedInteger('employee_id')->index();
                $table->string('action', 80);
                $table->text('description')->nullable();
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->unsignedInteger('actor_user_id')->nullable();
                $table->dateTime('created_at')->useCurrent();
            });
        }

        $now = now();
        foreach ([
            ['code' => 'medical', 'name' => 'Medical', 'is_priority' => true, 'requires_specify' => false],
            ['code' => 'travel', 'name' => 'Travel', 'is_priority' => false, 'requires_specify' => false],
            ['code' => 'school_fee', 'name' => 'School Fee', 'is_priority' => false, 'requires_specify' => false],
            ['code' => 'others', 'name' => 'Others', 'is_priority' => false, 'requires_specify' => true],
        ] as $purpose) {
            DB::table('company_loan_purposes')->updateOrInsert(
                ['code' => $purpose['code']],
                $purpose + ['is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            );
        }
        DB::table('company_loan_filing_settings')->updateOrInsert(
            ['scope_key' => 'global'],
            ['scope_type' => 'global', 'filing_status' => 'open', 'approval_gate_status' => 'open', 'created_at' => $now, 'updated_at' => $now],
        );

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->updateOrInsert(
                ['name' => self::PERMISSION, 'guard_name' => 'web'],
                ['fname' => 'Manage Company Loan Setup', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission', 'permission_context' => 'admin', 'created_at' => $now, 'updated_at' => $now],
            );
            $this->grantSetupPermission();
            Cache::forget('spatie.permission.cache');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('company_loan_requests')) {
            Schema::table('company_loan_requests', function (Blueprint $table): void {
                foreach ([
                    'purpose_id', 'purpose_name_snapshot', 'purpose_is_priority_snapshot', 'purpose_specify',
                    'filing_gate_status', 'held_at', 'released_at', 'hold_reason', 'released_by_user_id',
                    'company_loan_letter_path', 'company_loan_letter_original_name', 'company_loan_letter_mime_type',
                    'company_loan_letter_size_bytes', 'company_loan_letter_checksum_sha256',
                ] as $column) {
                    if (Schema::hasColumn('company_loan_requests', $column)) $table->dropColumn($column);
                }
            });
        }
        Schema::dropIfExists('company_loan_request_histories');
        Schema::dropIfExists('company_loan_filing_settings');
        Schema::dropIfExists('company_loan_purposes');
        if (Schema::hasTable('permissions')) {
            $id = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
            if ($id) {
                if (Schema::hasTable('role_has_permissions')) DB::table('role_has_permissions')->where('permission_id', $id)->delete();
                if (Schema::hasTable('model_has_permissions')) DB::table('model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
            Cache::forget('spatie.permission.cache');
        }
    }

    private function grantSetupPermission(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) return;
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
        if (! $permissionId) return;
        $roles = DB::table('roles')->whereIn('name', ['admin', 'administrator', 'super-admin', 'hr', 'hr_head', 'payroll']);
        if (Schema::hasColumn('roles', 'is_employee_role')) $roles->where('is_employee_role', false);
        foreach ($roles->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }
    }
};
