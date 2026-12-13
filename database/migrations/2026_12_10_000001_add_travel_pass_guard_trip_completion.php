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
        Schema::table('travel_passes', function (Blueprint $table): void {
            $table->time('time_in')->nullable()->change();
            $table->time('time_out')->nullable()->change();
            $table->time('time_of_travel')->nullable()->after('travel_date');
            $table->string('destination', 500)->nullable()->after('time_of_travel');

            $table->string('guard_log_status', 20)->default('pending')->index('tp_guard_log_status_idx');
            $table->date('trip_out_date')->nullable();
            $table->time('trip_out_time')->nullable();
            $table->decimal('trip_out_meter_reading', 12, 2)->nullable();
            $table->decimal('trip_out_fuel_amount', 12, 2)->nullable();
            $table->unsignedInteger('trip_out_guard_employee_id')->nullable()->index('tp_trip_out_guard_idx');
            $table->date('trip_in_date')->nullable();
            $table->time('trip_in_time')->nullable();
            $table->decimal('trip_in_meter_reading', 12, 2)->nullable();
            $table->decimal('trip_in_fuel_amount', 12, 2)->nullable();
            $table->unsignedInteger('trip_in_guard_employee_id')->nullable()->index('tp_trip_in_guard_idx');
            $table->text('guard_log_remarks')->nullable();
            $table->unsignedBigInteger('guard_log_saved_by')->nullable();
            $table->dateTime('guard_log_saved_at')->nullable();
            $table->unsignedBigInteger('guard_log_submitted_by')->nullable();
            $table->dateTime('guard_log_submitted_at')->nullable();
        });

        Schema::table('travel_pass_print_settings', function (Blueprint $table): void {
            $table->unsignedInteger('approver_employee_id')->nullable()->after('branch_id')->index('tpps_approver_employee_idx');
        });

        Schema::create('travel_pass_print_setting_guards', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('travel_pass_print_setting_id');
            $table->unsignedInteger('employee_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['travel_pass_print_setting_id', 'employee_id'], 'tppsg_setting_employee_uidx');
            $table->index('employee_id', 'tppsg_employee_idx');
        });
    }

    public function down(): void
    {
        if (DB::table('travel_passes')->whereNull('time_in')->orWhereNull('time_out')->exists()) {
            throw new RuntimeException('Cannot restore required legacy Travel Pass times while records contain null values.');
        }

        Schema::dropIfExists('travel_pass_print_setting_guards');

        Schema::table('travel_pass_print_settings', function (Blueprint $table): void {
            $table->dropIndex('tpps_approver_employee_idx');
            $table->dropColumn('approver_employee_id');
        });

        Schema::table('travel_passes', function (Blueprint $table): void {
            $table->dropIndex('tp_guard_log_status_idx');
            $table->dropIndex('tp_trip_out_guard_idx');
            $table->dropIndex('tp_trip_in_guard_idx');
            $table->dropColumn([
                'time_of_travel', 'destination', 'guard_log_status',
                'trip_out_date', 'trip_out_time', 'trip_out_meter_reading', 'trip_out_fuel_amount', 'trip_out_guard_employee_id',
                'trip_in_date', 'trip_in_time', 'trip_in_meter_reading', 'trip_in_fuel_amount', 'trip_in_guard_employee_id',
                'guard_log_remarks', 'guard_log_saved_by', 'guard_log_saved_at', 'guard_log_submitted_by', 'guard_log_submitted_at',
            ]);
        });

        Schema::table('travel_passes', function (Blueprint $table): void {
            $table->time('time_in')->nullable(false)->change();
            $table->time('time_out')->nullable(false)->change();
        });
    }
};