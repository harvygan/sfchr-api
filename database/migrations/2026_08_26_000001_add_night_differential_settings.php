<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('attendance_settings')) {
            $settings = [
                'night_diff_enabled' => ['1', 'Enable automatic night shift differential calculation.'],
                'night_diff_start_time' => ['22:00', 'Night differential start time.'],
                'night_diff_end_time' => ['05:00', 'Night differential end time.'],
                'night_diff_rate_percent' => ['10', 'Night differential premium percentage.'],
            ];

            foreach ($settings as $key => [$value, $description]) {
                DB::table('attendance_settings')->updateOrInsert(
                    ['setting_key' => $key],
                    ['setting_value' => $value, 'description' => $description, 'updated_at' => now(), 'created_at' => now()]
                );
            }
        }

        if (Schema::hasTable('benefit') && ! DB::table('benefit')->where('code', 'NSD')->exists()) {
            DB::table('benefit')->insert([
                'code' => 'NSD',
                'name' => 'Night Shift Differential',
                'contri' => 0,
                'tax' => 0,
                'typebeni' => 1,
                'ratebeni' => 10,
                'ssscon' => 0,
                'computation_type' => 'fixed',
                'per_day_half_day_mode' => 'half',
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('attendance_settings')) {
            DB::table('attendance_settings')->whereIn('setting_key', [
                'night_diff_enabled',
                'night_diff_start_time',
                'night_diff_end_time',
                'night_diff_rate_percent',
            ])->delete();
        }

        if (Schema::hasTable('benefit')) {
            DB::table('benefit')->where('code', 'NSD')->delete();
        }
    }
};
