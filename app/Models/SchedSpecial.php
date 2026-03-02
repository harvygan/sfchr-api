<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use App\Models\EmployeeModel;
use App\Models\SchedSpecialDetModel;

class SchedSpecial extends Model
{
    protected $table = 'schedspecial';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emid',
        'lmnth',
        'lyr'
    ];

    public function employee(){
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function schedspecialdet(){
        return $this->hasMany(SchedSpecialDetModel::class, 'id', 'id');
    }

}
