<?php

namespace App\Models;

use App\Models\EmployeeModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class EmSched extends Model
{
    protected $table = 'emsched';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'sday',
        'sinam',
        'soutam',
        'sinpm',
        'soutpm',
        'sinot',
        'soutot',
        'effective_date',
        'end_date',
        'override_priority',
    ];

    protected $casts = [
        'id' => 'integer',
        'emid' => 'integer',
        'sday' => 'integer',
        'override_priority' => 'integer',
    ];

    /**
     * Return one schedule row per weekday that is effective on the given date.
     *
     * Explicit saved overrides take priority within their applicable dates.
     * Existing schedules retain their date-based precedence. Keeping the
     * history in the table is intentional; callers should not render every
     * historical version as another weekday row.
     */
    public static function effectiveWeeklySchedule(
        int $employeeId,
        string|DateTimeInterface $date,
        array $columns = ['*']
    ): Collection {
        $rows = static::query()
            ->where('emid', $employeeId)
            ->get($columns);

        return static::selectEffectiveWeeklySchedule($rows, $date);
    }

    /**
     * Select the effective weekly rows from an employee's schedule history.
     */
    public static function selectEffectiveWeeklySchedule(
        Collection $rows,
        string|DateTimeInterface $date
    ): Collection {
        $onDate = CarbonImmutable::parse($date)->startOfDay();

        return $rows
            ->filter(function (self $row) use ($onDate): bool {
                $startsOn = $row->effective_date
                    ? CarbonImmutable::parse($row->effective_date)->startOfDay()
                    : null;
                $endsOn = $row->end_date
                    ? CarbonImmutable::parse($row->end_date)->startOfDay()
                    : null;

                return ($startsOn === null || $startsOn->lessThanOrEqualTo($onDate))
                    && ($endsOn === null || $endsOn->greaterThanOrEqualTo($onDate));
            })
            ->sort(function (self $left, self $right): int {
                $dayComparison = (int) $left->sday <=> (int) $right->sday;
                if ($dayComparison !== 0) {
                    return $dayComparison;
                }

                $priorityComparison = (int) $right->override_priority <=> (int) $left->override_priority;
                if ($priorityComparison !== 0) {
                    return $priorityComparison;
                }

                $leftEffective = $left->effective_date
                    ? CarbonImmutable::parse($left->effective_date)->getTimestamp()
                    : PHP_INT_MIN;
                $rightEffective = $right->effective_date
                    ? CarbonImmutable::parse($right->effective_date)->getTimestamp()
                    : PHP_INT_MIN;

                return ($rightEffective <=> $leftEffective)
                    ?: ((int) $right->id <=> (int) $left->id);
            })
            ->unique('sday')
            ->values();
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function branch()
    {
        return $this->hasOneThrough(
            ComBranch::class,
            EmployeeModel::class,
            'id',     // employee.id
            'id',     // combranch.id
            'emid',   // emsched.emid
            'branch'  // employee.branch
        );
    }

    public function department()
    {
        return $this->hasOneThrough(
            DepartmentModel::class,
            EmployeeModel::class,
            'id',    // employee.id
            'id',    // comoffice.id
            'emid',  // emsched.emid
            'dept'   // employee.dept
        );
    }
}
