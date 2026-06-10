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
        if (Schema::hasTable('obtime') && !Schema::hasColumn('obtime', 'allowance_type')) {
            Schema::table('obtime', function (Blueprint $table) {
                $table->string('allowance_type', 30)->nullable()->after('placevisit')->index('obtime_allowance_type_idx');
                $table->decimal('allowance_rate', 12, 2)->default(0)->after('allowance_type');
                $table->decimal('allowance_days', 6, 2)->nullable()->after('allowance_rate');
                $table->decimal('allowance_amount', 12, 2)->default(0)->after('allowance_days');
                $table->text('allowance_remarks')->nullable()->after('allowance_amount');
                $table->boolean('is_payrollable')->default(false)->after('allowance_remarks')->index('obtime_payrollable_idx');
                $table->decimal('approved_allowance_amount', 12, 2)->nullable()->after('is_payrollable');
                $table->text('allowance_approval_remarks')->nullable()->after('approved_allowance_amount');
                $table->unsignedInteger('allowance_approved_by')->nullable()->after('allowance_approval_remarks')->index('obtime_allowance_approved_by_idx');
                $table->timestamp('allowance_approved_at')->nullable()->after('allowance_approved_by');
                $table->boolean('allowance_applied_to_payroll')->default(false)->after('allowance_approved_at')->index('obtime_allowance_applied_idx');
                $table->unsignedInteger('allowance_payroll_id')->nullable()->after('allowance_applied_to_payroll')->index('obtime_allowance_payroll_idx');
                $table->unsignedInteger('allowance_payrelease_id')->nullable()->after('allowance_payroll_id')->index('obtime_allowance_payrelease_idx');
                $table->timestamp('allowance_applied_at')->nullable()->after('allowance_payrelease_id');
            });
        }

        if (Schema::hasTable('payrelease') && !Schema::hasColumn('payrelease', 'travel_order_id')) {
            Schema::table('payrelease', function (Blueprint $table) {
                $after = Schema::hasColumn('payrelease', 'service_charge_source_type') ? 'service_charge_source_type' : 'lnid';
                $table->unsignedBigInteger('travel_order_id')->nullable()->after($after)->index('payrelease_travel_order_idx');
                $table->string('travel_order_source_type', 50)->nullable()->after('travel_order_id')->index('payrelease_travel_order_src_idx');
            });
        }

        $this->seedTravelAllowanceBenefit();
    }

    public function down(): void
    {
        if (Schema::hasTable('payrelease')) {
            Schema::table('payrelease', function (Blueprint $table) {
                if (Schema::hasColumn('payrelease', 'travel_order_source_type')) {
                    $table->dropIndex('payrelease_travel_order_src_idx');
                    $table->dropColumn('travel_order_source_type');
                }

                if (Schema::hasColumn('payrelease', 'travel_order_id')) {
                    $table->dropIndex('payrelease_travel_order_idx');
                    $table->dropColumn('travel_order_id');
                }
            });
        }

        if (Schema::hasTable('obtime')) {
            Schema::table('obtime', function (Blueprint $table) {
                $columns = [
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
                ];

                foreach ($columns as $column) {
                    if (Schema::hasColumn('obtime', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }

    private function seedTravelAllowanceBenefit(): void
    {
        if (!Schema::hasTable('benefit')) {
            return;
        }

        $query = DB::table('benefit')->where('name', 'Travel Order / Field Work Allowance');

        if (Schema::hasColumn('benefit', 'code')) {
            $query->orWhere('code', 'TRAVEL_ALLOWANCE');
        }

        if ($query->exists()) {
            return;
        }

        $payload = [
            'code' => 'TRAVEL_ALLOWANCE',
            'name' => 'Travel Order / Field Work Allowance',
            'contri' => '0',
            'tax' => '0',
            'typebeni' => 1,
            'ratebeni' => 0,
            'ssscon' => 0,
        ];

        if (!Schema::hasColumn('benefit', 'code')) {
            unset($payload['code']);
        }

        if (Schema::hasColumn('benefit', 'computation_type')) {
            $payload['computation_type'] = 'fixed';
        }

        DB::table('benefit')->insert($payload);
    }
};
