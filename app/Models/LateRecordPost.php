<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\LeaveCreditRecord;
use App\Models\EmployeeModel;

class LateRecordPost extends Model
{
    protected $table = 'laterecordpost';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'nolate',
        'nod',
        'nohr',
        'nomin',
        'recmon',
        'recyr',
        'rtype',
        'crtype',
        'postdate',
        'postad',
        'postype',
        'basedatefr',
        'basedateto',
    ];

    protected $casts = [
        'id'       => 'integer',
        'emid'     => 'integer',
        'nolate'   => 'integer',
        'nod'      => 'integer',
        'nohr'     => 'integer',
        'nomin'    => 'integer',
        'rtype'    => 'integer',
        'crtype'   => 'integer',
        'postad'   => 'integer',
        'postype'  => 'integer',
        'postdate' => 'date',
        'basedatefr' => 'date',
        'basedateto' => 'date',
    ];

    public function leaveCreditRecords()
    {
        return $this->hasMany(LeaveCreditRecord::class, 'recid', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }
}
