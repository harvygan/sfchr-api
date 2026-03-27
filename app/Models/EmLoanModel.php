<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmLoanModel extends Model
{
    protected $table = 'emloan';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'employee',
        'deduction',
        'loanamt',
        'amortization',
        'nomnth',
        'smnth',
        'emnth',
        'ldate',
        'lperiod',
        'accntno',
        'loanstatus',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee' => 'integer',
        'deduction' => 'integer',
        'loanamt' => 'float',
        'amortization' => 'float',
        'nomnth' => 'integer',
        'lperiod' => 'integer',
        'loanstatus' => 'integer',
         'ldate' => 'date:Y-m-d',
    ];

    public function employeeDetail()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee', 'id');
    }

    public function deductionDetail()
    {
        return $this->belongsTo(DeductionModel::class, 'deduction', 'id');
    }

    public function payReleases()
    {
        return $this->hasMany(LegacyPayReleaseModel::class, 'lnid', 'id');
    }
    
    public function schedules()
    {
        return $this->hasMany(EmLoanScheduleModel::class, 'emloan', 'id');
    }

}