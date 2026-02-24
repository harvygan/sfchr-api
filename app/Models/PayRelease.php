<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\PayReleaseNetModel;
use App\Models\PayAdjustmentModel;

class PayRelease extends Model
{
    protected $table = 'pay_release';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'cutoff_from',
        'cutoff_to',
        'basic_pay',
        'allowance',
        'ot_pay',
        'gross_pay'
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    // belongs to employee
    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    // one payroll -> one net pay
    public function net()
    {
        return $this->hasOne(PayReleaseNetModel::class, 'emid', 'emid');
    }

    // optional: adjustments
    public function adjustments()
    {
        return $this->hasMany(PayAdjustmentModel::class, 'emid', 'emid');
    }
}
