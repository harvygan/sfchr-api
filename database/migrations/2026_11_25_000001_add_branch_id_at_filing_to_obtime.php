<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'obtime_branch_at_filing_idx';

    public function up(): void
    {
        foreach (['obtime', 'employee', 'combranch'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("OB branch snapshots require the {$table} table.");
            }
        }

        if (! $this->hasSignedIntColumn('combranch', 'id')
            || ! $this->hasSignedIntColumn('employee', 'branch')) {
            throw new RuntimeException('OB branch snapshots require matching signed integer branch identifiers.');
        }

        if (Schema::hasColumn('obtime', 'branch_id_at_filing')) {
            if (! $this->hasSignedIntColumn('obtime', 'branch_id_at_filing')) {
                throw new RuntimeException('obtime.branch_id_at_filing must be a signed integer.');
            }
        } else {
            Schema::table('obtime', function (Blueprint $table): void {
                $table->integer('branch_id_at_filing')->nullable();
            });
        }

        if (! $this->hasIndex('obtime', self::INDEX)) {
            Schema::table('obtime', function (Blueprint $table): void {
                $table->index('branch_id_at_filing', self::INDEX);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('obtime') || ! Schema::hasColumn('obtime', 'branch_id_at_filing')) {
            return;
        }

        if ($this->hasIndex('obtime', self::INDEX)) {
            Schema::table('obtime', function (Blueprint $table): void {
                $table->dropIndex(self::INDEX);
            });
        }

        Schema::table('obtime', function (Blueprint $table): void {
            $table->dropColumn('branch_id_at_filing');
        });
    }

    private function hasSignedIntColumn(string $table, string $column): bool
    {
        if (! Schema::hasColumn($table, $column)) {
            return false;
        }

        $definition = collect(Schema::getColumns($table))->firstWhere('name', $column);
        $reportedType = strtolower((string) Schema::getColumnType($table, $column));
        $nativeType = strtolower((string) ($definition['type'] ?? ''));

        return in_array($reportedType, ['int', 'integer'], true)
            && preg_match('/^(?:int|integer)(?:\(\d+\))?$/', $nativeType) === 1;
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        return collect(Schema::getIndexes($table))
            ->contains(fn (array $index): bool => ($index['name'] ?? null) === $indexName);
    }
};
