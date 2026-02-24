<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryGrade extends Model
{
    protected $table = 'salarygrade';
    public $timestamps = false;
    protected $primaryKey = 'id';

    protected $fillable = [
        'code',
        'sgamount',
        'sghalf',
        'dayamt',
        'hramt',
        'mnamt'
    ];
}
