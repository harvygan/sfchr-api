<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchedSpecialDetModel extends Model
{
    protected $table = 'schedspecialdet';
    public $timestamps = false;
    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'schedspec',
        'specdate',
        'amintime',
        'amouttime',
        'pmintime',
        'pmouttime',
        'aminottime',
        'amoutottime',
        'pminottime',
        'pmoutottime'
    ];
}
