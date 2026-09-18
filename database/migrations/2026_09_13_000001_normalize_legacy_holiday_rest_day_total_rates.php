<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('holiday')
            && Schema::hasColumn('holiday', 'holiday_type')
            && Schema::hasColumn('holiday', 'rest_day_percentage')) {
            DB::table('holiday')
                ->where('holiday_type', 'regular')
                ->where('rest_day_percentage', 78.00)
                ->update(['rest_day_percentage' => 130.00]);

            DB::table('holiday')
                ->where('holiday_type', 'special_non_working')
                ->where('rest_day_percentage', 26.00)
                ->update(['rest_day_percentage' => 150.00]);
        }

        if (Schema::hasTable('holiday_pay_classifications')
            && Schema::hasColumn('holiday_pay_classifications', 'code')
            && Schema::hasColumn('holiday_pay_classifications', 'default_rest_day_percentage')) {
            DB::table('holiday_pay_classifications')
                ->where('code', 'regular')
                ->where('default_rest_day_percentage', 78.00)
                ->update(['default_rest_day_percentage' => 130.00]);

            DB::table('holiday_pay_classifications')
                ->where('code', 'special_non_working')
                ->where('default_rest_day_percentage', 26.00)
                ->update(['default_rest_day_percentage' => 150.00]);
        }
    }

    public function down(): void
    {
        // Forward-only normalization: a 130/150 value may have been entered
        // legitimately after deployment, so its original provenance cannot be
        // reconstructed safely by converting it back to 78/26.
    }
};
