<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveFile extends Model
{
    protected $table = 'leavefile';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emid',
        'emdtrid',
        'filingdate',
        'modleave',
        'modname',
        'spentleave',
        'spentname',
        'noworkday',
        'dinctdate',
        'dincfdate',
        'slnoday',
        'vlnoday',
        'leavenoday',
        'purpose',
        'commu',
        'appday',
        'appwpay',
        'appdayname',
        'appother',
        'apprec',
        'apprecname',
        'hrapp',
        'headapp',
        'remslnoday',
        'remvlnoday',
        'hrrev',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }
}