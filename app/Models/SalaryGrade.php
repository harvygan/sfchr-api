<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Empayroll;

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

    public function payrollEntries()
    {
        return $this->hasMany(Empayroll::class, 'bdid', 'id');
    }

    public function salaryGradeBenefits()
    {
        return $this->hasMany(SalaryGradeBenefit::class, 'sgid', 'id');
    }

    public function benefits()
    {
        return $this->belongsToMany(BenefitModel::class, 'salarygradebeni', 'sgid', 'benid')
            ->withPivot('id', 'sgamnt');
    }
}
