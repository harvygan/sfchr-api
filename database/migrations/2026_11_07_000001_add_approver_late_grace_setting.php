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
            ['setting_key' => 'dtr_approver_late_grace_minutes'],
            [
                'setting_value' => DB::table('attendance_settings')
                    ->where('setting_key', 'dtr_approver_late_grace_minutes')
                    ->value('setting_value') ?? '30',
                'description' => 'Daily late-grace allowance for employees with the Approval permission, shared across AM/PM time-ins.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('attendance_settings')) {
            DB::table('attendance_settings')
                ->where('setting_key', 'dtr_approver_late_grace_minutes')
                ->delete();
        }
    }
};
