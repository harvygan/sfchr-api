<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxTableNameModel extends Model
{
    protected $table = 'taxtablename';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'deduction',
        'taxtitle'
    ];

}
