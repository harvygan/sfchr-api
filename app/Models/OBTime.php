<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\Obtimerec;
use App\Models\LeaveCreditRecord;
use App\Models\Obtimetravel;


class OBTime extends Model
{
    protected $table = 'obtime';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'dtremid',
        'filingdate',
        'dfdate',
        'dtdate',
        'lpurpos',
        'typerec',
        'noday',
        'slnoday',
        'vlnoday',
        'tinam',
        'toutam',
        'tinpm',
        'toutpm',
        'klev',
        'obtype',
        'emreq',
        'aplv',
        'typeofleave',
        'dateresume',
        'superid',
        'saplv',
        'suppapp',
        'noteid',
        'noteapp',
        'approvid',
        'approapp',
        'placevisit',
        'leavefile',
        'leavefileapp'
    ];

    protected $casts = [
        'dtremid' => 'integer',
        'typerec' => 'integer',
        'noday' => 'float',
        'slnoday' => 'float',
        'vlnoday' => 'float',
        'obtype' => 'integer',
        'emreq' => 'integer',
        'aplv' => 'integer',
        'saplv' => 'integer',
        'noteid' => 'integer',
        'noteapp' => 'integer',
        'approvid' => 'integer',
        'approapp' => 'integer',
        'leavefile' => 'integer',
        'leavefileapp' => 'integer',

        'filingdate' => 'date',
        'dfdate' => 'date',
        'dtdate' => 'date',
        'dateresume' => 'date',
    ];

    /**
     * Employee relationship
     * employee.dtrid = obtime.dtremid
     */
    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'dtremid', 'dtrid');
    }

    /**
     * Noted by employee
     */
    public function notedEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'noteid', 'id');
    }

    /**
     * Approved by employee
     */
    public function approvedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'approvid', 'id');
    }

        public function leaveFile()
    {
        return $this->belongsTo(LeaveFile::class, 'leavefile', 'id');
    }

    public function supervisor()
    {
        return $this->belongsTo(EmployeeModel::class, 'superid', 'id');
    }

    public function dailyRecords()
    {
        return $this->hasMany(Obtimerec::class, 'obtimeid', 'id');
    }

    public function leaveCreditRecords()
    {
        return $this->hasMany(LeaveCreditRecord::class, 'recid', 'id');
    }

        public function travelDetails()
    {
        return $this->hasMany(Obtimetravel::class, 'obtime', 'id');
    }

}