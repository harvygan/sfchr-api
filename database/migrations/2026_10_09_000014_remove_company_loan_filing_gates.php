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
        if (Schema::hasTable('company_loan_requests') && Schema::hasColumn('company_loan_requests', 'filing_gate_status')) {
            $released = ['filing_gate_status' => 'actionable'];
            if (Schema::hasColumn('company_loan_requests', 'hold_reason')) {
                $released['hold_reason'] = null;
            }
            if (Schema::hasColumn('company_loan_requests', 'released_at')) {
                $released['released_at'] = now();
            }
            DB::table('company_loan_requests')
                ->where('filing_gate_status', 'held')
                ->update($released);
        }

        Schema::dropIfExists('company_loan_filing_settings');
    }

    public function down(): void
    {
        if (! Schema::hasTable('company_loan_filing_settings')) {
            Schema::create('company_loan_filing_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('scope_type', 30)->default('global');
                $table->string('scope_key', 80)->unique();
                $table->string('filing_status', 20)->default('open');
                $table->string('approval_gate_status', 20)->default('open');
                $table->unsignedInteger('changed_by_user_id')->nullable();
                $table->timestamps();
            });
        }

        DB::table('company_loan_filing_settings')->updateOrInsert(
            ['scope_key' => 'global'],
            [
                'scope_type' => 'global',
                'filing_status' => 'open',
                'approval_gate_status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }
};
