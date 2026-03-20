<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;

class DtrRec extends Model
{
    protected $table = 'dtrrec';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'dtrdate',
        'amin',
        'amout',
        'pmin',
        'pmout',
        'otin',
        'otout',
        'olev',
        'cntprob',
        'otdtr',
        'onsite',
    ];

    protected $casts = [
        'id'      => 'integer',
        'emid'    => 'integer',
        'dtrdate' => 'date',
        'olev'    => 'integer',
        'cntprob' => 'integer',
        'otdtr'   => 'integer',
        'onsite'  => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }

    public function branch()
    {
        return $this->hasOneThrough(
            ComBranch::class,
            EmployeeModel::class,
            'dtrid',
            'id',
            'emid',
            'branch'
        );
    }

    public function department()
    {
        return $this->hasOneThrough(
            DepartmentModel::class,
            EmployeeModel::class,
            'dtrid',
            'id',
            'emid',
            'dept'
        );
    }
}