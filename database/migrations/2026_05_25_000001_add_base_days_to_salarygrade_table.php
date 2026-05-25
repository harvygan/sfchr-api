<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('salarygrade') && ! Schema::hasColumn('salarygrade', 'base_days')) {
            Schema::table('salarygrade', function (Blueprint $table) {
                $table->decimal('base_days', 5, 2)->default(22)->after('sgamount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('salarygrade') && Schema::hasColumn('salarygrade', 'base_days')) {
            Schema::table('salarygrade', function (Blueprint $table) {
                $table->dropColumn('base_days');
            });
        }
    }
};
