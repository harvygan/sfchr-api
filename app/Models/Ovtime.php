<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;
use App\Models\Ovtimerec;
use App\Models\Ovtimeset;
use App\Models\BenefitModel;

class Ovtime extends Model
{
    protected $table = 'ovtime';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'dtremid',
        'dfdate',
        'dtdate',
        'lpurpos',
        'inam',
        'outam',
        'inpm',
        'outpm',
        'ratehr',
        'benifid',
        'otreq',
    ];

    protected $casts = [
        'id' => 'integer',
        'dtremid' => 'integer',
        'benifid' => 'integer',
        'otreq' => 'integer',
        'ratehr' => 'float',
        'dfdate' => 'date',
        'dtdate' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'dtremid', 'dtrid');
    }

    public function overtimeRequest()
    {
        return $this->belongsTo(Ovtimereq::class, 'otreq', 'id');
    }

    public function records()
    {
        return $this->hasMany(Ovtimerec::class, 'ovtimeid', 'id');
    }

    public function settings()
    {
        return $this->hasMany(Ovtimeset::class, 'ovtimeid', 'id');
    }

    public function benefit()
    {
        return $this->belongsTo(BenefitModel::class, 'benifid', 'id');
    }
}