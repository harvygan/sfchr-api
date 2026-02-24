<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ulevel extends Model
{
    protected $table = 'ulevel';
    protected $primaryKey = 'levid';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'code',
        'stats',
    ];
}
