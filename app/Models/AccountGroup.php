<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AccountGroup extends Model
{
    protected $table = 'account_groups';

    protected $fillable = ['code', 'name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function employees()
    {
        return $this->hasMany(EmployeeModel::class, 'account_group', 'code');
    }

    public function getDisplayNameAttribute(): string
    {
        return trim((string) ($this->name ?: $this->code));
    }
}
