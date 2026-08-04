<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payrelease')) return;
        Schema::table('payrelease', function (Blueprint $table) {
            if (!Schema::hasColumn('payrelease', 'payroll_run_key')) $table->string('payroll_run_key', 180)->nullable()->index('payrelease_run_key_idx');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('payrelease') || !Schema::hasColumn('payrelease', 'payroll_run_key')) return;
        Schema::table('payrelease', function (Blueprint $table) {
            $table->dropIndex('payrelease_run_key_idx');
            $table->dropColumn('payroll_run_key');
        });
    }
};
