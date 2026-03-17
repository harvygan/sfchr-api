<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use App\Models\OBTime;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;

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
    ];

    protected $casts = [
        'id' => 'integer',
        'headid' => 'integer',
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
        )->where('obtime.typerec', 2);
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

}