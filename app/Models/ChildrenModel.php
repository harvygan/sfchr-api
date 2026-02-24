<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChildrenModel extends Model
{
    protected $table = 'children';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'bdate',
        'chname',
        'employeeid'
    ];
}
