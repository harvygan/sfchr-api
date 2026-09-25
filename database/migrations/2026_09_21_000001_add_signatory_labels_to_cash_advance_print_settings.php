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
        if (! Schema::hasTable('cash_advance_print_settings')) {
            return;
        }

        Schema::table('cash_advance_print_settings', function (Blueprint $table): void {
            $table->string('verified_by_label')->nullable();
            $table->string('verified_by_signature_label')->nullable();
            $table->string('approved_by_label')->nullable();
            $table->string('approved_by_signature_label')->nullable();
            $table->string('noted_by_label')->nullable();
            $table->string('noted_by_signature_label')->nullable();
        });

        DB::table('cash_advance_print_settings')->update([
            'verified_by_label' => 'HR/PAYROLL-TEAM LEAD',
            'verified_by_signature_label' => 'Signature Over Printed Name',
            'approved_by_label' => 'OPERATIONS MANAGER',
            'approved_by_signature_label' => 'Signature Over Printed Name',
            'noted_by_label' => 'PRESIDENT/VICE PRESIDENT',
            'noted_by_signature_label' => 'Signature Over Printed Name',
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('cash_advance_print_settings')) {
            return;
        }

        Schema::table('cash_advance_print_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'verified_by_label',
                'verified_by_signature_label',
                'approved_by_label',
                'approved_by_signature_label',
                'noted_by_label',
                'noted_by_signature_label',
            ]);
        });
    }
};
