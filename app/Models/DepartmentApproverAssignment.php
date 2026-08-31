<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class DepartmentApproverAssignment extends Model
{
    protected $fillable = [
        'branch_id', 'department_id', 'approver_employee_id', 'priority',
        'effective_from', 'effective_to', 'deactivated_at',
        'created_by_user_id', 'updated_by_user_id',
    ];

    protected $casts = [
        'branch_id' => 'integer', 'department_id' => 'integer',
        'approver_employee_id' => 'integer', 'priority' => 'integer',
        'effective_from' => 'date', 'effective_to' => 'date',
        'deactivated_at' => 'datetime',
    ];

    public function branch() { return $this->belongsTo(ComBranch::class, 'branch_id'); }
    public function department() { return $this->belongsTo(DepartmentModel::class, 'department_id'); }
    public function approver() { return $this->belongsTo(EmployeeModel::class, 'approver_employee_id'); }
    public function createdBy() { return $this->belongsTo(UserModel::class, 'created_by_user_id'); }
    public function updatedBy() { return $this->belongsTo(UserModel::class, 'updated_by_user_id'); }

    public function scopeEffectiveAt(Builder $query, string $date): Builder
    {
        return $query->whereNull('deactivated_at')
            ->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }

    public function getRoleLabelAttribute(): string
    {
        return $this->priority === 1 ? 'Primary Approver' : 'Backup Approver '.($this->priority - 1);
    }
}
