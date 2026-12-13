<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class TravelPass extends Model
{
    protected $fillable = [
        'employee_id', 'branch_id', 'operations_manager_employee_id',
        'department_approver_employee_id', 'president_approver_employee_id',
        'department_approver_source', 'two_stage_approval', 'recommended_at',
        'recommended_by_user_id', 'driver', 'vehicle_plate', 'travel_date',
        'time_of_travel', 'destination_from', 'destination', 'time_out', 'time_in',
        'purpose', 'allowance_type', 'allowance_rate', 'allowance_days',
        'allowance_amount', 'allowance_remarks', 'is_payrollable',
        'approved_allowance_amount', 'allowance_approval_remarks',
        'allowance_approved_by', 'allowance_approved_at',
        'allowance_applied_to_payroll', 'allowance_payroll_id',
        'allowance_payrelease_id', 'allowance_applied_at', 'status',
        'approved_at', 'rejected_at', 'rejection_reason', 'action_user_id',
        'action_ip', 'action_user_agent', 'dtr_synced_at', 'guard_log_status',
        'trip_out_date', 'trip_out_time', 'trip_out_meter_reading',
        'trip_out_fuel_amount', 'trip_out_guard_employee_id', 'trip_in_date',
        'trip_in_time', 'trip_in_meter_reading', 'trip_in_fuel_amount',
        'trip_in_guard_employee_id', 'guard_log_remarks', 'guard_log_saved_by',
        'guard_log_saved_at', 'guard_log_submitted_by', 'guard_log_submitted_at',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'two_stage_approval' => 'boolean',
        'recommended_at' => 'datetime',
        'travel_date' => 'date',
        'trip_out_date' => 'date',
        'trip_in_date' => 'date',
        'department_approver_employee_id' => 'integer',
        'president_approver_employee_id' => 'integer',
        'trip_out_guard_employee_id' => 'integer',
        'trip_in_guard_employee_id' => 'integer',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'dtr_synced_at' => 'datetime',
        'guard_log_saved_at' => 'datetime',
        'guard_log_submitted_at' => 'datetime',
        'is_payrollable' => 'boolean',
        'allowance_applied_to_payroll' => 'boolean',
        'allowance_approved_at' => 'datetime',
        'allowance_applied_at' => 'datetime',
        'allowance_rate' => 'decimal:2',
        'allowance_days' => 'decimal:2',
        'allowance_amount' => 'decimal:2',
        'approved_allowance_amount' => 'decimal:2',
        'trip_out_meter_reading' => 'decimal:2',
        'trip_out_fuel_amount' => 'decimal:2',
        'trip_in_meter_reading' => 'decimal:2',
        'trip_in_fuel_amount' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class);
    }

    public function branch()
    {
        return $this->belongsTo(ComBranch::class);
    }

    public function printSetting()
    {
        return $this->belongsTo(TravelPassPrintSetting::class, 'branch_id', 'branch_id');
    }

    public function operationsManager()
    {
        return $this->belongsTo(EmployeeModel::class, 'operations_manager_employee_id');
    }

    public function departmentApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id');
    }

    public function presidentApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'president_approver_employee_id');
    }

    public function actionUser()
    {
        return $this->belongsTo(UserModel::class, 'action_user_id');
    }

    public function passengers()
    {
        return $this->hasMany(TravelPassPassenger::class)->orderBy('sort_order');
    }

    public function dtrRecords()
    {
        return $this->hasMany(OBTime::class, 'travel_pass_id');
    }

    public function tripOutGuard()
    {
        return $this->belongsTo(EmployeeModel::class, 'trip_out_guard_employee_id');
    }

    public function tripInGuard()
    {
        return $this->belongsTo(EmployeeModel::class, 'trip_in_guard_employee_id');
    }

    public function approvalStageLabel(): string
    {
        if (! $this->two_stage_approval) {
            return 'Approval';
        }

        return $this->recommended_at ? 'President' : 'Vice President for Administration';
    }

    public function currentApproverEmployeeId(): ?int
    {
        if (! $this->two_stage_approval) {
            return null;
        }

        $id = $this->recommended_at
            ? $this->president_approver_employee_id
            : $this->department_approver_employee_id;

        return $id ? (int) $id : null;
    }

    public function isActionableBy(int $employeeId): bool
    {
        return $this->status === 'pending'
            && (! $this->two_stage_approval || $this->currentApproverEmployeeId() === $employeeId);
    }
}
