<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;

class Evaluatorleave extends Model
{
    protected $table = 'evaluatorleave'; // verify actual table name
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
    ];

    protected $casts = [
        'id' => 'integer',
        'emid' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function hrHeadOvertimeRequests()
    {
        return $this->hasMany(Ovtimereq::class, 'hrhead', 'emid');
    }

}