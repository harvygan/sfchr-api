<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('travel_passes', function (Blueprint $table): void {
            $table->string('destination_from', 500)->nullable()->after('destination');
        });
    }

    public function down(): void
    {
        Schema::table('travel_passes', function (Blueprint $table): void {
            $table->dropColumn('destination_from');
        });
    }
};