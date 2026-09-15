<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\BenefitModel;

class EmployeeBenefitModel extends Model
{
    protected $table = 'embenefit';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'emid',
        'benefitid',
        'schedtype',
        'amt'
    ];

    protected $casts = [
        'schedtype' => 'integer',
        'amt' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function benefit()
    {
        return $this->belongsTo(BenefitModel::class, 'benefitid', 'id');
    }

}
