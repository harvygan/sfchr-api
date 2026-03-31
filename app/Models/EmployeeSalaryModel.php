<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\SalaryGrade;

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

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function salaryGrade()
    {
        return $this->belongsTo(SalaryGrade::class, 'salid', 'id');
    }

}
