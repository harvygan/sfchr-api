<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'view employee face enrollments' => ['fname' => 'Face Enrollment Management', 'sub_name' => 'Face Enrollment', 'group' => 'employee', 'sub_group' => 'Page', 'permission_context' => 'admin'],
        'approve employee face enrollments' => ['fname' => 'Approve Face Enrollment', 'sub_name' => 'Face Enrollment', 'group' => 'employee', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
        'reject employee face enrollments' => ['fname' => 'Reject Face Enrollment', 'sub_name' => 'Face Enrollment', 'group' => 'employee', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
        'reset employee face enrollments' => ['fname' => 'Reset Face Enrollment', 'sub_name' => 'Face Enrollment', 'group' => 'employee', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('employee_face_enrollments')) {
            Schema::create('employee_face_enrollments', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('employee_id')->unique();
                $table->string('status', 32)->default('not_enrolled')->index();
                $table->longText('encrypted_template')->nullable();
                $table->string('model_version', 160)->nullable();
                $table->string('privacy_notice_version', 40)->nullable();
                $table->dateTime('consented_at')->nullable();
                $table->dateTime('submitted_at')->nullable();
                $table->dateTime('reviewed_at')->nullable();
                $table->unsignedBigInteger('reviewer_user_id')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('employee_face_enrollment_audits')) {
            Schema::create('employee_face_enrollment_audits', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('employee_id')->index();
                $table->unsignedBigInteger('enrollment_id')->nullable()->index();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('action', 40);
                $table->text('reason')->nullable();
                $table->json('details')->nullable();
                $table->dateTime('created_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('mobile_face_challenges')) {
            Schema::create('mobile_face_challenges', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->unsignedInteger('employee_id')->index();
                $table->unsignedBigInteger('mobile_token_id')->index();
                $table->string('purpose', 24);
                $table->string('attendance_action', 8)->nullable();
                $table->string('attendance_request_id', 128)->nullable();
                $table->string('direction', 24);
                $table->dateTime('expires_at')->index();
                $table->dateTime('used_at')->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->index(['employee_id', 'attendance_request_id'], 'mfc_employee_request_idx');
            });
        }

        if (! Schema::hasTable('mobile_face_verifications')) {
            Schema::create('mobile_face_verifications', function (Blueprint $table): void {
                $table->id();
                $table->uuid('challenge_id')->unique();
                $table->unsignedInteger('employee_id')->index();
                $table->unsignedBigInteger('mobile_token_id')->index();
                $table->string('attendance_action', 8);
                $table->string('attendance_request_id', 128)->index();
                $table->char('proof_hash', 64)->unique();
                $table->dateTime('expires_at')->index();
                $table->dateTime('consumed_at')->nullable();
                $table->dateTime('created_at')->useCurrent();
            });
        }

        $this->registerPermissions();
    }

    public function down(): void
    {
        foreach (['mobile_face_verifications', 'mobile_face_challenges', 'employee_face_enrollment_audits', 'employee_face_enrollments'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Face biometric records exist; this migration cannot be rolled back while they are present.');
            }
        }
        $ids = Schema::hasTable('permissions')
            ? DB::table('permissions')->where('guard_name', 'web')->whereIn('name', array_keys(self::PERMISSIONS))->pluck('id')
            : collect();
        foreach (['role_has_permissions', 'model_has_permissions'] as $table) {
            if (Schema::hasTable($table) && $ids->isNotEmpty()) {
                DB::table($table)->whereIn('permission_id', $ids)->delete();
            }
        }
        if (Schema::hasTable('permissions') && $ids->isNotEmpty()) {
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }

        Schema::dropIfExists('mobile_face_verifications');
        Schema::dropIfExists('mobile_face_challenges');
        Schema::dropIfExists('employee_face_enrollment_audits');
        Schema::dropIfExists('employee_face_enrollments');
        Cache::forget('spatie.permission.cache');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function registerPermissions(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        foreach (self::PERMISSIONS as $name => $metadata) {
            $payload = ['guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()];
            foreach ($metadata as $column => $value) {
                if (Schema::hasColumn('permissions', $column)) {
                    $payload[$column] = $value;
                }
            }
            DB::table('permissions')->updateOrInsert(['name' => $name, 'guard_name' => 'web'], $payload);
        }
        Cache::forget('spatie.permission.cache');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
