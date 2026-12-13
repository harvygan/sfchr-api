<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class DepartmentTimekeeperAssignment extends Model
{
    protected $table = 'department_timekeeper_assignments';
    protected $guarded = ['id'];
    protected $casts = ['effective_from' => 'date', 'effective_to' => 'date', 'deactivated_at' => 'datetime', 'priority' => 'integer'];

    public function branch() { return $this->belongsTo(ComBranch::class, 'branch_id'); }
    public function department() { return $this->belongsTo(DepartmentModel::class, 'department_id'); }
    public function employee() { return $this->belongsTo(EmployeeModel::class, 'employee_id'); }

    public function scopeEffectiveAt(Builder $query, string $date): Builder
    {
        return $query->whereNull('deactivated_at')->whereDate('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }
}
