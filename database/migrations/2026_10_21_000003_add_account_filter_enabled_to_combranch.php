<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('combranch') && ! Schema::hasColumn('combranch', 'account_filter_enabled')) {
            Schema::table('combranch', function (Blueprint $table): void {
                $table->boolean('account_filter_enabled')->default(false)->index('combranch_account_filter_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('combranch') && Schema::hasColumn('combranch', 'account_filter_enabled')) {
            Schema::table('combranch', function (Blueprint $table): void {
                $table->dropIndex('combranch_account_filter_idx');
                $table->dropColumn('account_filter_enabled');
            });
        }
    }
};
