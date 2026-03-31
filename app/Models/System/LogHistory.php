<?php

declare(strict_types=1);

namespace App\Models\System;

use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LogHistory extends Model
{
    protected $table = 'ulog';
    protected $primaryKey = 'logid';
    public $timestamps = false;

    protected $fillable = [
        'uid',
        'activity',
        'logdate',
        'actionType',
        'logged_at',
        'module_key',
        'action_key',
        'actor_user_id',
        'employee_id',
        'log_version',
    ];

    protected $casts = [
        'logid' => 'integer',
        'uid' => 'integer',
        'logdate' => 'datetime',
        'logged_at' => 'datetime',
        'actor_user_id' => 'integer',
        'employee_id' => 'integer',
        'log_version' => 'integer',
    ];

    protected $attributes = [
        'log_version' => 1,
    ];

    public function user()
    {
        return $this->belongsTo(UserModel::class, 'uid', 'id');
    }

    public function actorUser()
    {
        return $this->belongsTo(UserModel::class, 'actor_user_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function scopeStructured(Builder $query): Builder
    {
        return $query->where('log_version', 2);
    }

    public function scopeLegacy(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query
                ->whereNull('log_version')
                ->orWhere('log_version', 1);
        });
    }
}
