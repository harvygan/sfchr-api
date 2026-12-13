<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\Leaveconsume;
use App\Models\LeaveCreditRecord;
use App\Models\Leavehrapp;
use App\Models\Leavesuperapp;
use App\Models\DepartmentModel;
use App\Models\ComBranch;
use App\Models\EmployeePositionModel;
use App\Models\EmployeeInformationModel;
use App\Models\EmployeeSalaryModel;

class LeaveFile extends Model
{
    protected $table = 'leavefile';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emid',
        'emdtrid',
        'branch_id_at_filing',
        'filingdate',
        'modleave',
        'modname',
        'spentleave',
        'spentname',
        'noworkday',
        'duration_type',
        'dinctdate',
        'dincfdate',
        'slnoday',
        'vlnoday',
        'leavenoday',
        'purpose',
        'commu',
        'appday',
        'appwpay',
        'appdayname',
        'appother',
        'apprec',
        'apprecname',
        'hrapp',
        'headapp',
        'remslnoday',
        'remvlnoday',
        'hrrev',
        'department_approver_source',
    ];

    protected $casts = [
        'id' => 'integer',
        'emid' => 'integer',
        'emdtrid' => 'integer',
        'branch_id_at_filing' => 'integer',
        'modleave' => 'integer',
        'spentleave' => 'integer',
        'noworkday' => 'float',
        'duration_type' => 'string',
        'slnoday' => 'float',
        'vlnoday' => 'float',
        'leavenoday' => 'float',
        'commu' => 'integer',
        'appday' => 'float',
        'appwpay' => 'float',
        'appother' => 'float',
        'apprec' => 'integer',
        'hrapp' => 'integer',
        'headapp' => 'integer',
        'remslnoday' => 'float',
        'remvlnoday' => 'float',
        'silnoday' => 'float',
        'remsilnoday' => 'float',
        'hrrev' => 'integer',
        'department_approver_source' => 'string',
        'filingdate' => 'date',
        'dinctdate' => 'date',
        'dincfdate' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function branchAtFiling()
    {
        return $this->belongsTo(ComBranch::class, 'branch_id_at_filing', 'id');
    }

    public function employeeByDtr()
    {
        return $this->belongsTo(EmployeeModel::class, 'emdtrid', 'dtrid');
    }

    public function hrApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'hrapp', 'id');
    }

    public function headApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'headapp', 'id');
    }

    public function obTimes()
    {
        return $this->hasMany(OBTime::class, 'leavefile', 'id');
    }

    public function leaveConsumptions()
    {
        return $this->hasMany(Leaveconsume::class, 'leavefile', 'id');
    }

    public function leaveCreditRecords()
    {
        return $this->hasMany(LeaveCreditRecord::class, 'leavefile', 'id');
    }

    public function hrApprovalRecord()
    {
        return $this->hasOne(Leavehrapp::class, 'leavefile', 'id');
    }

    public function fundingAllocations()
    {
        return $this->hasMany(LeaveRequestFundingAllocation::class, 'leavefile_id', 'id');
    }

    public function supervisorApprovalRecord()
    {
        return $this->hasOne(Leavesuperapp::class, 'leavefile', 'id');
    }


    public function scopePendingApproval($query)
    {
        return $query->where(function ($query) {
            $query->whereNull('apprec')
                ->orWhere('apprec', 0);
        });
    }

    public function isPendingApproval(): bool
    {
        return (int) ($this->apprec ?? 0) === 0
            && ((float) ($this->appday ?? 0) + (float) ($this->appwpay ?? 0) + (float) ($this->appother ?? 0)) <= 0;
    }

    public function isApproved(): bool
    {
        return (int) ($this->apprec ?? 0) === 1
            || ((float) ($this->appday ?? 0) + (float) ($this->appwpay ?? 0) + (float) ($this->appother ?? 0)) > 0;
    }

    public function isDisapproved(): bool
    {
        return (int) ($this->apprec ?? 0) === 2;
    }

    public function employeeDepartment()
    {
        return $this->hasOneThrough(
            DepartmentModel::class,
            EmployeeModel::class,
            'id',    // employee.id
            'id',    // comoffice.id
            'emid',  // leavefile.emid
            'dept'   // employee.dept
        );
    }

    public function employeeBranch()
    {
        return $this->hasOneThrough(
            ComBranch::class,
            EmployeeModel::class,
            'id',     // employee.id
            'id',     // combranch.id
            'emid',   // leavefile.emid
            'branch'  // employee.branch
        );
    }

    public function employeePosition()
    {
        return $this->hasOneThrough(
            EmployeePositionModel::class,
            EmployeeModel::class,
            'id',    // employee.id
            'id',    // emposition.id
            'emid',  // leavefile.emid
            'empos'  // employee.empos
        );
    }

    public function employeeInformation()
    {
        return $this->hasOneThrough(
            EmployeeInformationModel::class,
            EmployeeModel::class,
            'id',    // employee.id
            'id',    // eminfo.id
            'emid',  // leavefile.emid
            'id'     // employee.id
        );
    }

    public function employeeSalary()
    {
        return $this->hasOneThrough(
            EmployeeSalaryModel::class,
            EmployeeModel::class,
            'id',    // employee.id
            'emid',  // emsalary.emid
            'emid',  // leavefile.emid
            'id'     // employee.id
        );
    }

}
