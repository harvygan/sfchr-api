<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('retention_print_settings')) {
            return;
        }

        Schema::table('retention_print_settings', function (Blueprint $table) {
            foreach ($this->removedColumns() as $column) {
                if (Schema::hasColumn('retention_print_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('retention_print_settings')) {
            return;
        }

        Schema::table('retention_print_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('retention_print_settings', 'default_operations_manager_name')) {
                $table->string('default_operations_manager_name')->nullable()->after('default_noted_by');
            }

            if (!Schema::hasColumn('retention_print_settings', 'operations_manager_signature_label')) {
                $table->string('operations_manager_signature_label')->default('Operations Manager Signature over Printed Name')->after('employee_signature_label');
            }

            if (!Schema::hasColumn('retention_print_settings', 'paper_size')) {
                $table->string('paper_size', 20)->default('A4')->after('operations_manager_signature_label');
            }

            if (!Schema::hasColumn('retention_print_settings', 'orientation')) {
                $table->string('orientation', 20)->default('portrait')->after('paper_size');
            }

            if (!Schema::hasColumn('retention_print_settings', 'margin_top')) {
                $table->decimal('margin_top', 5, 2)->default(10)->after('orientation');
            }

            if (!Schema::hasColumn('retention_print_settings', 'margin_right')) {
                $table->decimal('margin_right', 5, 2)->default(10)->after('margin_top');
            }

            if (!Schema::hasColumn('retention_print_settings', 'margin_bottom')) {
                $table->decimal('margin_bottom', 5, 2)->default(10)->after('margin_right');
            }

            if (!Schema::hasColumn('retention_print_settings', 'margin_left')) {
                $table->decimal('margin_left', 5, 2)->default(10)->after('margin_bottom');
            }

            if (!Schema::hasColumn('retention_print_settings', 'header_alignment')) {
                $table->string('header_alignment', 20)->default('center')->after('footer_notes');
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function removedColumns(): array
    {
        return [
            'default_operations_manager_name',
            'operations_manager_signature_label',
            'paper_size',
            'orientation',
            'margin_top',
            'margin_right',
            'margin_bottom',
            'margin_left',
            'header_alignment',
        ];
    }
};
