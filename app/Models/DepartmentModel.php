<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use App\Models\OBTime;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;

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
    ];

    protected $casts = [
        'id' => 'integer',
        'combranch' => 'integer',
        'headid' => 'integer',
    ];

    public function branch()
    {
        return $this->belongsTo(ComBranch::class, 'combranch', 'id');
    }

    public function head()
    {
        return $this->belongsTo(UserModel::class, 'headid', 'id');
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
        )->where('obtime.typerec', 2);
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
}