<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\DeductionModel;

class EmployeeDeductionModel extends Model
{
    protected $table = 'emdeduc';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'emid',
        'deducid',
        'regdeduc',
        'dperiod',
        'eeamt',
        'eramt',
        'dextra'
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
