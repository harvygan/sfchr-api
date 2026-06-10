<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('emsched')) {
            Schema::table('emsched', function (Blueprint $table): void {
                if (! Schema::hasColumn('emsched', 'effective_date')) {
                    $column = $table->date('effective_date')->nullable();
                    if (Schema::hasColumn('emsched', 'soutot')) {
                        $column->after('soutot');
                    }
                }

                if (! Schema::hasColumn('emsched', 'end_date')) {
                    $column = $table->date('end_date')->nullable();
                    if (Schema::hasColumn('emsched', 'effective_date')) {
                        $column->after('effective_date');
                    }
                }
            });
        }

        if (! Schema::hasTable('attendance_settings')) {
            Schema::create('attendance_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('setting_key')->unique();
                $table->string('setting_value')->nullable();
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        $existingGrace = DB::table('attendance_settings')
            ->where('setting_key', 'dtr_late_grace_minutes')
            ->first();

        if ($existingGrace) {
            DB::table('attendance_settings')
                ->where('setting_key', 'dtr_late_grace_minutes')
                ->update([
                    'setting_value' => $existingGrace->setting_value ?? '0',
                    'description' => 'Global grace period in minutes before AM/PM time-in is counted as late.',
                    'updated_at' => now(),
                ]);
        } else {
            DB::table('attendance_settings')->insert([
                'setting_key' => 'dtr_late_grace_minutes',
                'setting_value' => '0',
                'description' => 'Global grace period in minutes before AM/PM time-in is counted as late.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_settings');

        if (Schema::hasTable('emsched')) {
            Schema::table('emsched', function (Blueprint $table): void {
                if (Schema::hasColumn('emsched', 'end_date')) {
                    $table->dropColumn('end_date');
                }

                if (Schema::hasColumn('emsched', 'effective_date')) {
                    $table->dropColumn('effective_date');
                }
            });
        }
    }
};
