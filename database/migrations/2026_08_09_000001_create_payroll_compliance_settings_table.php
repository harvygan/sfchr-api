<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSION = 'report payroll compliance settings manage';

    public function up(): void
    {
        if (! Schema::hasTable('payroll_compliance_settings')) {
            Schema::create('payroll_compliance_settings', function (Blueprint $table) {
                $table->id();
                $table->string('company_name')->default('A&D GROUP INCORPORATED');
                $table->string('register_title')->default('Payroll Register');
                $table->unsignedTinyInteger('payout_offset_days')->default(2);
                $table->string('prepared_by_name')->nullable();
                $table->string('prepared_by_position')->nullable();
                $table->string('verified_by_name')->nullable();
                $table->string('verified_by_position')->nullable();
                $table->string('approved_by_name')->nullable();
                $table->string('approved_by_position')->nullable();
                $table->string('remarks', 500)->nullable();
                $table->boolean('show_account_number')->default(false);
                $table->boolean('show_tagging')->default(false);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->updateOrInsert(
                ['name' => self::PERMISSION, 'guard_name' => 'web'],
                [
                    'fname' => 'Manage Payroll Compliance Settings',
                    'sub_name' => 'Payroll Compliance Export',
                    'group' => 'report',
                    'sub_group' => 'Permission',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            $permissionId = DB::table('permissions')
                ->where('name', self::PERMISSION)
                ->where('guard_name', 'web')
                ->value('id');

            if ($permissionId && Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
                $roleIds = DB::table('roles')
                    ->where('guard_name', 'web')
                    ->where(function ($query) {
                        $query->where('name', 'like', '%admin%')
                            ->orWhere('name', 'like', '%super%')
                            ->orWhere('name', 'like', '%payroll%')
                            ->orWhere('name', 'like', '%hr%');
                    })
                    ->pluck('id');

                foreach ($roleIds as $roleId) {
                    DB::table('role_has_permissions')->updateOrInsert([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        }

        $this->clearPermissionCache();
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_compliance_settings');

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')
                ->where('name', self::PERMISSION)
                ->where('guard_name', 'web')
                ->delete();
        }

        $this->clearPermissionCache();
    }

    private function clearPermissionCache(): void
    {
        if (Schema::hasTable('cache')) {
            DB::table('cache')->where('key', 'like', '%spatie.permission.cache%')->delete();
        }
    }
};
