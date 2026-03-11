<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\DeductionModel;

class EmployeeDeductionAdjustModel extends Model
{
    protected $table = 'emdeducadjust';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'deducid',
        'emid',
        'amt',
        'period',
        'mnth',
        'yr'
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deducid', 'id');
    }
}