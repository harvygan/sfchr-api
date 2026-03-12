<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchedSpecial extends Model
{
    protected $table = 'schedspecial';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emid',
        'lmnth',
        'lyr'
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }

    public function details()
    {
        return $this->hasMany(SchedSpecialDetModel::class, 'schedspec', 'id');
    }
}