<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('memo_offense_categories')) {
            Schema::create('memo_offense_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150)->unique();
                $table->string('code', 50)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('memos') && ! Schema::hasColumn('memos', 'offense_category_id')) {
            Schema::table('memos', function (Blueprint $table) {
                $table->unsignedBigInteger('offense_category_id')->nullable()->after('description')->index();
                $table->foreign('offense_category_id')
                    ->references('id')
                    ->on('memo_offense_categories')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('memos') && Schema::hasColumn('memos', 'offense_category_id')) {
            Schema::table('memos', function (Blueprint $table) {
                $table->dropForeign(['offense_category_id']);
                $table->dropColumn('offense_category_id');
            });
        }

        Schema::dropIfExists('memo_offense_categories');
    }
};
