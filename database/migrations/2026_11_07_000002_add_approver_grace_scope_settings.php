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
            'dtr_approver_late_grace_per_day' => [
                '1',
                'Give the approver late-grace allowance once per day when enabled; otherwise share one allowance across the cutoff.',
            ],
            'dtr_approver_undertime_grace_minutes' => [
                '3',
                'Undertime-grace allowance for employees with the Approval permission; scope is controlled by dtr_approver_undertime_grace_per_day.',
            ],
            'dtr_approver_undertime_grace_per_day' => [
                '1',
                'Give the approver undertime-grace allowance once per day when enabled; otherwise share one allowance across the cutoff.',
            ],
        ];

        foreach ($settings as $key => [$defaultValue, $description]) {
            DB::table('attendance_settings')->updateOrInsert(
                ['setting_key' => $key],
                [
                    'setting_value' => DB::table('attendance_settings')
                        ->where('setting_key', $key)
                        ->value('setting_value') ?? $defaultValue,
                    'description' => $description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('attendance_settings')) {
            return;
        }

        DB::table('attendance_settings')->whereIn('setting_key', [
            'dtr_approver_late_grace_per_day',
            'dtr_approver_undertime_grace_minutes',
            'dtr_approver_undertime_grace_per_day',
        ])->delete();
    }
};
