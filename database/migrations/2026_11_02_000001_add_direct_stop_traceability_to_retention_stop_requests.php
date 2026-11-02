<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_retention_stop_requests')) {
            return;
        }

        if (! Schema::hasColumn('employee_retention_stop_requests', 'origin')) {
            Schema::table('employee_retention_stop_requests', function (Blueprint $table): void {
                $table->string('origin', 30)->nullable()->after('status')->index('ersr_origin_idx');
            });
        }

        if (! Schema::hasColumn('employee_retention_stop_requests', 'direct_actor_user_id')) {
            Schema::table('employee_retention_stop_requests', function (Blueprint $table): void {
                $table->unsignedInteger('direct_actor_user_id')->nullable()->after('origin')->index('ersr_direct_actor_idx');
            });
        }
    }

    public function down(): void
    {
        // Retention stop audit data is forward-only and must not be removed by rollback.
    }
};
