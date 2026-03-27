<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\DeductionModel;
use App\Models\BenefitModel;

class Paycontribreak extends Model
{
    protected $table = 'paycontribreak';
    protected $primaryKey = 'id';
    public $incrementing = true;
    public $timestamps = false;

    protected $fillable = [
        'id',
        'payid',
        'paytype',
        'amount',
        'lmnth',
        'lyr',
        'emid',
        'payprd',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'payid', 'id');
    }

    public function benefit()
    {
        return $this->belongsTo(BenefitModel::class, 'payid', 'id');
    }

}
