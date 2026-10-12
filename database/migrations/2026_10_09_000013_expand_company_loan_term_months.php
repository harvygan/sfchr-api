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
        if (! Schema::hasTable('company_loan_requests')) {
            return;
        }

        Schema::table('company_loan_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('company_loan_requests', 'requested_term_months')) {
                $table->unsignedInteger('requested_term_months')->change();
            }
            if (Schema::hasColumn('company_loan_requests', 'approved_term_months')) {
                $table->unsignedInteger('approved_term_months')->nullable()->change();
            }
        });

        // The payroll loan record is the legacy source of truth after HR
        // approves a Company Loan. Its original signed SMALLINT would cap
        // valid long-term requests at 32,767 months.
        if (Schema::hasTable('emloan') && Schema::hasColumn('emloan', 'nomnth')) {
            Schema::table('emloan', function (Blueprint $table): void {
                $table->unsignedInteger('nomnth')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('company_loan_requests')) {
            return;
        }

        $hasLongTerm = (int) DB::table('company_loan_requests')
            ->where('requested_term_months', '>', 65535)
            ->orWhere('approved_term_months', '>', 65535)
            ->count() > 0;

        if ($hasLongTerm) {
            return;
        }

        Schema::table('company_loan_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('company_loan_requests', 'requested_term_months')) {
                $table->unsignedSmallInteger('requested_term_months')->change();
            }
            if (Schema::hasColumn('company_loan_requests', 'approved_term_months')) {
                $table->unsignedSmallInteger('approved_term_months')->nullable()->change();
            }
        });

        if (Schema::hasTable('emloan') && Schema::hasColumn('emloan', 'nomnth')
            && ! DB::table('emloan')->where('nomnth', '>', 32767)->exists()) {
            Schema::table('emloan', function (Blueprint $table): void {
                $table->smallInteger('nomnth')->nullable()->change();
            });
        }
    }
};
