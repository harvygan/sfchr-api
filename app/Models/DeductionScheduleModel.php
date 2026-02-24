<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeductionScheduleModel extends Model
{
    protected $table = 'deducsched';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'deducid',
        'econtri',
        'emcontri',
        'schedtype'
    ];
}
