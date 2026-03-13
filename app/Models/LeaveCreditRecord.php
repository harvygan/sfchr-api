<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\LateRecordPost;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\OBTime;


class LeaveCreditRecord extends Model
{
    protected $table = 'leavecreditrec';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emdtrid',
        'recid',
        'typerec',
        'sickrec',
        'vacrec',
        'yrlv',
        'sickrecnot',
        'vacrecnot',
        'postad',
        'leavefile',
    ];

    protected $casts = [
        'id'         => 'integer',
        'emdtrid'    => 'integer',
        'recid'      => 'integer',
        'typerec'    => 'integer',
        'sickrec'    => 'float',
        'vacrec'     => 'float',
        'yrlv'       => 'integer',
        'sickrecnot' => 'float',
        'vacrecnot'  => 'float',
        'postad'     => 'integer',
        'leavefile'  => 'integer',
    ];

    public function lateRecordPost()
    {
        return $this->belongsTo(LateRecordPost::class, 'recid', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emdtrid', 'dtrid');
    }

    public function leaveFile()
    {
        return $this->belongsTo(LeaveFile::class, 'leavefile', 'id');
    }

    public function obTime()
    {
        return $this->belongsTo(OBTime::class, 'recid', 'id');
    }

}