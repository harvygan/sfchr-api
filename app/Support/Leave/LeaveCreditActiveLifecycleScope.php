<?php

declare(strict_types=1);

namespace App\Support\Leave;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

/** Applies only the canonical active leave-filing status predicate. */
final class LeaveCreditActiveLifecycleScope
{
    public function apply(
        Builder $query,
        CarbonInterface|string $asOfDate,
        string $qualifier = 'leavefile',
    ): Builder {
        $asOf = $asOfDate instanceof CarbonInterface
            ? CarbonImmutable::instance($asOfDate)->toDateString()
            : CarbonImmutable::parse($asOfDate)->toDateString();
        $column = static fn (string $name): string => $qualifier.'.'.$name;

        return $query->where(function (Builder $lifecycle) use ($asOf, $column): void {
            $lifecycle->where(function (Builder $pending) use ($column): void {
                $pending->where(function (Builder $departmentStatus) use ($column): void {
                    $departmentStatus->whereNull($column('apprec'))->orWhereIn($column('apprec'), [0, 1]);
                })->where(function (Builder $hrStatus) use ($column): void {
                    $hrStatus->whereNull($column('hrrev'))->orWhere($column('hrrev'), 0);
                });
            })->orWhere(function (Builder $approvedFuture) use ($asOf, $column): void {
                $approvedFuture->where($column('hrrev'), 1)->whereDate($column('dincfdate'), '>', $asOf);
            });
        });
    }
}
