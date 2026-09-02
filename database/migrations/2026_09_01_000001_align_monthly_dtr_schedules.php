<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('schedspecial', 'initialized_from_weekly_at')) {
            Schema::table('schedspecial', function (Blueprint $table): void {
                $table->timestamp('initialized_from_weekly_at')->nullable()->after('lyr');
            });
        }

        if (! Schema::hasColumn('schedspecialdet', 'day_type')) {
            Schema::table('schedspecialdet', function (Blueprint $table): void {
                $table->string('day_type', 10)->nullable()->after('specdate');
            });
        }
        if (! Schema::hasColumn('schedspecialdet', 'is_overnight')) {
            Schema::table('schedspecialdet', function (Blueprint $table): void {
                $table->boolean('is_overnight')->default(false)->after('day_type');
            });
        }

        // Preserve legacy schedules that already contain real values. Fully
        // blank legacy months remain uninitialized and transparently fall
        // back to the employee's weekly schedule until HR saves the month.
        DB::table('schedspecial')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('schedspecialdet')
                    ->whereColumn('schedspecialdet.schedspec', 'schedspecial.id')
                    ->where(function ($times): void {
                        foreach (['amintime', 'amouttime', 'pmintime', 'pmouttime'] as $column) {
                            $times->orWhere(function ($value) use ($column): void {
                                $value->whereNotNull($column)->where($column, '<>', '00:00:00');
                            });
                        }
                    });
            })
            ->update(['initialized_from_weekly_at' => now()]);

        $initializedIds = DB::table('schedspecial')
            ->whereNotNull('initialized_from_weekly_at')
            ->pluck('id');

        if ($initializedIds->isNotEmpty()) {
            DB::table('schedspecialdet')
                ->whereIn('schedspec', $initializedIds)
                ->update([
                    'day_type' => DB::raw("CASE WHEN ((amintime IS NOT NULL AND amintime <> '00:00:00') OR (amouttime IS NOT NULL AND amouttime <> '00:00:00') OR (pmintime IS NOT NULL AND pmintime <> '00:00:00') OR (pmouttime IS NOT NULL AND pmouttime <> '00:00:00')) THEN 'work' ELSE 'rest' END"),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('schedspecialdet', function (Blueprint $table): void {
            $table->dropColumn(['day_type', 'is_overnight']);
        });

        Schema::table('schedspecial', function (Blueprint $table): void {
            $table->dropColumn('initialized_from_weekly_at');
        });
    }
};
