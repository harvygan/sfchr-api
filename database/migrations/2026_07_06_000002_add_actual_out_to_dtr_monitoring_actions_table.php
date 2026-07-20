<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dtr_monitoring_actions') || Schema::hasColumn('dtr_monitoring_actions', 'actual_out')) {
            return;
        }

        Schema::table('dtr_monitoring_actions', function (Blueprint $table) {
            $table->time('actual_out')->nullable()->after('remarks');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dtr_monitoring_actions') || ! Schema::hasColumn('dtr_monitoring_actions', 'actual_out')) {
            return;
        }

        Schema::table('dtr_monitoring_actions', function (Blueprint $table) {
            $table->dropColumn('actual_out');
        });
    }
};
