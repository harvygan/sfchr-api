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
        if (!Schema::hasTable('leave_print_settings')) {
            return;
        }

        $definitions = [
            'approved_by_label' => 'OPERATIONS MANAGER',
            'approved_by_signature_label' => 'Signature Over Printed Name',
            'president_label' => 'PRESIDENT / VICE PRESIDENT',
            'president_signature_label' => 'Signature Over Printed Name',
        ];

        $missing = array_keys(array_filter(
            $definitions,
            static fn (string $column): bool => !Schema::hasColumn('leave_print_settings', $column),
            ARRAY_FILTER_USE_KEY
        ));

        if ($missing !== []) {
            Schema::table('leave_print_settings', function (Blueprint $table) use ($missing, $definitions): void {
                foreach ($missing as $column) {
                    $table->string($column)->default($definitions[$column])->nullable();
                }
            });
        }

        $approvedSource = Schema::hasColumn('leave_print_settings', 'approved_by_position')
            ? "COALESCE(NULLIF(NULLIF(approved_by_position, ''), 'Approved By'), 'OPERATIONS MANAGER')"
            : "'OPERATIONS MANAGER'";
        $presidentSource = Schema::hasColumn('leave_print_settings', 'president_position')
            ? "COALESCE(NULLIF(NULLIF(president_position, ''), 'President / Vice President'), 'PRESIDENT / VICE PRESIDENT')"
            : "'PRESIDENT / VICE PRESIDENT'";

        DB::statement(
            "UPDATE leave_print_settings
             SET approved_by_label = {$approvedSource},
                 approved_by_signature_label = COALESCE(NULLIF(approved_by_signature_label, ''), 'Signature Over Printed Name'),
                 president_label = {$presidentSource},
                 president_signature_label = COALESCE(NULLIF(president_signature_label, ''), 'Signature Over Printed Name')"
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable('leave_print_settings')) {
            return;
        }

        $columns = [
            'approved_by_label',
            'approved_by_signature_label',
            'president_label',
            'president_signature_label',
        ];
        $existing = array_values(array_filter(
            $columns,
            static fn (string $column): bool => Schema::hasColumn('leave_print_settings', $column)
        ));

        if ($existing !== []) {
            Schema::table('leave_print_settings', function (Blueprint $table) use ($existing): void {
                $table->dropColumn($existing);
            });
        }
    }
};
