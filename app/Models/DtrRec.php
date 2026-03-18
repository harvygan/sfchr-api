<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DtrRec extends Model
{
    protected $table = 'dtrrec';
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
        'otdtr',
        'onsite',
    ];

    protected $casts = [
        'id'      => 'integer',
        'emid'    => 'integer',
        'dtrdate' => 'date',
        'olev'    => 'integer',
        'cntprob' => 'integer',
        'otdtr'   => 'integer',
        'onsite'  => 'integer',
    ];
}