<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\OBTime;
use App\Models\EmployeeModel;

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

}
