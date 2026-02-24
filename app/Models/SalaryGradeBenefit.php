<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryGradeBenefit extends Model
{
    protected $table = 'salarygradebeni';
    public $timestamps = false;
    protected $primaryKey = 'id';

    protected $fillable = ['id', 'sgid','benid','sgamnt'];

    

}

