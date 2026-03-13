<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OvertimeRequest extends Model
{
    protected $table = 'ovtimereq';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'emdtrid',
        'datefiling',
        'purpose',
        'dincfdate',
        'dinctdate',
        'inchr',
        'targetacc',
        'reqby',
        'notedby',
        'hrhead',
        'appro',
        'amin',
        'amout',
        'pmin',
        'pmout',
        'reqrem',
        'appnoted',
        'apphead',
        'appreq',
        'accomplish',
        'reqclaim',
        'reqfiling',
        'appreqclaim',
        'delclaim',
        'hrrec',
        'hrrecclaim',
    ];

    protected $casts = [
        'id'          => 'integer',
        'emid'        => 'integer',
        'emdtrid'     => 'integer',
        'reqby'       => 'integer',
        'notedby'     => 'integer',
        'hrhead'      => 'integer',
        'appro'       => 'integer',
        'appnoted'    => 'integer',
        'apphead'     => 'integer',
        'appreq'      => 'integer',
        'reqclaim'    => 'integer',
        'appreqclaim' => 'integer',
        'delclaim'    => 'integer',
        'hrrec'       => 'integer',
        'hrrecclaim'  => 'integer',
        'datefiling'  => 'date',
        'dincfdate'   => 'date',
        'dinctdate'   => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }
}