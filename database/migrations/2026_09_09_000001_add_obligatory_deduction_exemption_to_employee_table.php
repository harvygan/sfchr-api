<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee')) {
            return;
        }

        Schema::table('employee', function (Blueprint $table): void {
            if (! Schema::hasColumn('employee', 'obligatory_deduction_exempt')) {
                $table->boolean('obligatory_deduction_exempt')->default(false)->after('emrem');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('employee')) {
            return;
        }

        Schema::table('employee', function (Blueprint $table): void {
            if (Schema::hasColumn('employee', 'obligatory_deduction_exempt')) {
                $table->dropColumn('obligatory_deduction_exempt');
            }
        });
    }
};
