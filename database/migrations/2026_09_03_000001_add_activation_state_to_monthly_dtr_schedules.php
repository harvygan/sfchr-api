<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('schedspecial', 'is_active')) {
            Schema::table('schedspecial', function (Blueprint $table): void {
                // Existing monthly overrides remain active after deployment.
                $table->boolean('is_active')->default(true)->after('initialized_from_weekly_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('schedspecial', 'is_active')) {
            Schema::table('schedspecial', function (Blueprint $table): void {
                $table->dropColumn('is_active');
            });
        }
    }
};
