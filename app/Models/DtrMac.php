<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\EvalTime;

class DtrMac extends Model
{
    protected $table = 'dtrmac';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'ddate',
        'dtime',
        'dno',
        'dtype',
        'nlate',
        'utime',
        'nabsent',
        'novt',
        'sday',
    ];

    protected $casts = [
        'id'    => 'integer',
        'emid'  => 'integer',
        'ddate' => 'date',
        'dno'   => 'integer',
        'dtype' => 'integer',
        'sday'  => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }

    public function dtrRecord()
    {
        return $this->hasOne(DtrRec::class, 'emid', 'emid')
            ->whereColumn('dtrrec.dtrdate', 'dtrmac.ddate');
    }

    public function dtrPrintRecord()
    {
        return $this->hasOne(DtrRecPrint::class, 'emid', 'emid')
            ->whereColumn('dtrrecprint.dtrdate', 'dtrmac.ddate');
    }

    public function evaluation()
    {
        return $this->hasOne(EvalTime::class, 'emdtrid', 'emid')
            ->whereColumn('evaltime.ddate', 'dtrmac.ddate');
    }

}