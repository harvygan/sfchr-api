<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TravelPass extends Model {
    protected $fillable=['employee_id','branch_id','operations_manager_employee_id','driver','vehicle_plate','travel_date','time_out','time_in','purpose','status','approved_at','rejected_at','rejection_reason','action_user_id','action_ip','action_user_agent','dtr_synced_at','created_by','updated_by'];
    protected $casts=['travel_date'=>'date','approved_at'=>'datetime','rejected_at'=>'datetime','dtr_synced_at'=>'datetime'];
    public function employee(){return $this->belongsTo(EmployeeModel::class);}
    public function branch(){return $this->belongsTo(ComBranch::class);}
    public function operationsManager(){return $this->belongsTo(EmployeeModel::class,'operations_manager_employee_id');}
    public function passengers(){return $this->hasMany(TravelPassPassenger::class)->orderBy('sort_order');}
    public function dtrRecords(){return $this->hasMany(OBTime::class,'travel_pass_id');}
}
