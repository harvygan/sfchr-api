<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PositionModel extends Model
{
    protected $table = 'emposition';
    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'title',
    ];

    public $timestamps = false;

}
