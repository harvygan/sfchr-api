<?php

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;

class LogHistory extends Model
{
    protected $table = 'ulog';

    protected $fillable = [
        'logid',
        'uid',
        'activity',
        'logdate',
        'actionType'
    ];

    public $timestamps = false;
}
