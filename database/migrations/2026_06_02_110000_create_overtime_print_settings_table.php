<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overtime_print_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('branch_id')->unique('otps_branch_uidx');
            $table->string('request_template_type', 30)->default('template_a');
            $table->unsignedTinyInteger('request_copy_count')->default(4);
            $table->unsignedTinyInteger('claim_copy_count')->default(2);
            $table->string('company_name')->nullable();
            $table->string('company_address', 500)->nullable();
            $table->string('company_contact')->nullable();
            $table->string('company_email')->nullable();
            $table->boolean('show_logo')->default(true);
            $table->boolean('auto_print')->default(false);
            $table->string('request_approved_by_name')->nullable();
            $table->string('request_approved_by_position')->nullable();
            $table->string('claim_approved_by_name')->nullable();
            $table->string('claim_approved_by_position')->nullable();
            $table->text('footer_notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach ($this->permissions() as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                array_merge($permission, ['guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now])
            );
        }
        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_print_settings');
        DB::table('permissions')->whereIn('name', array_column($this->permissions(), 'name'))->delete();
        Cache::forget('spatie.permission.cache');
    }

    private function permissions(): array
    {
        return [
            ['name' => 'employee overtime request print', 'fname' => 'Print Own Overtime Request', 'sub_name' => 'Overtime Request', 'group' => 'overtime-request', 'sub_group' => 'Permission'],
            ['name' => 'employee overtime claim print', 'fname' => 'Print Own Overtime Claim', 'sub_name' => 'Overtime Claim', 'group' => 'overtime-claim', 'sub_group' => 'Permission'],
            ['name' => 'transaction overtime request print', 'fname' => 'Print Overtime Request', 'sub_name' => 'Overtime Request', 'group' => 'overtime-request', 'sub_group' => 'Permission'],
            ['name' => 'transaction overtime claim print', 'fname' => 'Print Overtime Claim', 'sub_name' => 'Overtime Claim', 'group' => 'overtime-claim', 'sub_group' => 'Permission'],
            ['name' => 'report overtime request print', 'fname' => 'Print Overtime Request Report', 'sub_name' => 'Overtime Request', 'group' => 'reports', 'sub_group' => 'Permission'],
            ['name' => 'report overtime claim print', 'fname' => 'Print Overtime Claim Report', 'sub_name' => 'Overtime Claim', 'group' => 'reports', 'sub_group' => 'Permission'],
            ['name' => 'overtime print settings manage', 'fname' => 'Manage Overtime Print Settings', 'sub_name' => 'Overtime', 'group' => 'overtime', 'sub_group' => 'Permission'],
        ];
    }
};
