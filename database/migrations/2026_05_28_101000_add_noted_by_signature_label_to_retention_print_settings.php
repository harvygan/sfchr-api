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
        if (!Schema::hasTable('retention_print_settings')
            || Schema::hasColumn('retention_print_settings', 'noted_by_signature_label')) {
            return;
        }

        Schema::table('retention_print_settings', function (Blueprint $table) {
            $table->string('noted_by_signature_label')
                ->default('Signature over Printed Name')
                ->after('employee_signature_label');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('retention_print_settings')
            || !Schema::hasColumn('retention_print_settings', 'noted_by_signature_label')) {
            return;
        }

        Schema::table('retention_print_settings', function (Blueprint $table) {
            $table->dropColumn('noted_by_signature_label');
        });
    }
};
