<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeRetentionRequestHistory extends Model
{
    protected $table = 'employee_retention_request_histories';
    public $timestamps = false;

    protected $fillable = [
        'employee_retention_request_id',
        'employee_id',
        'action',
        'description',
        'old_values',
        'new_values',
        'actor_user_id',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_retention_request_id' => 'integer',
        'employee_id' => 'integer',
        'old_values' => 'array',
        'new_values' => 'array',
        'actor_user_id' => 'integer',
        'created_at' => 'datetime',
    ];

    public function retentionRequest()
    {
        return $this->belongsTo(EmployeeRetentionRequest::class, 'employee_retention_request_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function actorUser()
    {
        return $this->belongsTo(UserModel::class, 'actor_user_id', 'id');
    }
}
