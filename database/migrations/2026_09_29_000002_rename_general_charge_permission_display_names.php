<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        'report general charge atd view' => [
            'old' => 'Unused Legacy Account Charge Report Permission',
            'new' => 'Account Charge Report Permission',
        ],
        'report general charge atd print' => [
            'old' => 'Unused Legacy Account Charge Print Permission',
            'new' => 'Account Charge Print Permission',
        ],
    ];

    public function up(): void
    {
        $this->applyNames('old', 'new');
    }

    public function down(): void
    {
        $this->applyNames('new', 'old');
    }

    private function applyNames(string $from, string $to): void
    {
        if (! Schema::hasTable('permissions')) {
            throw new RuntimeException('Cannot rename Account Charge permission display names because the permissions table is missing.');
        }

        foreach (self::PERMISSIONS as $name => $labels) {
            $rows = DB::table('permissions')
                ->where('name', $name)
                ->where('guard_name', 'web')
                ->get(['id', 'fname']);

            if ($rows->count() !== 1) {
                throw new RuntimeException(sprintf(
                    'Expected exactly one web permission named "%s"; found %d.',
                    $name,
                    $rows->count(),
                ));
            }

            $row = $rows->first();
            $current = (string) ($row->fname ?? '');
            if ($current === $labels[$to]) {
                continue;
            }

            if ($current !== $labels[$from]) {
                throw new RuntimeException(sprintf(
                    'Permission "%s" has unexpected display name "%s".',
                    $name,
                    $current,
                ));
            }

            DB::table('permissions')->where('id', $row->id)->update(['fname' => $labels[$to]]);
        }
    }
};
