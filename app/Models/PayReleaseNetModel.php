<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\PayReleaseModel;

class PayReleaseNetModel extends Model
{
    protected $table = 'pay_release_net';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'sss',
        'philhealth',
        'pagibig',
        'tax',
        'total_deductions',
        'net_pay'
    ];

    // relationships

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function payroll()
    {
        return $this->belongsTo(PayReleaseModel::class, 'emid', 'emid');
    }
}
