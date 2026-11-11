<?php
namespace App\Models;
use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
class TravelPass extends Model {
    protected $fillable=['employee_id','branch_id','operations_manager_employee_id','department_approver_employee_id','department_approver_source','driver','vehicle_plate','travel_date','time_out','time_in','purpose','allowance_type','allowance_rate','allowance_days','allowance_amount','allowance_remarks','is_payrollable','approved_allowance_amount','allowance_approval_remarks','allowance_approved_by','allowance_approved_at','allowance_applied_to_payroll','allowance_payroll_id','allowance_payrelease_id','allowance_applied_at','status','approved_at','rejected_at','rejection_reason','action_user_id','action_ip','action_user_agent','dtr_synced_at','created_by','updated_by'];
    protected $casts=['travel_date'=>'date','department_approver_employee_id'=>'integer','approved_at'=>'datetime','rejected_at'=>'datetime','dtr_synced_at'=>'datetime','is_payrollable'=>'boolean','allowance_applied_to_payroll'=>'boolean','allowance_approved_at'=>'datetime','allowance_applied_at'=>'datetime','allowance_rate'=>'decimal:2','allowance_days'=>'decimal:2','allowance_amount'=>'decimal:2','approved_allowance_amount'=>'decimal:2'];
    public function employee(){return $this->belongsTo(EmployeeModel::class);}
    public function branch(){return $this->belongsTo(ComBranch::class);}
    public function operationsManager(){return $this->belongsTo(EmployeeModel::class,'operations_manager_employee_id');}
    public function departmentApprover(){return $this->belongsTo(EmployeeModel::class,'department_approver_employee_id');}
    public function actionUser(){return $this->belongsTo(UserModel::class,'action_user_id');}
    public function passengers(){return $this->hasMany(TravelPassPassenger::class)->orderBy('sort_order');}
    public function dtrRecords(){return $this->hasMany(OBTime::class,'travel_pass_id');}
}
