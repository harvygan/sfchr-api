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
        if (! Schema::hasTable('employee')) {
            return;
        }

        Schema::table('employee', function (Blueprint $table): void {
            $after = Schema::hasColumn('employee', 'obligatory_deduction_exempt')
                ? 'obligatory_deduction_exempt'
                : 'emrem';

            if (! Schema::hasColumn('employee', 'sss_exempt')) {
                $table->boolean('sss_exempt')->default(false)->after($after);
            }

            if (! Schema::hasColumn('employee', 'philhealth_exempt')) {
                $table->boolean('philhealth_exempt')->default(false)->after('sss_exempt');
            }

            if (! Schema::hasColumn('employee', 'pagibig_exempt')) {
                $table->boolean('pagibig_exempt')->default(false)->after('philhealth_exempt');
            }
        });

        // Preserve employees who were already marked exempt by the previous
        // single checkbox while allowing them to be adjusted individually.
        if (Schema::hasColumn('employee', 'obligatory_deduction_exempt')) {
            DB::table('employee')
                ->where('obligatory_deduction_exempt', 1)
                ->update([
                    'sss_exempt' => true,
                    'philhealth_exempt' => true,
                    'pagibig_exempt' => true,
                ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('employee')) {
            return;
        }

        Schema::table('employee', function (Blueprint $table): void {
            foreach (['sss_exempt', 'philhealth_exempt', 'pagibig_exempt'] as $column) {
                if (Schema::hasColumn('employee', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
