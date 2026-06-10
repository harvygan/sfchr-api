<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;

class EmSched extends Model
{
    protected $table = 'emsched';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'sday',
        'sinam',
        'soutam',
        'sinpm',
        'soutpm',
        'sinot',
        'soutot',
        'effective_date',
        'end_date',
    ];

    protected $casts = [
        'id' => 'integer',
        'emid' => 'integer',
        'sday' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function branch()
    {
        return $this->hasOneThrough(
            ComBranch::class,
            EmployeeModel::class,
            'id',     // employee.id
            'id',     // combranch.id
            'emid',   // emsched.emid
            'branch'  // employee.branch
        );
    }

    public function department()
    {
        return $this->hasOneThrough(
            DepartmentModel::class,
            EmployeeModel::class,
            'id',    // employee.id
            'id',    // comoffice.id
            'emid',  // emsched.emid
            'dept'   // employee.dept
        );
    }
}
