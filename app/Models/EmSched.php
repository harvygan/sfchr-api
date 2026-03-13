<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;

class EmSched extends Model
{
    protected $table = 'emsched';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'sday',
        'sinam',
        'soutam',
        'sinpm',
        'soutpm',
        'sinot',
        'soutot',
    ];

    protected $casts = [
        'id' => 'integer',
        'emid' => 'integer',
        'sday' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }
}