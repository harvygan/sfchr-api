<?php

declare(strict_types=1);

namespace App\Support\Payroll;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Schema;

final class ExcessLoadPayrollScope
{
    public static function excludeFrom(Builder $query, string $alias = 'payrelease'): void
    {
        if (! Schema::hasColumn('payrelease', 'payroll_run_key')) {
            return;
        }

        $column = "{$alias}.payroll_run_key";
        $query->where(static function (Builder $scope) use ($column): void {
            $scope->whereNull($column)->orWhere($column, 'not like', 'excess-load:%');
        });
    }
}
