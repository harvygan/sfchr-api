<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeSalaryModel extends Model
{
    protected $table = 'emsalary';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'salid',
        'emid',
        'emstat',
        'ohs'
    ];
}
