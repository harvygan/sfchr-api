<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('emlatededuc')) {
            return;
        }

        Schema::table('emlatededuc', function (Blueprint $table) {
            if (!Schema::hasColumn('emlatededuc', 'basedatefr')) {
                $table->date('basedatefr')->nullable()->after('postad');
            }

            if (!Schema::hasColumn('emlatededuc', 'basedateto')) {
                $table->date('basedateto')->nullable()->after('basedatefr');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('emlatededuc')) {
            return;
        }

        Schema::table('emlatededuc', function (Blueprint $table) {
            if (Schema::hasColumn('emlatededuc', 'basedateto')) {
                $table->dropColumn('basedateto');
            }

            if (Schema::hasColumn('emlatededuc', 'basedatefr')) {
                $table->dropColumn('basedatefr');
            }
        });
    }
};
