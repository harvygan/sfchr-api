<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if ($this->foreignKeyExists('memo_responses', 'memo_responses_memo_id_foreign')) {
            DB::statement('ALTER TABLE `memo_responses` DROP FOREIGN KEY `memo_responses_memo_id_foreign`');
        }

        if ($this->indexExists('memo_responses', 'memo_responses_memo_id_unique')) {
            DB::statement('ALTER TABLE `memo_responses` DROP INDEX `memo_responses_memo_id_unique`');
        }

        if (! $this->indexExists('memo_responses', 'memo_responses_memo_id_index')) {
            DB::statement('ALTER TABLE `memo_responses` ADD INDEX `memo_responses_memo_id_index` (`memo_id`)');
        }

        if (! $this->foreignKeyExists('memo_responses', 'memo_responses_memo_id_foreign')) {
            DB::statement('ALTER TABLE `memo_responses` ADD CONSTRAINT `memo_responses_memo_id_foreign` FOREIGN KEY (`memo_id`) REFERENCES `memos` (`id`) ON DELETE CASCADE');
        }

        Schema::table('memo_responses', function (Blueprint $table) {
            if (! Schema::hasColumn('memo_responses', 'response_sequence')) {
                $table->unsignedInteger('response_sequence')->default(1)->after('employee_id')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('memo_responses', function (Blueprint $table) {
            if (Schema::hasColumn('memo_responses', 'response_sequence')) {
                $table->dropColumn('response_sequence');
            }
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        $database = DB::getDatabaseName();

        return (bool) DB::selectOne(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
            [$database, $table, $index]
        );
    }

    private function foreignKeyExists(string $table, string $foreignKey): bool
    {
        $database = DB::getDatabaseName();

        return (bool) DB::selectOne(
            'SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema = ? AND table_name = ? AND constraint_name = ? AND constraint_type = "FOREIGN KEY" LIMIT 1',
            [$database, $table, $foreignKey]
        );
    }
};
