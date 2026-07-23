<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memo_decisions', function (Blueprint $table) {
            if (! Schema::hasColumn('memo_decisions', 'suspension_start_date')) {
                $table->date('suspension_start_date')->nullable()->after('remarks')->index();
            }

            if (! Schema::hasColumn('memo_decisions', 'suspension_end_date')) {
                $table->date('suspension_end_date')->nullable()->after('suspension_start_date')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('memo_decisions', function (Blueprint $table) {
            if (Schema::hasColumn('memo_decisions', 'suspension_end_date')) {
                $table->dropColumn('suspension_end_date');
            }

            if (Schema::hasColumn('memo_decisions', 'suspension_start_date')) {
                $table->dropColumn('suspension_start_date');
            }
        });
    }
};
