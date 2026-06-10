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
        'dextra',
        'deduction_mode',
        'start_date',
        'end_date',
        'number_of_payments',
        'remaining_payments',
        'remaining_balance',
        'status',
        'remarks',
        'source_type',
    ];

    protected $casts = [
        'emid' => 'integer',
        'deducid' => 'integer',
        'dperiod' => 'integer',
        'eeamt' => 'float',
        'eramt' => 'float',
        'dextra' => 'float',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'number_of_payments' => 'integer',
        'remaining_payments' => 'integer',
        'remaining_balance' => 'float',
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
