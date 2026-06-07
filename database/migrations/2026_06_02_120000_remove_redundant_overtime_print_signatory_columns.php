<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('overtime_print_settings', function (Blueprint $table) {
            $table->dropColumn([
                'request_approved_by_name',
                'request_approved_by_position',
                'claim_approved_by_name',
                'claim_approved_by_position',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('overtime_print_settings', function (Blueprint $table) {
            $table->string('request_approved_by_name')->nullable();
            $table->string('request_approved_by_position')->nullable();
            $table->string('claim_approved_by_name')->nullable();
            $table->string('claim_approved_by_position')->nullable();
        });
    }
};
