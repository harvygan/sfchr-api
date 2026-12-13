<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('travel_passes', function (Blueprint $table): void {
            $table->unsignedInteger('president_approver_employee_id')->nullable()->after('department_approver_employee_id')->index('tp_president_approver_idx');
        });
    }

    public function down(): void
    {
        Schema::table('travel_passes', function (Blueprint $table): void {
            $table->dropIndex('tp_president_approver_idx');
            $table->dropColumn('president_approver_employee_id');
        });
    }
};