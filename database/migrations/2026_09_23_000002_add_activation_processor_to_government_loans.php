<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('government_loans', function (Blueprint $table): void {
            $table->integer('activated_by_user_id')->nullable()->after('activated_at');
            $table->index('activated_by_user_id', 'gl_activated_by_user_idx');
            $table->foreign('activated_by_user_id', 'gl_activated_by_user_fk')
                ->references('id')
                ->on('muser')
                ->nullOnDelete();
        });

        // Existing activated loans intentionally remain NULL because the historical
        // activation actor was not persisted by the previous workflow.
    }

    public function down(): void
    {
        Schema::table('government_loans', function (Blueprint $table): void {
            $table->dropForeign('gl_activated_by_user_fk');
            $table->dropIndex('gl_activated_by_user_idx');
            $table->dropColumn('activated_by_user_id');
        });
    }
};
