<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leavefile') || ! Schema::hasTable('combranch')) {
            throw new RuntimeException('Leave branch snapshots require the leavefile and combranch tables.');
        }

        if (
            ! $this->hasSignedIntId('leavefile')
            || ! $this->hasSignedIntId('combranch')
        ) {
            throw new RuntimeException('Leave and branch identifiers must be signed integers for the branch snapshot.');
        }

        if (Schema::hasColumn('leavefile', 'branch_id_at_filing')) {
            return;
        }

        Schema::table('leavefile', function (Blueprint $table): void {
            $table->integer('branch_id_at_filing')->nullable()->index('leavefile_branch_at_filing_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('leavefile') || ! Schema::hasColumn('leavefile', 'branch_id_at_filing')) {
            return;
        }

        Schema::table('leavefile', function (Blueprint $table): void {
            $table->dropIndex('leavefile_branch_at_filing_idx');
            $table->dropColumn('branch_id_at_filing');
        });
    }

    private function hasSignedIntId(string $table): bool
    {
        $column = collect(Schema::getColumns($table))->firstWhere('name', 'id');

        return is_array($column)
            && Schema::getColumnType($table, 'id') === 'int'
            && preg_match('/^int(?:\(\d+\))?$/i', (string) ($column['type'] ?? '')) === 1;
    }
};
