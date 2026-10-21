<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employee') && ! Schema::hasColumn('employee', 'account_group')) {
            Schema::table('employee', function (Blueprint $table): void {
                $table->string('account_group', 20)
                    ->nullable()
                    ->default(null)
                    ->index('employee_account_group_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('employee') && Schema::hasColumn('employee', 'account_group')) {
            Schema::table('employee', function (Blueprint $table): void {
                $table->dropColumn('account_group');
            });
        }
    }
};
