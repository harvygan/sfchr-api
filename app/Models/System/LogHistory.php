<?php

declare(strict_types=1);

namespace App\Models\System;

use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class LogHistory extends Model
{
    protected $table = 'ulog';
    protected $primaryKey = 'logid';
    public $timestamps = false;

    protected $fillable = [
        'activity',
        'logged_at',
        'module_key',
        'action_key',
        'actor_user_id',
        'employee_id',
    ];

    protected $casts = [
        'logid' => 'integer',
        'logged_at' => 'datetime',
        'actor_user_id' => 'integer',
        'employee_id' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(UserModel::class, 'actor_user_id', 'id');
    }

    public function actorUser()
    {
        return $this->belongsTo(UserModel::class, 'actor_user_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }
}
