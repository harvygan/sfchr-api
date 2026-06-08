<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_advances', function (Blueprint $table) {
            if (! Schema::hasColumn('cash_advances', 'approved_by_employee_id')) {
                $table->unsignedBigInteger('approved_by_employee_id')
                    ->nullable()
                    ->after('operations_manager_employee_id')
                    ->index('ca_approved_by_employee_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cash_advances', function (Blueprint $table) {
            if (Schema::hasColumn('cash_advances', 'approved_by_employee_id')) {
                $table->dropIndex('ca_approved_by_employee_idx');
                $table->dropColumn('approved_by_employee_id');
            }
        });
    }
};
