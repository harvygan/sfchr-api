<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Upriv extends Model
{
    protected $table = 'upriv';
    protected $primaryKey = 'privid';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'privtit',
        'ptype',
    ];
}
