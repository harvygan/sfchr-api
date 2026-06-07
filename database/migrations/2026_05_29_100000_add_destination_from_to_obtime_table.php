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
        if (Schema::hasTable('obtime') && !Schema::hasColumn('obtime', 'destination_from')) {
            Schema::table('obtime', function (Blueprint $table) {
                $table->string('destination_from', 1000)->nullable()->after('placevisit');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('obtime') && Schema::hasColumn('obtime', 'destination_from')) {
            Schema::table('obtime', function (Blueprint $table) {
                $table->dropColumn('destination_from');
            });
        }
    }
};
