<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\OBTime;
use App\Models\EmployeeModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;

class Obtimerec extends Model
{
    protected $table = 'obtimerec';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emdtrid',
        'obtimeid',
        'typerec',
        'ddate',
        'tinam',
        'toutam',
        'tinpm',
        'toutpm',
        'obtype',
    ];

    public function obTime()
    {
        return $this->belongsTo(OBTime::class, 'obtimeid', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emdtrid', 'dtrid');
    }

        public function department()
    {
        return $this->hasOneThrough(
            DepartmentModel::class,
            EmployeeModel::class,
            'dtrid',   // employee.dtrid
            'id',      // comoffice.id
            'emdtrid', // obtimerec.emdtrid
            'dept'     // employee.dept
        );
    }

    public function branch()
    {
        return $this->hasOneThrough(
            ComBranch::class,
            EmployeeModel::class,
            'dtrid',   // employee.dtrid
            'id',      // combranch.id
            'emdtrid', // obtimerec.emdtrid
            'branch'   // employee.branch
        );
    }

}
