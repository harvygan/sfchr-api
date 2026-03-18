<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\Ovtime;
use App\Models\BenefitModel;

class Ovtimeset extends Model
{
    protected $table = 'ovtimeset';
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
    ];

    protected $casts = [
        'id' => 'integer',
        'dtremid' => 'integer',
        'ovtimeid' => 'integer',
        'benifid' => 'integer',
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

    public function benefit()
    {
        return $this->belongsTo(BenefitModel::class, 'benifid', 'id');
    }
}