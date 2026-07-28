<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Payperiodrec;
use App\Models\BenefitModel;
use App\Models\DeductionModel;

class LegacyPayReleaseModel extends Model
{
    protected $table = 'payrelease';
    protected $primaryKey = 'emid';
    public $timestamps = false;
    public $incrementing = false;

    protected $fillable = [
        'emid',
        'payid',
        'lmnth',
        'lyr',
        'payprd',
        'payroll_coverage_type',
        'payroll_coverage_from',
        'payroll_coverage_to',
        'paytype',
        'eeamt',
        'eramt',
        'payrel',
        'lnid',
        'employee_account_charge_id',
        'employee_account_charge_schedule_id',
        'charge_source_type',
        'employee_retention_transaction_id',
        'retention_source_type',
        'service_charge_filing_id',
        'service_charge_source_type',
        'travel_order_id',
        'travel_order_source_type',
        'empro',
        'onhold',
    ];

    protected $casts = [
        'emid' => 'integer',
        'payid' => 'integer',
        'lmnth' => 'integer',
        'lyr' => 'integer',
        'payprd' => 'integer',
        'payroll_coverage_from' => 'date',
        'payroll_coverage_to' => 'date',
        'paytype' => 'integer',
        'eeamt' => 'float',
        'eramt' => 'float',
        'payrel' => 'integer',
        'lnid' => 'integer',
        'employee_account_charge_id' => 'integer',
        'employee_account_charge_schedule_id' => 'integer',
        'employee_retention_transaction_id' => 'integer',
        'service_charge_filing_id' => 'integer',
        'travel_order_id' => 'integer',
        'empro' => 'integer',
        'onhold' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function loan()
    {
        return $this->belongsTo(EmLoanModel::class, 'lnid', 'id');
    }

    public function accountCharge()
    {
        return $this->belongsTo(EmployeeAccountCharge::class, 'employee_account_charge_id', 'id');
    }

    public function accountChargeSchedule()
    {
        return $this->belongsTo(EmployeeAccountChargeSchedule::class, 'employee_account_charge_schedule_id', 'id');
    }

    public function retentionTransaction()
    {
        return $this->belongsTo(EmployeeRetentionTransaction::class, 'employee_retention_transaction_id', 'id');
    }

    public function period()
    {
        return $this->belongsTo(Payperiodrec::class, 'payprd', 'id');
    }

    public function benefit()
    {
        return $this->belongsTo(BenefitModel::class, 'payid', 'id');
    }

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'payid', 'id');
    }

}
