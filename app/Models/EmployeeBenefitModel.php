<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeBenefitModel extends Model
{
    protected $table = 'embenefit';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'emid',
        'benefitid',
        'amt'
    ];
}
