<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('announcements') || Schema::hasColumn('announcements', 'target_employee_ids')) {
            return;
        }

        Schema::table('announcements', function (Blueprint $table) {
            $table->json('target_employee_ids')->nullable()->after('images');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('announcements') || ! Schema::hasColumn('announcements', 'target_employee_ids')) {
            return;
        }

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('target_employee_ids');
        });
    }
};
