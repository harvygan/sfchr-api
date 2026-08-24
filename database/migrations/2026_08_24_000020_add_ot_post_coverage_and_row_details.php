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
        if (! Schema::hasTable('emotadd')) {
            return;
        }

        Schema::table('emotadd', function (Blueprint $table): void {
            if (! Schema::hasColumn('emotadd', 'basedatefr')) {
                $table->date('basedatefr')->nullable();
            }

            if (! Schema::hasColumn('emotadd', 'basedateto')) {
                $table->date('basedateto')->nullable();
            }

            if (! Schema::hasColumn('emotadd', 'ot_date')) {
                $table->date('ot_date')->nullable();
            }

            if (! Schema::hasColumn('emotadd', 'ot_time_from')) {
                $table->string('ot_time_from', 8)->nullable();
            }

            if (! Schema::hasColumn('emotadd', 'ot_time_to')) {
                $table->string('ot_time_to', 8)->nullable();
            }

            if (! Schema::hasColumn('emotadd', 'ot_row_key')) {
                $table->string('ot_row_key', 120)->nullable();
            }
        });

        $this->backfillCoverageDates();
    }

    public function down(): void
    {
        if (! Schema::hasTable('emotadd')) {
            return;
        }

        Schema::table('emotadd', function (Blueprint $table): void {
            foreach (['ot_row_key', 'ot_time_to', 'ot_time_from', 'ot_date', 'basedateto', 'basedatefr'] as $column) {
                if (Schema::hasColumn('emotadd', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function backfillCoverageDates(): void
    {
        if (! Schema::hasColumn('emotadd', 'basedatefr') || ! Schema::hasColumn('emotadd', 'basedateto')) {
            return;
        }

        DB::table('emotadd')
            ->whereNull('basedatefr')
            ->whereNull('basedateto')
            ->orderBy('id')
            ->get(['id', 'monot', 'yrot', 'typeot'])
            ->each(function ($row): void {
                $month = (int) ($row->monot ?? 0);
                $year = (int) ($row->yrot ?? 0);
                $cutoff = (string) ($row->typeot ?? '');

                if ($month < 1 || $month > 12 || $year < 2000) {
                    return;
                }

                if ($cutoff === '1') {
                    $startMonth = $month - 1;
                    $startYear = $year;
                    if ($startMonth < 1) {
                        $startMonth = 12;
                        $startYear--;
                    }
                    $start = new DateTime(sprintf('%04d-%02d-26', $startYear, $startMonth));
                    $end = (clone $start)->modify('+15 days');
                } elseif ($cutoff === '2') {
                    $start = new DateTime(sprintf('%04d-%02d-11', $year, $month));
                    $end = (clone $start)->modify('+15 days');
                } else {
                    $start = new DateTime(sprintf('%04d-%02d-01', $year, $month));
                    $end = new DateTime(sprintf('%04d-%02d-%02d', $year, $month, cal_days_in_month(CAL_GREGORIAN, $month, $year)));
                }

                DB::table('emotadd')->where('id', $row->id)->update([
                    'basedatefr' => $start->format('Y-m-d'),
                    'basedateto' => $end->format('Y-m-d'),
                ]);
            });
    }
};
