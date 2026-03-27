<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\DeductionScheduleModel;
use App\Models\DeductionMemberModel;
use App\Models\EmployeeDeductionModel;
use App\Models\EmployeeDeductionAdjustModel;
use App\Models\Regdeduc;
use App\Models\TaxTableNameModel;
use App\Models\TaxTableNoModel;
use App\Models\DeductableContribution;
use App\Models\EmLoanModel;
use App\Models\LegacyPayReleaseModel;

class DeductionModel extends Model
{
    protected $table = 'deduction';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'code',
        'name',
        'obliga',
        'deductype',
        'contritype',
        'groupto',
        'taxable',
        'ssscon'
    ];

    public function schedules()
    {
        return $this->hasMany(DeductionScheduleModel::class, 'deducid', 'id');
    }

    public function members()
    {
        return $this->hasMany(DeductionMemberModel::class, 'deducid', 'id');
    }

    public function employeeDeductions()
    {
        return $this->hasMany(EmployeeDeductionModel::class, 'deducid', 'id');
    }

    public function employeeDeductionAdjustments()
    {
        return $this->hasMany(EmployeeDeductionAdjustModel::class, 'deducid', 'id');
    }

    public function regularDeductions()
    {
        return $this->hasMany(Regdeduc::class, 'deducid', 'id');
    }

    public function taxTableNames()
    {
        return $this->hasMany(TaxTableNameModel::class, 'deduction', 'id');
    }

    public function taxTableNos()
    {
        return $this->hasMany(TaxTableNoModel::class, 'deduction', 'id');
    }

    public function contributionBrackets()
    {
        return $this->hasMany(DeductableContribution::class, 'deduction', 'id');
    }

    public function loans()
    {
        return $this->hasMany(EmLoanModel::class, 'deduction', 'id');
    }

    public function payReleases()
    {
        return $this->hasMany(LegacyPayReleaseModel::class, 'payid', 'id');
    }


}
