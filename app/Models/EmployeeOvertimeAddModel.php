<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\BenefitModel;

class EmployeeOvertimeAddModel extends Model
{
    protected $table = 'emotadd';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'emdtrid',
        'paymon',
        'payyr',
        'paytype',
        'payeeamt',
        'payrelease',
        'monot',
        'yrot',
        'typeot',
        'benid',
    ];

    protected $casts = [
        'id'         => 'integer',
        'emid'       => 'integer',
        'emdtrid'    => 'integer',
        'paytype'    => 'integer',
        'payeeamt'   => 'float',
        'payrelease' => 'integer',
        'typeot'     => 'integer',
        'benid'      => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function benefit()
    {
        return $this->belongsTo(BenefitModel::class, 'benid', 'id');
    }

    public function employeeByDtr()
    {
        return $this->belongsTo(EmployeeModel::class, 'emdtrid', 'dtrid');
    }

}