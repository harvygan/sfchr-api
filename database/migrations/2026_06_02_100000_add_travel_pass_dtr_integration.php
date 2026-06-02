<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('travel_passes', function (Blueprint $table) {
            $table->date('travel_date')->nullable()->after('vehicle_plate')->index('tp_travel_date_idx');
            $table->dateTime('dtr_synced_at')->nullable()->after('action_user_agent');
        });

        Schema::table('travel_pass_passengers', function (Blueprint $table) {
            $table->unsignedInteger('employee_id')->nullable()->after('travel_pass_id')->index('tpp_employee_idx');
        });

        Schema::table('obtime', function (Blueprint $table) {
            $table->unsignedBigInteger('travel_pass_id')->nullable()->after('id')->index('obtime_travel_pass_idx');
            $table->unique(['travel_pass_id', 'dtremid'], 'obtime_travel_pass_dtr_uidx');
        });
    }

    public function down(): void
    {
        Schema::table('obtime', function (Blueprint $table) {
            $table->dropUnique('obtime_travel_pass_dtr_uidx');
            $table->dropIndex('obtime_travel_pass_idx');
            $table->dropColumn('travel_pass_id');
        });

        Schema::table('travel_pass_passengers', function (Blueprint $table) {
            $table->dropIndex('tpp_employee_idx');
            $table->dropColumn('employee_id');
        });

        Schema::table('travel_passes', function (Blueprint $table) {
            $table->dropIndex('tp_travel_date_idx');
            $table->dropColumn(['travel_date', 'dtr_synced_at']);
        });
    }
};
