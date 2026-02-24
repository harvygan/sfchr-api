<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeductionTableContribution extends Model
{
    protected $table = 'deductablecontri';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'sgrage1',
        'sg',
        'ser',
        'see',
        'deduction'
    ];
}
