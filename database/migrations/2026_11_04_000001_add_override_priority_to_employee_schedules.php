<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('emsched') && ! Schema::hasColumn('emsched', 'override_priority')) {
            Schema::table('emsched', function (Blueprint $table): void {
                // Zero preserves precedence of all existing historical schedules.
                $table->unsignedBigInteger('override_priority')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('emsched', 'override_priority')) {
            Schema::table('emsched', fn (Blueprint $table) => $table->dropColumn('override_priority'));
        }
    }
};
