<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('salarygrade') && Schema::hasColumn('salarygrade', 'mnamt')) {
            Schema::table('salarygrade', function (Blueprint $table): void {
                $table->decimal('mnamt', 11, 4)->nullable()->default(0)->change();
            });
        }

        if (Schema::hasTable('emlatededuc') && Schema::hasColumn('emlatededuc', 'crsalmn')) {
            Schema::table('emlatededuc', function (Blueprint $table): void {
                $table->decimal('crsalmn', 11, 4)->nullable()->default(0)->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('salarygrade') && Schema::hasColumn('salarygrade', 'mnamt')) {
            Schema::table('salarygrade', function (Blueprint $table): void {
                $table->decimal('mnamt', 11, 2)->nullable()->default(0)->change();
            });
        }

        if (Schema::hasTable('emlatededuc') && Schema::hasColumn('emlatededuc', 'crsalmn')) {
            Schema::table('emlatededuc', function (Blueprint $table): void {
                $table->decimal('crsalmn', 11, 2)->nullable()->default(0)->change();
            });
        }
    }
};
