<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeChargeAuthorizationHistory extends Model
{
    public const UPDATED_AT = null;
    protected $table = 'employee_charge_authorization_histories';
    protected $guarded = ['id'];
    protected $casts = ['request_id' => 'integer', 'employee_id' => 'integer', 'actor_user_id' => 'integer', 'metadata' => 'array', 'created_at' => 'datetime'];

    public function request() { return $this->belongsTo(EmployeeChargeAuthorizationRequest::class, 'request_id'); }
    public function actorUser() { return $this->belongsTo(UserModel::class, 'actor_user_id'); }
}
