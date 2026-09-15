<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceChargeFiling extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_DEPARTMENT_APPROVED = 'department_approved';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_DISAPPROVED = 'disapproved';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'service_charge_filings';

    protected $fillable = [
        'employee_id',
        'payroll_period_id',
        'payroll_month',
        'payroll_year',
        'payroll_period',
        'filing_date',
        'service_charge_amount',
        'reason',
        'remarks',
        'status',
        'filed_by',
        'department_approver_employee_id',
        'department_approver_source',
        'checked_by',
        'checked_at',
        'approved_by',
        'approved_at',
        'disapproved_by',
        'disapproved_at',
        'disapproval_reason',
        'cancelled_by',
        'cancelled_at',
        'payroll_id',
        'payrelease_id',
        'applied_to_payroll',
        'applied_at',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'payroll_period_id' => 'integer',
        'payroll_month' => 'integer',
        'payroll_year' => 'integer',
        'payroll_period' => 'integer',
        'filing_date' => 'date:Y-m-d',
        'service_charge_amount' => 'float',
        'filed_by' => 'integer',
        'department_approver_employee_id' => 'integer',
        'checked_by' => 'integer',
        'checked_at' => 'datetime:Y-m-d H:i:s',
        'approved_by' => 'integer',
        'approved_at' => 'datetime:Y-m-d H:i:s',
        'disapproved_by' => 'integer',
        'disapproved_at' => 'datetime:Y-m-d H:i:s',
        'cancelled_by' => 'integer',
        'cancelled_at' => 'datetime:Y-m-d H:i:s',
        'payroll_id' => 'integer',
        'payrelease_id' => 'integer',
        'applied_to_payroll' => 'boolean',
        'applied_at' => 'datetime:Y-m-d H:i:s',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function payrollPeriodRecord()
    {
        return $this->belongsTo(Payperiodrec::class, 'payroll_period_id', 'id');
    }

    public function filedByEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'filed_by', 'id');
    }

    public function departmentApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id', 'id');
    }

    public function checkedByEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'checked_by', 'id');
    }

    public function approvedByEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'approved_by', 'id');
    }

    public function disapprovedByEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'disapproved_by', 'id');
    }

    public function cancelledByEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'cancelled_by', 'id');
    }
}
