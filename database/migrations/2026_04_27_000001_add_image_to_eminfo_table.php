<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eminfo', function (Blueprint $table) {
            $table->string('image')->nullable()->after('contactnoemer');
        });
    }

    public function down(): void
    {
        Schema::table('eminfo', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }
};
