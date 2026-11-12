<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ovtimereq') || ! Schema::hasColumn('ovtimereq', 'inchr')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $column = DB::selectOne(
                'SELECT IS_NULLABLE AS is_nullable, COLUMN_TYPE AS column_type, COLUMN_DEFAULT AS column_default, COLUMN_COMMENT AS column_comment FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['ovtimereq', 'inchr']
            );

            if ($column === null) {
                return;
            }

            $nullable = strtoupper((string) $column->is_nullable) === 'YES' ? 'NULL' : 'NOT NULL';
            $unsigned = str_contains(strtolower((string) $column->column_type), 'unsigned') ? ' UNSIGNED' : '';
            $default = $column->column_default === null
                ? ''
                : ' DEFAULT '.(is_numeric($column->column_default)
                    ? (string) $column->column_default
                    : DB::connection()->getPdo()->quote((string) $column->column_default));
            $comment = (string) $column->column_comment;
            $commentSql = $comment === '' ? '' : ' COMMENT '.DB::connection()->getPdo()->quote($comment);

            DB::statement("ALTER TABLE `ovtimereq` MODIFY COLUMN `inchr` DECIMAL(10,3){$unsigned} {$nullable}{$default}{$commentSql}");

            return;
        }

        Schema::table('ovtimereq', function (Blueprint $table): void {
            $table->decimal('inchr', 10, 3)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep the expanded capacity on rollback to avoid truncating existing overtime totals.
    }
};
