<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\BenefitModel;

class EmployeeBenefitAdjustModel extends Model
{
    protected $table = 'embenefitadjust';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'benefitid',
        'emid',
        'amt',
        'period',
        'mnth',
        'yr'
    ];

    public function employee(){
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function benefit(){
        return $this->belongsTo(BenefitModel::class, 'benefitid', 'id');
    }

}
