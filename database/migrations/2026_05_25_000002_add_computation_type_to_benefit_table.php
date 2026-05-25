<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('benefit') && ! Schema::hasColumn('benefit', 'computation_type')) {
            Schema::table('benefit', function (Blueprint $table) {
                $table->string('computation_type', 30)->default('fixed')->after('ratebeni');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('benefit') && Schema::hasColumn('benefit', 'computation_type')) {
            Schema::table('benefit', function (Blueprint $table) {
                $table->dropColumn('computation_type');
            });
        }
    }
};
