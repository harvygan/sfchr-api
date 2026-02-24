<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeBenefitAdjustModel extends Model
{
    protected $table = 'embenefitadjust';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'benefitid',
        'emid',
        'amt',
        'period',
        'mnth',
        'yr'
    ];
}
