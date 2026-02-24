<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeDeductionModel extends Model
{
    protected $table = 'emdeduc';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'emid',
        'deducid',
        'regdeduc',
        'dperiod',
        'eeamt',
        'eramt',
        'dextra'
    ];
}
