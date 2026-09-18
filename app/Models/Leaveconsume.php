<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;

class Leaveconsume extends Model
{
    protected $table = 'leaveconsume';
    public $timestamps = false;
    protected $primaryKey = 'int';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'int',
        'leavefile',
        'datefile',
        'sl',
        'vl',
        'dateeffect',
        'emid',
    ];

    protected $casts = [
        'int' => 'integer',
        'leavefile' => 'integer',
        'sl' => 'float',
        'vl' => 'float',
        'sil' => 'float',
        'emid' => 'integer',
        'datefile' => 'date',
        'dateeffect' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function leaveFile()
    {
        return $this->belongsTo(LeaveFile::class, 'leavefile', 'id');
    }

}
