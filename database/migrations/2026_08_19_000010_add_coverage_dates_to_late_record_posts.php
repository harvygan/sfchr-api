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
        if (! Schema::hasTable('laterecordpost')) {
            return;
        }

        // This legacy table used a zero-date default. Modern MariaDB refuses
        // every ALTER TABLE while that invalid default is still present.
        if (Schema::hasColumn('laterecordpost', 'postdate')
            && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE laterecordpost ALTER COLUMN postdate DROP DEFAULT');
        }

        Schema::table('laterecordpost', function (Blueprint $table): void {
            if (! Schema::hasColumn('laterecordpost', 'basedatefr')) {
                $table->date('basedatefr')->nullable()->after('postype');
            }

            if (! Schema::hasColumn('laterecordpost', 'basedateto')) {
                $table->date('basedateto')->nullable()->after('basedatefr');
            }
        });

        $this->backfillSalaryPostCoverage();
    }

    public function down(): void
    {
        if (! Schema::hasTable('laterecordpost')) {
            return;
        }

        Schema::table('laterecordpost', function (Blueprint $table): void {
            if (Schema::hasColumn('laterecordpost', 'basedateto')) {
                $table->dropColumn('basedateto');
            }

            if (Schema::hasColumn('laterecordpost', 'basedatefr')) {
                $table->dropColumn('basedatefr');
            }
        });
    }

    private function backfillSalaryPostCoverage(): void
    {
        if (! Schema::hasTable('emlatededuc')
            || ! Schema::hasColumn('emlatededuc', 'basedatefr')
            || ! Schema::hasColumn('emlatededuc', 'basedateto')) {
            return;
        }

        DB::table('laterecordpost')
            ->where('crtype', 1)
            ->whereNull('basedatefr')
            ->orderBy('id')
            ->get(['id', 'emid', 'recmon', 'recyr', 'rtype'])
            ->each(function ($post): void {
                $coverage = DB::table('emlatededuc')
                    ->where('emdtrid', (string) $post->emid)
                    ->where('paymon', (string) $post->recmon)
                    ->where('payyr', (string) $post->recyr)
                    ->where('paytype', (string) $post->rtype)
                    ->whereNotNull('basedatefr')
                    ->whereNotNull('basedateto')
                    ->orderByDesc('basedateto')
                    ->first(['basedatefr', 'basedateto']);

                if ($coverage) {
                    DB::table('laterecordpost')->where('id', $post->id)->update([
                        'basedatefr' => $coverage->basedatefr,
                        'basedateto' => $coverage->basedateto,
                    ]);
                }
            });
    }
};
