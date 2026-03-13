<?php

namespace App\Models\System;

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
    ];

    protected $casts = [
        'logid' => 'integer',
        'uid' => 'integer',
        'logdate' => 'datetime',
    ];
}