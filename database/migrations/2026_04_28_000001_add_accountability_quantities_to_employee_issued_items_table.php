<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_issued_items')) {
            return;
        }

        Schema::table('employee_issued_items', function (Blueprint $table) {
            if (! Schema::hasColumn('employee_issued_items', 'returned_quantity')) {
                $table->unsignedInteger('returned_quantity')->default(0)->after('quantity');
            }
            if (! Schema::hasColumn('employee_issued_items', 'lost_quantity')) {
                $table->unsignedInteger('lost_quantity')->default(0)->after('returned_quantity');
            }
            if (! Schema::hasColumn('employee_issued_items', 'damaged_quantity')) {
                $table->unsignedInteger('damaged_quantity')->default(0)->after('lost_quantity');
            }
        });

        DB::table('employee_issued_items')
            ->where('status', 'returned')
            ->update([
                'returned_quantity' => DB::raw('quantity'),
                'lost_quantity' => 0,
                'damaged_quantity' => 0,
            ]);

        DB::table('employee_issued_items')
            ->where('status', 'lost')
            ->update([
                'returned_quantity' => 0,
                'lost_quantity' => DB::raw('quantity'),
                'damaged_quantity' => 0,
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('employee_issued_items')) {
            return;
        }

        Schema::table('employee_issued_items', function (Blueprint $table) {
            foreach (['returned_quantity', 'lost_quantity', 'damaged_quantity'] as $column) {
                if (Schema::hasColumn('employee_issued_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
