<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\Ovtimereqapp;
use App\Models\Ovtime;
use App\Models\Ovtimerec;

class Ovtimereq extends Model
{
    protected $table = 'ovtimereq';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'id',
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
        'id' => 'integer',
        'emid' => 'integer',
        'emdtrid' => 'integer',
        'reqby' => 'integer',
        'notedby' => 'integer',
        'hrhead' => 'integer',
        'appro' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function employeeByDtr()
    {
        return $this->belongsTo(EmployeeModel::class, 'emdtrid', 'dtrid');
    }

    public function requestedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'reqby', 'id');
    }

    public function notedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'notedby', 'id');
    }

    public function hrHeadEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'hrhead', 'id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'appro', 'id');
    }

    public function isDeleted(): bool
    {
        return (int) ($this->delclaim ?? 0) === 1;
    }

    public function isFullyApproved(): bool
    {
        return (int) ($this->appreq ?? 0) === 1;
    }

    public function isPendingImmediateSuperior(): bool
    {
        return (int) ($this->appnoted ?? 0) === 0
            && (int) ($this->apphead ?? 0) === 0
            && (int) ($this->appreq ?? 0) === 0
            && !$this->isDeleted();
    }

    public function isPendingHrad(): bool
    {
        return (int) ($this->appnoted ?? 0) === 1
            && (int) ($this->apphead ?? 0) === 0
            && (int) ($this->appreq ?? 0) === 0
            && !$this->isDeleted();
    }

    public function isPendingApprovingAuthority(): bool
    {
        return (int) ($this->appnoted ?? 0) === 1
            && (int) ($this->apphead ?? 0) === 1
            && (int) ($this->appreq ?? 0) === 0
            && !$this->isDeleted();
    }

    public function approvalLogs()
    {
        return $this->hasMany(Ovtimereqapp::class, 'reqid', 'id');
    }

    public function overtimeEntries()
    {
        return $this->hasMany(Ovtime::class, 'otreq', 'id');
    }

    public function overtimeRecords()
    {
        return $this->hasMany(Ovtimerec::class, 'otreq', 'id');
    }

}