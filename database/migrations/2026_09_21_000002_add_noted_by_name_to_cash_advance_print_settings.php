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
        if (! Schema::hasTable('cash_advance_print_settings')) {
            return;
        }

        Schema::table('cash_advance_print_settings', function (Blueprint $table): void {
            $table->string('noted_by_name')->nullable();
        });

        DB::table('cash_advance_print_settings')->update([
            'noted_by_name' => 'AR. ARMANDO S. TAN / EDINA L. TAN',
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('cash_advance_print_settings')) {
            return;
        }

        Schema::table('cash_advance_print_settings', function (Blueprint $table): void {
            $table->dropColumn('noted_by_name');
        });
    }
};
