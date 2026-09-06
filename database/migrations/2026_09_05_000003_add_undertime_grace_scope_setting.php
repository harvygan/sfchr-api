<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendance_settings')) {
            return;
        }

        DB::table('attendance_settings')->updateOrInsert(
            ['setting_key' => 'dtr_undertime_grace_per_punch'],
            [
                'setting_value' => DB::table('attendance_settings')->where('setting_key', 'dtr_undertime_grace_per_punch')->value('setting_value') ?? '1',
                'description' => 'Apply undertime grace separately to each AM/PM time-out when enabled; otherwise share it across the payroll period.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('attendance_settings')) {
            DB::table('attendance_settings')->where('setting_key', 'dtr_undertime_grace_per_punch')->delete();
        }
    }
};
