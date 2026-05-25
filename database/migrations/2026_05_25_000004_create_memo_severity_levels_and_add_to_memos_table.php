<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('memo_severity_levels')) {
            Schema::create('memo_severity_levels', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150)->unique();
                $table->string('code', 50)->nullable();
                $table->string('color', 30)->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        foreach ([
            ['name' => 'Info', 'code' => 'info', 'color' => 'info', 'sort_order' => 10],
            ['name' => 'Warning', 'code' => 'warning', 'color' => 'warning', 'sort_order' => 20],
            ['name' => 'Violation', 'code' => 'violation', 'color' => 'danger', 'sort_order' => 30],
        ] as $level) {
            DB::table('memo_severity_levels')->updateOrInsert(
                ['name' => $level['name']],
                array_merge($level, ['is_active' => true, 'updated_at' => now(), 'created_at' => now()])
            );
        }

        if (Schema::hasTable('memos') && ! Schema::hasColumn('memos', 'severity_level_id')) {
            Schema::table('memos', function (Blueprint $table) {
                $table->unsignedBigInteger('severity_level_id')->nullable()->after('severity')->index();
                $table->foreign('severity_level_id')
                    ->references('id')
                    ->on('memo_severity_levels')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('memos') && Schema::hasColumn('memos', 'severity_level_id')) {
            Schema::table('memos', function (Blueprint $table) {
                $table->dropForeign(['severity_level_id']);
                $table->dropColumn('severity_level_id');
            });
        }

        Schema::dropIfExists('memo_severity_levels');
    }
};
