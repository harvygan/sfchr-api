<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ovtime extends Model
{
    protected $table = 'ovtime';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emdtrid',
        'dfdate',
        'dtdate',
        'lpurpos',
        'inam',
        'outam',
        'inpm',
        'outpm',
        'ratehr',
        'benifid',
        'otreq',

    ];
}
