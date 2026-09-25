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
        if (!Schema::hasTable('retention_print_settings')) {
            return;
        }

        if (!Schema::hasColumn('retention_print_settings', 'rrf_noted_by_name')) {
            Schema::table('retention_print_settings', function (Blueprint $table): void {
                $table->string('rrf_noted_by_name')
                    ->nullable()
                    ->default('AR. ARMANDO S. TAN / EDINA L. TAN')
                    ->after('rrf_noted_by_label');
            });
        }

        if (Schema::hasColumn('retention_print_settings', 'default_noted_by')) {
            DB::statement("UPDATE retention_print_settings SET rrf_noted_by_name = COALESCE(NULLIF(default_noted_by, ''), 'AR. ARMANDO S. TAN / EDINA L. TAN') WHERE rrf_noted_by_name IS NULL OR rrf_noted_by_name = ''");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('retention_print_settings') && Schema::hasColumn('retention_print_settings', 'rrf_noted_by_name')) {
            Schema::table('retention_print_settings', function (Blueprint $table): void {
                $table->dropColumn('rrf_noted_by_name');
            });
        }
    }
};
