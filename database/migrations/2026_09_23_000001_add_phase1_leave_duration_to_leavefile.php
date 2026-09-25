<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECK = 'leavefile_duration_type_chk';
    private const INDEX = 'leavefile_employee_date_status_idx';

    public function up(): void
    {
        if (! Schema::hasTable('leavefile')) {
            throw new RuntimeException('Required table [leavefile] does not exist.');
        }

        $this->assertNumericColumn('noworkday');

        if (! Schema::hasColumn('leavefile', 'duration_type')) {
            Schema::table('leavefile', static function (Blueprint $table): void {
                $table->string('duration_type', 20)->default('whole_day')->after('noworkday');
            });
        }

        DB::statement("ALTER TABLE `leavefile` MODIFY `noworkday` DECIMAL(10,3) NULL DEFAULT 0.000");
        foreach (['appday', 'appwpay', 'appother'] as $column) {
            if (Schema::hasColumn('leavefile', $column)) {
                DB::statement("ALTER TABLE `leavefile` MODIFY `{$column}` DECIMAL(10,3) NULL DEFAULT 0.000");
            }
        }

        if (! $this->hasIndex(self::INDEX)) {
            DB::statement('ALTER TABLE `leavefile` ADD INDEX `'.self::INDEX.'` (`emid`, `dincfdate`, `dinctdate`, `apprec`, `hrrev`)');
        }

        if (! $this->hasCheck(self::CHECK)) {
            DB::statement("ALTER TABLE `leavefile` ADD CONSTRAINT `".self::CHECK."` CHECK (`duration_type` IN ('whole_day','first_half','second_half'))");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('leavefile')) {
            return;
        }

        if (Schema::hasColumn('leavefile', 'duration_type')
            && DB::table('leavefile')->where(function ($query): void {
                $query->whereNull('duration_type')->orWhere('duration_type', '!=', 'whole_day');
            })->exists()) {
            throw new RuntimeException('Cannot rollback Leave duration: non-whole-day historical values exist.');
        }

        foreach (['noworkday', 'appday', 'appwpay', 'appother'] as $column) {
            if (! Schema::hasColumn('leavefile', $column)) {
                continue;
            }

            if (DB::table('leavefile')->whereRaw("MOD(COALESCE(`{$column}`, 0), 1) <> 0")->exists()) {
                throw new RuntimeException("Cannot rollback Leave duration: fractional values exist in [leavefile.{$column}].");
            }
        }

        if ($this->hasCheck(self::CHECK)) {
            DB::statement('ALTER TABLE `leavefile` DROP CONSTRAINT `'.self::CHECK.'`');
        }
        if ($this->hasIndex(self::INDEX)) {
            DB::statement('ALTER TABLE `leavefile` DROP INDEX `'.self::INDEX.'`');
        }

        DB::statement("ALTER TABLE `leavefile` MODIFY `noworkday` VARCHAR(10) NULL");
        foreach (['appday', 'appwpay', 'appother'] as $column) {
            if (Schema::hasColumn('leavefile', $column)) {
                DB::statement("ALTER TABLE `leavefile` MODIFY `{$column}` TINYINT NULL");
            }
        }

        if (Schema::hasColumn('leavefile', 'duration_type')) {
            Schema::table('leavefile', static function (Blueprint $table): void {
                $table->dropColumn('duration_type');
            });
        }
    }

    private function assertNumericColumn(string $column): void
    {
        $invalid = DB::table('leavefile')
            ->whereNotNull($column)
            ->where(function ($query) use ($column): void {
                $query->whereRaw("TRIM(`{$column}`) = ''")
                    ->orWhereRaw("TRIM(`{$column}`) NOT REGEXP '^[0-9]+(\\.[0-9]+)?$'");
            })
            ->exists();

        if ($invalid) {
            throw new RuntimeException("Cannot convert [leavefile.{$column}] to DECIMAL: incompatible existing value found.");
        }
    }

    private function hasIndex(string $index): bool
    {
        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'leavefile')
            ->where('INDEX_NAME', $index)
            ->exists();
    }

    private function hasCheck(string $name): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'leavefile')
            ->where('CONSTRAINT_NAME', $name)
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->exists();
    }
};
