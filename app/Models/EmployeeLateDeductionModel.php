<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\DeductionModel;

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
        'postad',
        'basedatefr',
        'basedateto'
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function employeeByDtr()
    {
        return $this->belongsTo(EmployeeModel::class, 'emdtrid', 'dtrid');
    }

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deducid', 'id');
    }

}
