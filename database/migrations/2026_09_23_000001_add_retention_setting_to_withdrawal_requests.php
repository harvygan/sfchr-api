<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('employee_retention_withdrawal_requests')
            || Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id')) {
            return;
        }

        Schema::table('employee_retention_withdrawal_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('retention_setting_id')
                ->nullable()
                ->after('employee_id')
                ->index('erwr_retention_setting_idx');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('employee_retention_withdrawal_requests')
            || !Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id')) {
            return;
        }

        Schema::table('employee_retention_withdrawal_requests', function (Blueprint $table): void {
            $table->dropIndex('erwr_retention_setting_idx');
            $table->dropColumn('retention_setting_id');
        });
    }
};
