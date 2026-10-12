<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['name' => 'report company loans view', 'fname' => 'Company Loan Request Report', 'sub_name' => 'Company Loans', 'group' => 'reports', 'sub_group' => 'Page'],
        ['name' => 'company loans print', 'fname' => 'Print Company Loan Request Form', 'sub_name' => 'Company Loans', 'group' => 'company-loans', 'sub_group' => 'Permission'],
        ['name' => 'company loans print settings manage', 'fname' => 'Manage Company Loan Print Settings', 'sub_name' => 'Company Loans', 'group' => 'company-loans', 'sub_group' => 'Permission'],
    ];

    public function up(): void
    {
        Schema::create('company_loan_print_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('company_name')->nullable();
            $table->string('company_address', 500)->nullable();
            $table->string('company_contact')->nullable();
            $table->string('company_email')->nullable();
            $table->boolean('show_logo')->default(true);
            $table->boolean('auto_print')->default(false);
            $table->text('footer_notes')->nullable();
            $table->string('verified_by_label')->nullable();
            $table->string('verified_by_signature_label')->nullable();
            $table->string('approved_by_label')->nullable();
            $table->string('approved_by_signature_label')->nullable();
            $table->string('noted_by_name')->nullable();
            $table->string('noted_by_label')->nullable();
            $table->string('noted_by_signature_label')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        if (Schema::hasTable('cash_advance_print_settings')
            && DB::table('cash_advance_print_settings')->exists()) {
            $cashSettings = DB::table('cash_advance_print_settings')->orderBy('id')->first();
            DB::table('company_loan_print_settings')->insert([
                'company_name' => $cashSettings->company_name,
                'company_address' => $cashSettings->company_address,
                'company_contact' => $cashSettings->company_contact,
                'company_email' => $cashSettings->company_email,
                'show_logo' => $cashSettings->show_logo,
                'auto_print' => $cashSettings->auto_print,
                'footer_notes' => $cashSettings->footer_notes,
                'verified_by_label' => $cashSettings->verified_by_label ?? 'HR/PAYROLL TEAM',
                'verified_by_signature_label' => $cashSettings->verified_by_signature_label ?? 'Signature Over Printed Name',
                'approved_by_label' => 'DEPARTMENT APPROVER',
                'approved_by_signature_label' => $cashSettings->approved_by_signature_label ?? 'Signature Over Printed Name',
                'noted_by_name' => $cashSettings->noted_by_name ?? 'AR. ARMANDO S. TAN / EDINA L. TAN',
                'noted_by_label' => 'PRESIDENT/VICE PRESIDENT',
                'noted_by_signature_label' => $cashSettings->noted_by_signature_label ?? 'Signature Over Printed Name',
                'created_by' => $cashSettings->created_by ?? null,
                'updated_by' => $cashSettings->updated_by ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('permissions')) {
            foreach (self::PERMISSIONS as $permission) {
                $payload = $permission + ['guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()];
                if (Schema::hasColumn('permissions', 'permission_context')) {
                    $payload['permission_context'] = 'admin';
                }
                DB::table('permissions')->updateOrInsert(
                    ['name' => $permission['name'], 'guard_name' => 'web'],
                    $payload
                );
            }

            $this->copyAssignments('report cash advance view', 'report company loans view');
            $this->copyAssignments('cash advance print', 'company loans print');
            $this->copyAssignments('cash advance print settings manage', 'company loans print settings manage');
        }

        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        Schema::dropIfExists('company_loan_print_settings');

        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', array_column(self::PERMISSIONS, 'name'))
            ->pluck('id');

        if (Schema::hasTable('role_has_permissions')) {
            DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }
        if (Schema::hasTable('model_has_permissions')) {
            DB::table('model_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }

        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        Cache::forget('spatie.permission.cache');
    }

    private function copyAssignments(string $sourceName, string $targetName): void
    {
        $sourceId = DB::table('permissions')->where('name', $sourceName)->where('guard_name', 'web')->value('id');
        $targetId = DB::table('permissions')->where('name', $targetName)->where('guard_name', 'web')->value('id');
        if (! $sourceId || ! $targetId) {
            return;
        }

        if (Schema::hasTable('role_has_permissions')) {
            foreach (DB::table('role_has_permissions')->where('permission_id', $sourceId)->pluck('role_id') as $roleId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $targetId,
                    'role_id' => $roleId,
                ]);
            }
        }

        if (Schema::hasTable('model_has_permissions')) {
            foreach (DB::table('model_has_permissions')->where('permission_id', $sourceId)->get() as $assignment) {
                DB::table('model_has_permissions')->updateOrInsert([
                    'permission_id' => $targetId,
                    'model_type' => $assignment->model_type,
                    'model_id' => $assignment->model_id,
                ]);
            }
        }
    }
};
