<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\DeductionModel;
use App\Models\EmployeeModel;

class TaxTableNameModel extends Model
{
    protected $table = 'taxtablename';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'deduction',
        'taxtitle'
    ];

    public function deductionDetail()
    {
        return $this->belongsTo(DeductionModel::class, 'deduction', 'id');
    }

    public function employees()
    {
        return $this->hasMany(EmployeeModel::class, 'taxexemp', 'id');
    }


}
