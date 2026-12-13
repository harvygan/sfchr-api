<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('travel_pass_print_settings', function (Blueprint $table): void {
            $table->string('company_office')->nullable()->after('company_name');
        });
    }

    public function down(): void
    {
        Schema::table('travel_pass_print_settings', function (Blueprint $table): void {
            $table->dropColumn('company_office');
        });
    }
};