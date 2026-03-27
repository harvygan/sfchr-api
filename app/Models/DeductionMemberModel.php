<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\DeductionModel;
use App\Models\EmployeeModel;
use App\Models\TaxTableNameModel;

class DeductionMemberModel extends Model
{
    protected $table = 'deducmember';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'deducid',
        'employee',
        'ftax'
    ];

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deducid', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee', 'id');
    }

    public function taxTableName()
    {
        return $this->belongsTo(TaxTableNameModel::class, 'ftax', 'id');
    }

}
