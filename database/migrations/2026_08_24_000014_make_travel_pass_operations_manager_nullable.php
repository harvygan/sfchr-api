<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('travel_passes') || ! Schema::hasColumn('travel_passes', 'operations_manager_employee_id')) {
            return;
        }

        DB::statement('ALTER TABLE travel_passes MODIFY operations_manager_employee_id INT UNSIGNED NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('travel_passes') || ! Schema::hasColumn('travel_passes', 'operations_manager_employee_id')) {
            return;
        }

        if (DB::table('travel_passes')->whereNull('operations_manager_employee_id')->exists()) {
            throw new RuntimeException('Cannot restore the legacy NOT NULL Travel Pass manager constraint while new Department-approver rows contain NULL manager values.');
        }

        DB::statement('ALTER TABLE travel_passes MODIFY operations_manager_employee_id INT UNSIGNED NOT NULL');
    }
};
