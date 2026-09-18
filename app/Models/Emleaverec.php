<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\LeaveCreditYearSnapshot;

class Emleaverec extends Model
{
    protected $table = 'emleaverec';
    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'emid',
        'vacleave',
        'sickleave',
        'silleave',
        'yrleave',
        'remvleave',
        'remsleave',
        'remsilleave',
        'montheffect',
    ];

    protected $casts = [
        'id' => 'integer',
        'emid' => 'integer',
        'vacleave' => 'float',
        'sickleave' => 'float',
        'silleave' => 'float',
        'yrleave' => 'integer',
        'remvleave' => 'float',
        'remsleave' => 'float',
        'remsilleave' => 'float',
        'montheffect' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }

    public function yearSnapshot()
    {
        return $this->hasOne(LeaveCreditYearSnapshot::class, 'emleaverec_id', 'id');
    }
}
