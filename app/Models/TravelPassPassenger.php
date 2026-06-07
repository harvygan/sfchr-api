<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TravelPassPassenger extends Model {
    protected $fillable=['travel_pass_id','employee_id','sort_order','name','position','signature'];
    public function travelPass(){return $this->belongsTo(TravelPass::class);}
    public function employee(){return $this->belongsTo(EmployeeModel::class);}
}
