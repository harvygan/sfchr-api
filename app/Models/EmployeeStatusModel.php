<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeStatusModel extends Model
{
    protected $table = 'emstatus';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'name'
    ];
}
