<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvalTime extends Model
{
    protected $table = 'evaltime';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emdtrid',
        'ddate',
        'nlateam',
        'nlateoutam',
        'nlatepm',
        'nlateoutpm',
        'otime',
        'dtype',
        'nday',
    ];

    protected $casts = [
        'id'          => 'integer',
        'emdtrid'     => 'integer',
        'ddate'       => 'date',
        'nlateam'     => 'integer',
        'nlateoutam'  => 'integer',
        'nlatepm'     => 'integer',
        'nlateoutpm'  => 'integer',
        'otime'       => 'integer',
        'dtype'       => 'integer',
        'nday'        => 'string',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emdtrid', 'dtrid');
    }

    public function getAmLateMinutesAttribute(): int
    {
        return (int) ($this->nlateam ?? 0) + (int) ($this->nlateoutam ?? 0);
    }

    public function getPmLateMinutesAttribute(): int
    {
        return (int) ($this->nlatepm ?? 0) + (int) ($this->nlateoutpm ?? 0);
    }

    public function getTotalLateMinutesAttribute(): int
    {
        return $this->am_late_minutes + $this->pm_late_minutes;
    }
}