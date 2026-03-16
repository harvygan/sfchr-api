<?php

declare(strict_types=1);

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;
use App\Models\UserManagement\UserModel;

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
    ];

    protected $casts = [
        'logid' => 'integer',
        'uid' => 'integer',
        'logdate' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(UserModel::class, 'uid', 'id');
    }
}