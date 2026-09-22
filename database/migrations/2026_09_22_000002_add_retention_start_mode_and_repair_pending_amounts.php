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
        if (Schema::hasTable('employee_retention_requests')
            && ! Schema::hasColumn('employee_retention_requests', 'start_period_mode')) {
            Schema::table('employee_retention_requests', function (Blueprint $table): void {
                $table->string('start_period_mode', 20)->default('automatic')->after('start_pay_period');
            });
        }

        $this->repairPendingFixedSchedules();
    }

    public function down(): void
    {
        if (Schema::hasTable('employee_retention_requests')
            && Schema::hasColumn('employee_retention_requests', 'start_period_mode')) {
            Schema::table('employee_retention_requests', function (Blueprint $table): void {
                $table->dropColumn('start_period_mode');
            });
        }
    }

    private function repairPendingFixedSchedules(): void
    {
        if (! Schema::hasTable('employee_retention_settings')
            || ! Schema::hasTable('employee_retention_schedules')) {
            return;
        }

        $settings = DB::table('employee_retention_settings')
            ->select(['id', 'deduction_amount', 'deduction_method', 'deduction_type', 'retention_request_id'])
            ->where('status', 'active')
            ->get()
            ->filter(static fn (object $setting): bool => ($setting->deduction_method ?: $setting->deduction_type) === 'fixed_amount');

        foreach ($settings as $setting) {
            $amount = round((float) $setting->deduction_amount, 2);
            if ($amount <= 0) {
                continue;
            }

            $pendingQuery = DB::table('employee_retention_schedules')
                ->where('employee_retention_setting_id', (int) $setting->id)
                ->whereIn('status', ['pending', 'reversed']);

            $pendingQuery->update([
                'scheduled_amount' => $amount,
                'updated_at' => now(),
            ]);

            // Requests that have not posted any installment yet can safely
            // have their authorized total brought in line with the corrected
            // per-cut-off schedule. Posted history is left untouched.
            if (Schema::hasTable('employee_retention_requests')
                && (int) $setting->retention_request_id > 0
                && ! DB::table('employee_retention_schedules')
                    ->where('employee_retention_setting_id', (int) $setting->id)
                    ->where('status', 'deducted')
                    ->exists()) {
                $count = DB::table('employee_retention_schedules')
                    ->where('employee_retention_setting_id', (int) $setting->id)
                    ->count();
                DB::table('employee_retention_requests')
                    ->where('id', (int) $setting->retention_request_id)
                    ->update([
                        'total_amount' => round($count * $amount, 2),
                        'updated_at' => now(),
                    ]);
            }
        }
    }
};
