<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmSched extends Model
{
    protected $table = 'emsched';
    public $timestamps = false;
    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'emid',
        'sday',
        'sinam',
        'soutam',
        'sinpm',
        'soutpm',
        'sinot',
        'soutot'    
    ];

}
