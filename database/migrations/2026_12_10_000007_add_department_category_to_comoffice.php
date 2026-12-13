<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('comoffice') || Schema::hasColumn('comoffice', 'category')) {
            return;
        }

        Schema::table('comoffice', function (Blueprint $table): void {
            $table->string('category', 20)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('comoffice') || ! Schema::hasColumn('comoffice', 'category')) {
            return;
        }

        Schema::table('comoffice', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
    }
};
