<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;

class Emleaverec extends Model
{
    protected $table = 'emleaverec';
    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'emid',
        'vacleave',
        'sickleave',
        'yrleave',
        'remvleave',
        'remsleave',
        'montheffect',
    ];

    protected $casts = [
        'id' => 'integer',
        'emid' => 'integer',
        'vacleave' => 'float',
        'sickleave' => 'float',
        'yrleave' => 'integer',
        'remvleave' => 'float',
        'remsleave' => 'float',
        'montheffect' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }
}