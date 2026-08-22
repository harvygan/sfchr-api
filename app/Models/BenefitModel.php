<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Ovtime;
use App\Models\Ovtimerec;
use App\Models\Ovtimeset;
use App\Models\EmployeeBenefitModel;
use App\Models\EmployeeBenefitAdjustModel;
use App\Models\EmployeeOvertimeAddModel;
use App\Models\LegacyPayReleaseModel;

class BenefitModel extends Model
{
    protected $table = 'benefit';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'code',
        'name',
        'contri',
        'tax',
        'typebeni',
        'ratebeni',
        'computation_type',
        'per_day_half_day_mode',
        'ssscon',
    ];

    public function schedules()
    {
        return $this->hasMany(BenefitScheduleModel::class, 'beneid');
    }

    public function overtimeEntries()
    {
        return $this->hasMany(Ovtime::class, 'benifid', 'id');
    }

    public function overtimeRecords()
    {
        return $this->hasMany(Ovtimerec::class, 'benifid', 'id');
    }

    public function overtimeSettings()
    {
        return $this->hasMany(Ovtimeset::class, 'benifid', 'id');
    }

    public function employeeBenefits()
    {
        return $this->hasMany(EmployeeBenefitModel::class, 'benefitid', 'id');
    }

    public function employeeBenefitAdjustments()
    {
        return $this->hasMany(EmployeeBenefitAdjustModel::class, 'benefitid', 'id');
    }

    public function overtimeAdditions()
    {
        return $this->hasMany(EmployeeOvertimeAddModel::class, 'benid', 'id');
    }

    public function payReleases()
    {
        return $this->hasMany(LegacyPayReleaseModel::class, 'payid', 'id');
    }

}
