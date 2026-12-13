<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_credit_policies', function (Blueprint $table): void {
            $table->string('department_category', 24)->default('both')->after('description');
            $table->index(['department_category', 'is_active'], 'lcp_category_active_idx');
        });
    }

    public function down(): void
    {
        if (DB::table('leave_credit_policies')->where('department_category', '<>', 'both')->exists()) {
            throw new RuntimeException('Cannot remove Department Category while category-specific leave policies exist.');
        }
        Schema::table('leave_credit_policies', function (Blueprint $table): void {
            $table->dropIndex('lcp_category_active_idx');
            $table->dropColumn('department_category');
        });
    }
};
