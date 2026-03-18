<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\Ovtime;
use App\Models\Ovtimereq;
use App\Models\BenefitModel;

class Ovtimerec extends Model
{
    protected $table = 'ovtimerec';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'dtremid',
        'ovtimeid',
        'ddate',
        'ftime',
        'ratehr',
        'benifid',
        'nohrs',
        'inam',
        'outam',
        'inpm',
        'outpm',
        'otreq',
    ];

    protected $casts = [
        'id' => 'integer',
        'dtremid' => 'integer',
        'ovtimeid' => 'integer',
        'benifid' => 'integer',
        'otreq' => 'integer',
        'ratehr' => 'float',
        'nohrs' => 'float',
        'ddate' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'dtremid', 'dtrid');
    }

    public function overtime()
    {
        return $this->belongsTo(Ovtime::class, 'ovtimeid', 'id');
    }

    public function overtimeRequest()
    {
        return $this->belongsTo(Ovtimereq::class, 'otreq', 'id');
    }

    public function benefit()
    {
        return $this->belongsTo(BenefitModel::class, 'benifid', 'id');
    }
}