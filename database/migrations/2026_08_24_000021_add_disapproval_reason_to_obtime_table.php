<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('obtime') && !Schema::hasColumn('obtime', 'disapproval_reason')) {
            Schema::table('obtime', function (Blueprint $table): void {
                $table->text('disapproval_reason')->nullable()->after('allowance_remarks');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('obtime') && Schema::hasColumn('obtime', 'disapproval_reason')) {
            Schema::table('obtime', function (Blueprint $table): void {
                $table->dropColumn('disapproval_reason');
            });
        }
    }
};
