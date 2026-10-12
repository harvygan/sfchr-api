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
        if (Schema::hasTable('emloan')) {
            Schema::table('emloan', function (Blueprint $table): void {
                if (Schema::hasColumn('emloan', 'loanamt')) {
                    $table->decimal('loanamt', 12, 2)->nullable()->change();
                }
                if (Schema::hasColumn('emloan', 'amortization')) {
                    $table->decimal('amortization', 12, 2)->nullable()->change();
                }
            });
        }

        if (Schema::hasTable('emloansched') && Schema::hasColumn('emloansched', 'amortization')) {
            Schema::table('emloansched', function (Blueprint $table): void {
                $table->decimal('amortization', 12, 2)->nullable()->change();
            });
        }

        if (Schema::hasTable('payrelease')) {
            Schema::table('payrelease', function (Blueprint $table): void {
                if (Schema::hasColumn('payrelease', 'eeamt')) {
                    $table->decimal('eeamt', 12, 2)->nullable()->change();
                }
                if (Schema::hasColumn('payrelease', 'eramt')) {
                    $table->decimal('eramt', 12, 2)->nullable()->change();
                }
            });
        }
    }

    public function down(): void
    {
        $maximumLegacyAmount = 999999999.99;

        if (Schema::hasTable('emloan')) {
            $safeToShrinkLoanAmounts = true;
            foreach (['loanamt', 'amortization'] as $column) {
                if (Schema::hasColumn('emloan', $column)
                    && DB::table('emloan')->where($column, '>', $maximumLegacyAmount)->exists()) {
                    $safeToShrinkLoanAmounts = false;
                }
            }

            if ($safeToShrinkLoanAmounts) {
                Schema::table('emloan', function (Blueprint $table): void {
                    if (Schema::hasColumn('emloan', 'loanamt')) {
                        $table->decimal('loanamt', 11, 2)->nullable()->change();
                    }
                    if (Schema::hasColumn('emloan', 'amortization')) {
                        $table->decimal('amortization', 11, 2)->nullable()->change();
                    }
                });
            }
        }

        if (Schema::hasTable('emloansched') && Schema::hasColumn('emloansched', 'amortization')
            && ! DB::table('emloansched')->where('amortization', '>', $maximumLegacyAmount)->exists()) {
            Schema::table('emloansched', function (Blueprint $table): void {
                $table->decimal('amortization', 11, 2)->nullable()->change();
            });
        }

        if (Schema::hasTable('payrelease')) {
            $safeToShrinkPayrollAmounts = true;
            foreach (['eeamt', 'eramt'] as $column) {
                if (Schema::hasColumn('payrelease', $column)
                    && DB::table('payrelease')->where($column, '>', $maximumLegacyAmount)->exists()) {
                    $safeToShrinkPayrollAmounts = false;
                }
            }

            if ($safeToShrinkPayrollAmounts) {
                Schema::table('payrelease', function (Blueprint $table): void {
                    if (Schema::hasColumn('payrelease', 'eeamt')) {
                        $table->decimal('eeamt', 11, 2)->nullable()->change();
                    }
                    if (Schema::hasColumn('payrelease', 'eramt')) {
                        $table->decimal('eramt', 11, 2)->nullable()->change();
                    }
                });
            }
        }
    }
};
