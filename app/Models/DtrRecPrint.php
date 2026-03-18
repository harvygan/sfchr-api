<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DtrRecPrint extends Model
{
    protected $table = 'dtrrecprint';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'dtrdate',
        'amin',
        'amout',
        'pmin',
        'pmout',
        'otin',
        'otout',
        'olev',
        'cntprob',
    ];

    protected $casts = [
        'id'      => 'integer',
        'emid'    => 'integer',
        'dtrdate' => 'date',
        'olev'    => 'integer',
        'cntprob' => 'integer',
    ];
}