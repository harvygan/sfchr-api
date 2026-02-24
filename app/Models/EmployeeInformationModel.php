<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeInformationModel extends Model
{
    protected $table = 'eminfo';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'deducid',
        'zipcode',
        'street',
        'barangay',
        'municipality',
        'province',
        'age',
        'sex',
        'cstatus',
        'bdate',
        'citizenship',
        'contactno',
        'emailadd',
        'spousename',
        'contactpemer',
        'contactnoemer'
    ];
}
