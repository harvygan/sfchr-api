<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\SchedSpecialDetModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;

class SchedSpecial extends Model
{
    protected $table = 'schedspecial';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emid',
        'lmnth',
        'lyr',
        'initialized_from_weekly_at',
        'is_active',
    ];

    protected $casts = [
        'initialized_from_weekly_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }

    public function details()
    {
        return $this->hasMany(SchedSpecialDetModel::class, 'schedspec', 'id');
    }

    public function branch()
    {
        return $this->hasOneThrough(
            ComBranch::class,
            EmployeeModel::class,
            'dtrid',  // employee.dtrid
            'id',     // combranch.id
            'emid',   // schedspecial.emid
            'branch'  // employee.branch
        );
    }

    public function department()
    {
        return $this->hasOneThrough(
            DepartmentModel::class,
            EmployeeModel::class,
            'dtrid',  // employee.dtrid
            'id',     // comoffice.id
            'emid',   // schedspecial.emid
            'dept'    // employee.dept
        );
    }
}
