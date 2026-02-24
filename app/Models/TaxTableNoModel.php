<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxTableNoModel extends Model
{
    protected $table = 'taxtableno';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'noh',
        'rexem',
        'rstaus',
        'deduction'
    ];

}
