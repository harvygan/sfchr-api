<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use App\Models\OBTime;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;
use App\Models\Ovtime;
use App\Models\Ovtimerec;
use App\Models\Ovtimeset;
use App\Models\LeaveFile;
use App\Models\SchedSpecial;
use App\Models\LegacyPayReleaseModel;

class DepartmentModel extends Model
{
    protected $table = 'comoffice';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'combranch',
        'code',
        'name',
        'headid',
        'department_head_employee_id',
        'substitute_head_employee_id',
    ];

    protected $casts = [
        'id' => 'integer',
        'combranch' => 'integer',
        'headid' => 'integer',
        'department_head_employee_id' => 'integer',
        'substitute_head_employee_id' => 'integer',
    ];

    public function branch()
    {
        return $this->belongsTo(ComBranch::class, 'combranch', 'id');
    }

    public function head()
    {
        return $this->belongsTo(UserModel::class, 'headid', 'id');
    }

    public function departmentHead()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_head_employee_id', 'id');
    }

    public function substituteHead()
    {
        return $this->belongsTo(EmployeeModel::class, 'substitute_head_employee_id', 'id');
    }

    public function employees()
    {
        return $this->hasMany(EmployeeModel::class, 'dept', 'id');
    }

        public function officialBusinessFiles()
    {
        return $this->hasManyThrough(
            OBTime::class,
            EmployeeModel::class,
            'dept',    // employee.dept
            'dtremid', // obtime.dtremid
            'id',      // comoffice.id
            'dtrid'    // employee.dtrid
        )->where('obtime.typerec', 1);
    }

    public function overtimeRequests()
    {
        return $this->hasManyThrough(
            Ovtimereq::class,
            EmployeeModel::class,
            'dept',     // employee.dept
            'emdtrid',  // ovtimereq.emdtrid
            'id',       // comoffice.id
            'dtrid'     // employee.dtrid
        );
    }

    public function overtimeEntries()
    {
        return $this->hasManyThrough(
            Ovtime::class,
            EmployeeModel::class,
            'dept',
            'dtremid',
            'id',
            'dtrid'
        );
    }

    public function overtimeRecords()
    {
        return $this->hasManyThrough(
            Ovtimerec::class,
            EmployeeModel::class,
            'dept',
            'dtremid',
            'id',
            'dtrid'
        );
    }

    public function overtimeSettings()
    {
        return $this->hasManyThrough(
            Ovtimeset::class,
            EmployeeModel::class,
            'dept',
            'dtremid',
            'id',
            'dtrid'
        );
    }

    public function leaveFiles()
    {
        return $this->hasManyThrough(
            LeaveFile::class,
            EmployeeModel::class,
            'dept',  // employee.dept
            'emid',  // leavefile.emid
            'id',    // comoffice.id
            'id'     // employee.id
        );
    }

    public function specialSchedules()
    {
        return $this->hasManyThrough(
            SchedSpecial::class,
            EmployeeModel::class,
            'dept',  // employee.dept
            'emid',  // schedspecial.emid
            'id',    // comoffice.id
            'dtrid'  // employee.dtrid
        );
    }

    public function travelOrders()
    {
        return $this->hasManyThrough(
            OBTime::class,
            EmployeeModel::class,
            'dept',     // employee.dept
            'dtremid',  // obtime.dtremid
            'id',       // comoffice.id
            'dtrid'     // employee.dtrid
        )->where('obtime.typerec', 3);
    }

    public function payReleases()
    {
        return $this->hasManyThrough(
            LegacyPayReleaseModel::class,
            EmployeeModel::class,
            'dept',
            'emid',
            'id',
            'id'
        );
    }

    
}
