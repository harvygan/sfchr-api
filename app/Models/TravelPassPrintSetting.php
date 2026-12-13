<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TravelPassPrintSetting extends Model {
    protected $fillable=['branch_id','approver_employee_id','president_employee_id','template_type','company_name','company_office','company_address','company_contact','company_email','show_logo','verified_by_name','verified_by_position','approved_by_name','approved_by_position','noted_by_name','noted_by_position','created_by','updated_by'];
    protected $casts=['show_logo'=>'boolean'];
    public function branch(){return $this->belongsTo(ComBranch::class);}
    public function approver(){return $this->belongsTo(EmployeeModel::class,'approver_employee_id');}
    public function president(){return $this->belongsTo(EmployeeModel::class,'president_employee_id');}
}
