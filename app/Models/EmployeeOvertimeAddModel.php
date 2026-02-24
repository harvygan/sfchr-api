<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeOvertimeAddModel extends Model
{
    protected $table = 'emotadd';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'emid',
        'emdtrid',
        'paymon',
        'payyr',
        'paytype',
        'payeeamt',
        'payrelease',
        'monot',
        'yrot',
        'typeot',
        'beneid'
    ];
}
