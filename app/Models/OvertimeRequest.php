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
        'ot_start_at',
        'ot_end_at',
        'approved_payable_start_at',
        'approved_payable_end_at',
        'manual_adjustment_reason',
        'manually_adjusted_by',
        'manually_adjusted_at',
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
        'ot_start_at' => 'datetime',
        'ot_end_at' => 'datetime',
        'approved_payable_start_at' => 'datetime',
        'approved_payable_end_at' => 'datetime',
        'manually_adjusted_by' => 'integer',
        'manually_adjusted_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }
}
