<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dinfo extends Model
{
    protected $table = 'dinfo';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'combranch',
        'code',
        'name',
        'headid',
    ];
}
