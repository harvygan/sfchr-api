<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CacheLocksModel extends Model
{
    protected $table = 'cache_locks';
    protected $primaryKey = 'key';
    public $timestamps = false;

    protected $fillable = [
        'key',
        'owner',
        'expiration'
    ];
}
