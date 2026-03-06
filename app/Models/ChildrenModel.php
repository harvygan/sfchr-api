<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChildrenModel extends Model
{
    protected $table = 'emchildren';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'name',
        'bdate',
        'emid'
    ];
}
