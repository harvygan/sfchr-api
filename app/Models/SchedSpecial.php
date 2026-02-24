<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use App\Models\EmployeeModel;

class SchedSpecial extends Model
{
    protected $table = 'schedspecial';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emid',
        'lmnth',
        'lyr'
    ];

}
