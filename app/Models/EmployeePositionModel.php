<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeePositionModel extends Model
{
    protected $table = 'emposition';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'title'
    ];
}
