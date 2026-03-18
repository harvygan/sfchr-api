<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;

class Ovtimereqapp extends Model
{
    protected $table = 'ovtimereqapp';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emid',
        'reqid',
        'reqtype',
        'rem',
    ];

    protected $casts = [
        'id' => 'integer',
        'emid' => 'integer',
        'reqid' => 'integer',
        'reqtype' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function overtimeRequest()
    {
        return $this->belongsTo(Ovtimereq::class, 'reqid', 'id');
    }
}