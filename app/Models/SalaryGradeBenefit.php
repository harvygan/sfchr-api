<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryGradeBenefit extends Model
{
    protected $table = 'salarygradebeni';
    public $timestamps = false;
    protected $primaryKey = 'id';

    protected $fillable = ['id', 'sgid','benid','sgamnt'];

    public function salaryGrade()
    {
        return $this->belongsTo(SalaryGrade::class, 'sgid', 'id');
    }

    public function benefit()
    {
        return $this->belongsTo(BenefitModel::class, 'benid', 'id');
    }

}

