<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payrelease', function (Blueprint $table) {
            $table->index(['lmnth', 'lyr', 'payprd', 'onhold', 'emid'], 'idx_payrelease_period_hold_employee');
            $table->index(['lmnth', 'lyr', 'payprd', 'paytype', 'payid'], 'idx_payrelease_period_type_payid');
        });

        Schema::table('payreleasenet', function (Blueprint $table) {
            $table->unique(['emid', 'lmnth', 'lyr', 'payprd'], 'uq_payreleasenet_employee_period');
        });
    }

    public function down(): void
    {
        Schema::table('payrelease', function (Blueprint $table) {
            $table->dropIndex('idx_payrelease_period_hold_employee');
            $table->dropIndex('idx_payrelease_period_type_payid');
        });

        Schema::table('payreleasenet', function (Blueprint $table) {
            $table->dropUnique('uq_payreleasenet_employee_period');
        });
    }
};
