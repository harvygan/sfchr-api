<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('benefit') && ! Schema::hasColumn('benefit', 'per_day_half_day_mode')) {
            Schema::table('benefit', function (Blueprint $table) {
                $table->string('per_day_half_day_mode', 20)
                    ->default('half')
                    ->after('computation_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('benefit') && Schema::hasColumn('benefit', 'per_day_half_day_mode')) {
            Schema::table('benefit', function (Blueprint $table) {
                $table->dropColumn('per_day_half_day_mode');
            });
        }
    }
};
