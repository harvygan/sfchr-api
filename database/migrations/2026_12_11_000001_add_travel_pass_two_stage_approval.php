<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('travel_pass_print_settings', function (Blueprint $table): void {
            $table->unsignedInteger('president_employee_id')->nullable()->after('approver_employee_id')->index('tpps_president_employee_idx');
        });

        Schema::table('travel_passes', function (Blueprint $table): void {
            $table->boolean('two_stage_approval')->default(false)->after('department_approver_source');
            $table->dateTime('recommended_at')->nullable()->after('approved_at');
            $table->unsignedBigInteger('recommended_by_user_id')->nullable()->after('recommended_at');
        });
    }

    public function down(): void
    {
        Schema::table('travel_passes', function (Blueprint $table): void {
            $table->dropColumn(['two_stage_approval', 'recommended_at', 'recommended_by_user_id']);
        });
        Schema::table('travel_pass_print_settings', function (Blueprint $table): void {
            $table->dropIndex('tpps_president_employee_idx');
            $table->dropColumn('president_employee_id');
        });
    }
};