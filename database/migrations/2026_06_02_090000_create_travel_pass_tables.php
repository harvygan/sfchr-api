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
        Schema::create('travel_passes', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('employee_id')->index('tp_employee_idx');
            $table->unsignedInteger('branch_id')->index('tp_branch_idx');
            $table->unsignedInteger('operations_manager_employee_id')->index('tp_manager_idx');
            $table->string('driver');
            $table->string('vehicle_plate');
            $table->time('time_out');
            $table->time('time_in');
            $table->text('purpose');
            $table->string('status', 30)->default('pending')->index('tp_status_idx');
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('action_user_id')->nullable();
            $table->string('action_ip', 45)->nullable();
            $table->text('action_user_agent')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index(['operations_manager_employee_id', 'status'], 'tp_manager_status_idx');
        });

        Schema::create('travel_pass_passengers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('travel_pass_id')->index('tpp_pass_idx');
            $table->unsignedTinyInteger('sort_order')->default(1);
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('signature')->nullable();
            $table->timestamps();
            $table->unique(['travel_pass_id', 'sort_order'], 'tpp_pass_order_uidx');
        });

        Schema::create('travel_pass_print_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('branch_id')->unique('tpps_branch_uidx');
            $table->string('template_type', 30)->default('template_a');
            $table->string('company_name')->nullable();
            $table->string('company_address', 500)->nullable();
            $table->string('company_contact')->nullable();
            $table->string('company_email')->nullable();
            $table->boolean('show_logo')->default(true);
            $table->string('verified_by_name')->nullable();
            $table->string('verified_by_position')->nullable();
            $table->string('approved_by_name')->nullable();
            $table->string('approved_by_position')->nullable();
            $table->string('noted_by_name')->nullable();
            $table->string('noted_by_position')->nullable();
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
        Schema::dropIfExists('travel_pass_print_settings');
        Schema::dropIfExists('travel_pass_passengers');
        Schema::dropIfExists('travel_passes');
        DB::table('permissions')->whereIn('name', array_column($this->permissions(), 'name'))->delete();
        Cache::forget('spatie.permission.cache');
    }

    private function permissions(): array
    {
        return [
            ['name' => 'employee travel pass filing', 'fname' => 'Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'filling', 'sub_group' => 'Page'],
            ['name' => 'employee travel pass print', 'fname' => 'Print Own Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'travel-pass', 'sub_group' => 'Permission'],
            ['name' => 'employee travel pass approvals view', 'fname' => 'Travel Pass Approvals', 'sub_name' => 'Travel Pass', 'group' => 'approval', 'sub_group' => 'Page'],
            ['name' => 'employee travel pass approvals approve', 'fname' => 'Approve Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'employee travel pass approvals reject', 'fname' => 'Reject Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'transaction travel pass view', 'fname' => 'Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'transaction', 'sub_group' => 'Page'],
            ['name' => 'transaction travel pass print', 'fname' => 'Print Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'travel-pass', 'sub_group' => 'Permission'],
            ['name' => 'travel pass print settings manage', 'fname' => 'Manage Travel Pass Print Settings', 'sub_name' => 'Travel Pass', 'group' => 'travel-pass', 'sub_group' => 'Permission'],
            ['name' => 'report travel pass view', 'fname' => 'Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'reports', 'sub_group' => 'Page'],
            ['name' => 'report travel pass print', 'fname' => 'Print Travel Pass Report', 'sub_name' => 'Travel Pass', 'group' => 'reports', 'sub_group' => 'Permission'],
        ];
    }
};
