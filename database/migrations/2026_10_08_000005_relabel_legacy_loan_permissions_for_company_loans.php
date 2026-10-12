<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        'transother loan' => ['Access Payroll Loan Data', 'Permission'],
        'transother loan add' => ['Add Payroll Loan Record', 'Permission'],
        'transother loan upd' => ['Update Payroll Loan Record', 'Permission'],
        'transother loan del' => ['Delete Payroll Loan Record', 'Permission'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach (self::PERMISSIONS as $name => [$label, $subGroup]) {
            $values = [
                'fname' => $label,
                'sub_name' => 'Company Loans',
                'group' => 'transaction',
                'sub_group' => $subGroup,
                'updated_at' => now(),
            ];
            if (Schema::hasColumn('permissions', 'permission_context')) {
                $values['permission_context'] = 'admin';
            }

            DB::table('permissions')
                ->where('name', $name)
                ->where('guard_name', 'web')
                ->update($values);
        }

        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $labels = [
            'transother loan' => 'Loan',
            'transother loan add' => 'Add Loan',
            'transother loan upd' => 'Update Loan',
            'transother loan del' => 'Delete Loan',
        ];

        foreach ($labels as $name => $label) {
            DB::table('permissions')
                ->where('name', $name)
                ->where('guard_name', 'web')
                ->update([
                    'fname' => $label,
                    'sub_name' => 'Loan',
                    'group' => 'transaction',
                    'sub_group' => $name === 'transother loan' ? 'Page' : 'Permission',
                    'updated_at' => now(),
                ]);
        }

        Cache::forget('spatie.permission.cache');
    }
};
