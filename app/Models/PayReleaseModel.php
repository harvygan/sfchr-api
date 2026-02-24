<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\PayReleaseNetModel;
use App\Models\PayAdjustmentModel;

class PayReleaseModel extends Model
{
    protected $table = 'pay_release';
    protected $primaryKey = 'id';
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

    // relationships

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function net()
    {
        return $this->hasOne(PayReleaseNetModel::class, 'emid', 'emid');
    }

    public function adjustments()
    {
        return $this->hasMany(PayAdjustmentModel::class, 'emid', 'emid');
    }
}
