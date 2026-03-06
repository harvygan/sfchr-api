<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use App\Models\DepartmentModel;
use App\Models\ComBranch;
use App\Models\PositionModel;
use App\Models\TaxTableNameModel;
use App\Models\EmployeeBenefitModel;
use App\Models\EmployeeBenefitAdjustModel;
use App\Models\EmployeeDeductionModel;
use App\Models\EmployeeDeductionAdjustModel;
use App\Models\EmployeeLateDeductionModel;
use App\Models\EmployeeOvertimeAddModel;
use App\Models\EmployeeInformationModel;
use App\Models\EmployeeStatusModel;
use App\Models\ChildrenModel;
use App\Models\EmprevDesignationModel;

class EmployeeModel extends Model
{
    protected $table = 'employee';
    protected $primaryKey = 'id';
    public $timestamps = false;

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
        'designation',
        'branch',
        'dept',
        'accname',
        'accpass',
        'emrem',
        'emremark',
        'empos',
        'dateeffect',
        'dateperma',
        'dateregsign',
        'reasonforresign',
        'lastdaywork',
        'superid',
        'emploc',
    ];

    protected $casts = [
        'id' => 'integer',
        'branch' => 'integer',
        'dept' => 'integer',
        'emremark' => 'integer',
        'empos' => 'integer',
        'superid' => 'integer',
        'emrem' => 'integer',
    ];

    public function department()
    {
        return $this->belongsTo(DepartmentModel::class, 'dept', 'id');
    }

    public function branchDetail()
    {
        return $this->belongsTo(ComBranch::class, 'branch', 'id');
    }

    public function previousDesignations()
    {
        return $this->hasMany(EmprevDesignationModel::class, 'emid', 'id');
    }

    public function position()
    {
        return $this->belongsTo(PositionModel::class, 'empos', 'id');
    }

    public function taxExemption()
    {
        return $this->belongsTo(TaxTableNameModel::class, 'taxexemp', 'id');
    }

    public function children()
    {
        return $this->hasMany(ChildrenModel::class, 'emid', 'id');
    }

    public function supervisor()
    {
        return $this->belongsTo(EmployeeModel::class, 'superid', 'id');
    }

    public function eminfo()
    {
        return $this->hasOne(EmployeeInformationModel::class, 'id', 'id');
    }

    public function emstatus()
    {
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