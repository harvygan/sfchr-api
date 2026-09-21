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
        if (!Schema::hasTable('retention_print_settings')) {
            return;
        }

        $columns = [
            'atd_employee_label',
            'atd_employee_signature_label',
            'atd_noted_by_label',
            'atd_noted_by_signature_label',
            'rrf_employee_label',
            'rrf_employee_signature_label',
            'rrf_approved_by_label',
            'rrf_approved_by_signature_label',
            'rrf_noted_by_label',
            'rrf_noted_by_signature_label',
        ];

        $missing = array_values(array_filter($columns, static fn (string $column): bool => !Schema::hasColumn('retention_print_settings', $column)));

        if ($missing !== []) {
            Schema::table('retention_print_settings', function (Blueprint $table) use ($missing): void {
                $definitions = [
                    'atd_employee_label' => 'Employee',
                    'atd_employee_signature_label' => 'Signature over Printed Name',
                    'atd_noted_by_label' => 'OPERATIONS MANAGER',
                    'atd_noted_by_signature_label' => 'Signature over Printed Name',
                    'rrf_employee_label' => 'EMPLOYEE SIGNATURE:',
                    'rrf_employee_signature_label' => 'Signature over Printed Name',
                    'rrf_approved_by_label' => 'OPERATIONS MANAGER',
                    'rrf_approved_by_signature_label' => 'Signature over Printed Name',
                    'rrf_noted_by_label' => 'PRESIDENT / VICE PRESIDENT',
                    'rrf_noted_by_signature_label' => 'Signature over Printed Name',
                ];

                foreach ($missing as $column) {
                    $table->string($column)->default($definitions[$column])->nullable();
                }
            });
        }

        if (Schema::hasColumn('retention_print_settings', 'employee_signature_label')) {
            DB::statement("UPDATE retention_print_settings SET atd_employee_signature_label = COALESCE(NULLIF(employee_signature_label, ''), 'Signature over Printed Name'), rrf_employee_signature_label = COALESCE(NULLIF(employee_signature_label, ''), 'Signature over Printed Name')");
        }

        if (Schema::hasColumn('retention_print_settings', 'noted_by_signature_label')) {
            DB::statement("UPDATE retention_print_settings SET atd_noted_by_signature_label = COALESCE(NULLIF(noted_by_signature_label, ''), 'Signature over Printed Name'), rrf_approved_by_signature_label = COALESCE(NULLIF(noted_by_signature_label, ''), 'Signature over Printed Name'), rrf_noted_by_signature_label = COALESCE(NULLIF(noted_by_signature_label, ''), 'Signature over Printed Name')");
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('retention_print_settings')) {
            return;
        }

        $columns = [
            'atd_employee_label',
            'atd_employee_signature_label',
            'atd_noted_by_label',
            'atd_noted_by_signature_label',
            'rrf_employee_label',
            'rrf_employee_signature_label',
            'rrf_approved_by_label',
            'rrf_approved_by_signature_label',
            'rrf_noted_by_label',
            'rrf_noted_by_signature_label',
        ];

        $existing = array_values(array_filter($columns, static fn (string $column): bool => Schema::hasColumn('retention_print_settings', $column)));

        if ($existing !== []) {
            Schema::table('retention_print_settings', function (Blueprint $table) use ($existing): void {
                $table->dropColumn($existing);
            });
        }
    }
};
