<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeDeductionAdjustModel extends Model
{
    protected $table = 'table';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'deducid',
        'emid',
        'amt',
        'period',
        'mnth',
        'yr'
    ];
}
