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

        $settings = [
            'dtr_undertime_grace_minutes' => ['0', 'Global grace period in minutes before AM/PM time-out is counted as undertime.'],
        ];

        foreach ($settings as $key => [$default, $description]) {
            DB::table('attendance_settings')->updateOrInsert(
                ['setting_key' => $key],
                [
                    'setting_value' => DB::table('attendance_settings')->where('setting_key', $key)->value('setting_value') ?? $default,
                    'description' => $description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('attendance_settings')) {
            DB::table('attendance_settings')
                ->where('setting_key', 'dtr_undertime_grace_minutes')
                ->delete();
        }
    }
};
