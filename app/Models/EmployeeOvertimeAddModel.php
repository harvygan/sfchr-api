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
        'basedatefr',
        'basedateto',
        'ot_date',
        'ot_time_from',
        'ot_time_to',
        'ot_row_key',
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
        'basedatefr' => 'date',
        'basedateto' => 'date',
        'ot_date'    => 'date',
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
