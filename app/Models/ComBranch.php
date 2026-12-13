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


class ComBranch extends Model
{
    protected $table = 'combranch';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'code',
        'name',
        'address',
        'telno',
        'headid',
        'emplat',
        'emplng',
        'geofence_radius',
        'geofence_unit',
        'geofence_shape',
        'geofence_polygon',
        'account_filter_enabled',
    ];

    protected $casts = [
        'id' => 'integer',
        'headid' => 'integer',
        'account_filter_enabled' => 'boolean',
        'geofence_radius' => 'decimal:3',
        'geofence_polygon' => 'array',
    ];

    public function head()
    {
        return $this->belongsTo(UserModel::class, 'headid', 'id');
    }

    public function employees()
    {
        return $this->hasMany(EmployeeModel::class, 'branch', 'id');
    }

    public function departments()
    {
        return $this->hasMany(DepartmentModel::class, 'combranch', 'id');
    }

    public function officialBusinessFiles()
    {
        return $this->hasManyThrough(
            OBTime::class,
            EmployeeModel::class,
            'branch',  // employee.branch
            'dtremid', // obtime.dtremid
            'id',      // combranch.id
            'dtrid'    // employee.dtrid
        )->where('obtime.typerec', 1);
    }

        public function overtimeRequests()
    {
        return $this->hasManyThrough(
            Ovtimereq::class,
            EmployeeModel::class,
            'branch',   // employee.branch
            'emdtrid',  // ovtimereq.emdtrid
            'id',       // combranch.id
            'dtrid'     // employee.dtrid
        );
    }

    public function overtimeEntries()
    {
        return $this->hasManyThrough(
            Ovtime::class,
            EmployeeModel::class,
            'branch',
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
            'branch',   // employee.branch
            'dtremid',  // ovtimerec.dtremid
            'id',       // combranch.id
            'dtrid'     // employee.dtrid
        );
    }

    public function overtimeSettings()
    {
        return $this->hasManyThrough(
            Ovtimeset::class,
            EmployeeModel::class,
            'branch',   // employee.branch
            'dtremid',  // ovtimeset.dtremid
            'id',       // combranch.id
            'dtrid'     // employee.dtrid
        );
    }

    public function leaveFiles()
    {
        return $this->hasManyThrough(
            LeaveFile::class,
            EmployeeModel::class,
            'branch', // employee.branch
            'emid',   // leavefile.emid
            'id',     // combranch.id
            'id'      // employee.id
        );
    }

    public function specialSchedules()
    {
        return $this->hasManyThrough(
            SchedSpecial::class,
            EmployeeModel::class,
            'branch', // employee.branch
            'emid',   // schedspecial.emid
            'id',     // combranch.id
            'dtrid'   // employee.dtrid
        );
    }

    public function travelOrders()
    {
        return $this->hasManyThrough(
            OBTime::class,
            EmployeeModel::class,
            'branch',   // employee.branch
            'dtremid',  // obtime.dtremid
            'id',       // combranch.id
            'dtrid'     // employee.dtrid
        )->where('obtime.typerec', 3);
    }

    public function travelPasses()
    {
        return $this->hasMany(TravelPass::class, 'branch_id', 'id');
    }

    public function travelPassPrintSetting()
    {
        return $this->hasOne(TravelPassPrintSetting::class, 'branch_id', 'id');
    }

    public function branding()
    {
        return $this->hasOne(BranchBranding::class, 'branch_id', 'id');
    }

    public function payReleases()
    {
        return $this->hasManyThrough(
            LegacyPayReleaseModel::class,
            EmployeeModel::class,
            'branch',
            'emid',
            'id',
            'id'
        );
    }


}
