<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CODE = 'COMPANY_LOANS';
    private const NAME = 'Company Loans';

    public function up(): void
    {
        if (! Schema::hasTable('deduction')) {
            return;
        }

        $existing = DB::table('deduction')
            ->where('name', self::NAME)
            ->when(Schema::hasColumn('deduction', 'code'), fn ($query) => $query->orWhere('code', self::CODE))
            ->first();

        if ($existing) {
            return;
        }

        $deduction = [
            'name' => self::NAME,
            'obliga' => '0',
            'deductype' => '0',
            'contritype' => '2',
            'groupto' => '0',
            'taxable' => '0',
            'ssscon' => 0,
        ];

        if (Schema::hasColumn('deduction', 'code')) {
            $deduction['code'] = self::CODE;
        }

        DB::table('deduction')->insert($deduction);
    }

    public function down(): void
    {
        // Keep this payroll deduction master record so existing loan history
        // and payroll references remain valid after a rollback.
    }
};
