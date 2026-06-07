<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TravelPassPrintSetting extends Model {
    protected $fillable=['branch_id','template_type','company_name','company_address','company_contact','company_email','show_logo','verified_by_name','verified_by_position','approved_by_name','approved_by_position','noted_by_name','noted_by_position','created_by','updated_by'];
    protected $casts=['show_logo'=>'boolean'];
    public function branch(){return $this->belongsTo(ComBranch::class);}
}
