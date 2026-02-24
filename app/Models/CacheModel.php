<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CacheModel extends Model
{
    protected $table = 'cache';
    protected $primaryKey = 'key';
    public $timestamps = false;

    protected $fillable = [
        'key',
        'value',
        'name',
        'expiration'
    ];
}
