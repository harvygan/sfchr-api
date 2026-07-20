<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('travel_passes') || Schema::hasColumn('travel_passes', 'allowance_type')) {
            return;
        }

        Schema::table('travel_passes', function (Blueprint $table) {
            $table->string('allowance_type', 30)->nullable()->after('purpose')->index('travel_pass_allowance_type_idx');
            $table->decimal('allowance_rate', 12, 2)->default(0)->after('allowance_type');
            $table->decimal('allowance_days', 6, 2)->nullable()->after('allowance_rate');
            $table->decimal('allowance_amount', 12, 2)->default(0)->after('allowance_days');
            $table->text('allowance_remarks')->nullable()->after('allowance_amount');
            $table->boolean('is_payrollable')->default(false)->after('allowance_remarks')->index('travel_pass_payrollable_idx');
            $table->decimal('approved_allowance_amount', 12, 2)->nullable()->after('is_payrollable');
            $table->text('allowance_approval_remarks')->nullable()->after('approved_allowance_amount');
            $table->unsignedInteger('allowance_approved_by')->nullable()->after('allowance_approval_remarks')->index('travel_pass_allowance_approved_by_idx');
            $table->timestamp('allowance_approved_at')->nullable()->after('allowance_approved_by');
            $table->boolean('allowance_applied_to_payroll')->default(false)->after('allowance_approved_at')->index('travel_pass_allowance_applied_idx');
            $table->unsignedInteger('allowance_payroll_id')->nullable()->after('allowance_applied_to_payroll')->index('travel_pass_allowance_payroll_idx');
            $table->unsignedInteger('allowance_payrelease_id')->nullable()->after('allowance_payroll_id')->index('travel_pass_allowance_payrelease_idx');
            $table->timestamp('allowance_applied_at')->nullable()->after('allowance_payrelease_id');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('travel_passes') || !Schema::hasColumn('travel_passes', 'allowance_type')) {
            return;
        }

        Schema::table('travel_passes', function (Blueprint $table) {
            $table->dropIndex('travel_pass_allowance_type_idx');
            $table->dropIndex('travel_pass_payrollable_idx');
            $table->dropIndex('travel_pass_allowance_approved_by_idx');
            $table->dropIndex('travel_pass_allowance_applied_idx');
            $table->dropIndex('travel_pass_allowance_payroll_idx');
            $table->dropIndex('travel_pass_allowance_payrelease_idx');
            $table->dropColumn([
                'allowance_type',
                'allowance_rate',
                'allowance_days',
                'allowance_amount',
                'allowance_remarks',
                'is_payrollable',
                'approved_allowance_amount',
                'allowance_approval_remarks',
                'allowance_approved_by',
                'allowance_approved_at',
                'allowance_applied_to_payroll',
                'allowance_payroll_id',
                'allowance_payrelease_id',
                'allowance_applied_at',
            ]);
        });
    }
};
