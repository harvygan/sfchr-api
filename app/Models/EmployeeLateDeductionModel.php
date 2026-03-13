<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeLateDeductionModel extends Model
{
    protected $table = 'emlatededuc';
    public $timestamps = false;

    protected $primaryKey = 'emid';
    public $incrementing = false;
    protected $keyType = 'int';

    protected $fillable = [
        'emid',
        'emdtrid',
        'nolate',
        'crday',
        'crhr',
        'crmn',
        'crsalday',
        'crsalhr',
        'crsalmn',
        'paymon',
        'payyr',
        'paytype',
        'paymonpost',
        'payyrpost',
        'paytypepost',
        'payeeamt',
        'payroll',
        'deducid',
        'postad'
    ];
}