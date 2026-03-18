<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DtrMac extends Model
{
    protected $table = 'dtrmac';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'ddate',
        'dtime',
        'dno',
        'dtype',
        'nlate',
        'utime',
        'nabsent',
        'novt',
        'sday',
    ];

    protected $casts = [
        'id'    => 'integer',
        'emid'  => 'integer',
        'ddate' => 'date',
        'dno'   => 'integer',
        'dtype' => 'integer',
        'sday'  => 'integer',
    ];
}