<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
        'filingdate' => 'date',
        'dfdate' => 'date',
        'dtdate' => 'date',
        'dateresume' => 'date',
    ];

    
    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'dtremid', 'dtrid');
    }

   
    public function notedEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'noteid', 'id');
    }
}