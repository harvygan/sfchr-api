<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use App\Models\DepartmentModel;
use App\Models\ComBranch;
use App\Models\PositionModel;

use App\Models\EmployeeBenefitModel;
use App\Models\EmployeeBenefitAdjustModel;
use App\Models\EmployeeDeductionModel;
use App\Models\EmployeeDeductionAdjustModel;
use App\Models\EmployeeLateDeductionModel;
use App\Models\EmployeeOvertimeAddModel;
use App\Models\EmployeeInformationModel;
use App\Models\EmployeeStatusModel;

class EmployeeModel extends Model
{
    protected $table = 'employee';
    public $timestamps = false;
    protected $primaryKey = 'id';

    protected $fillable = [
        'bankacc',
        'ecode',
        'dtrid',
        'lname',
        'fname',
        'mname',
        'bday',
        'taxexemp',
        'sssno',
        'tin',
        'philno',
        'pagibigmid',
        'pagibigtrack',
        'entrydate',

        'branch',
        'dept',

        'empos',
        'emrem',

        'emremark',
        'dateeffect',
        'dateperma',

        'dateregsign',
        'reasonforresign',
        'lastdaywork',

        'superid'
    ];

    public function department()
    {
        return $this->belongsTo(DepartmentModel::class, 'dept', 'id');
    }

    public function branchDetail()
    {
        return $this->belongsTo(ComBranch::class, 'branch', 'id');
    }

    public function position()
    {
        // employee.empos (FK) -> position.id (PK)
        return $this->belongsTo(PositionModel::class, 'empos', 'id');
    }

    public function eminfo(){
        return $this->belongsTo(EmployeeInformationModel::class, 'id', 'id');
    }

    public function emstatus(){
        return $this->belongsTo(EmployeeStatusModel::class, 'id', 'id');
    }

    public function benefits()
    {
        return $this->hasMany(EmployeeBenefitModel::class, 'emid', 'id');
    }

    public function benefitAdjustments()
    {
        return $this->hasMany(EmployeeBenefitAdjustModel::class, 'emid', 'id');
    }

    public function deductions()
    {
        return $this->hasMany(EmployeeDeductionModel::class, 'emid', 'id');
    }

    public function deductionAdjustments()
    {
        return $this->hasMany(EmployeeDeductionAdjustModel::class, 'emid', 'id');
    }

    public function lateDeductions()
    {
        return $this->hasMany(EmployeeLateDeductionModel::class, 'emid', 'id');
    }

    public function overtimePays()
    {
        return $this->hasMany(EmployeeOvertimeAddModel::class, 'emid', 'id');
    }
}
