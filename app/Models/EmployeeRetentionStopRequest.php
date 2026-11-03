<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeRetentionStopRequest extends Model
{
    public const ORIGIN_EMPLOYEE_REQUEST = 'employee_request';
    public const ORIGIN_ADMIN_DIRECT = 'admin_direct';

    public const STATUS_PENDING_MANAGER = 'pending_manager';
    public const STATUS_PENDING_HR = 'pending_hr';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED_MANAGER = 'rejected_manager';
    public const STATUS_REJECTED_HR = 'rejected_hr';

    protected $table = 'employee_retention_stop_requests';
    protected $fillable = [
        'retention_request_id','retention_setting_id','employee_id','operations_manager_employee_id','reference_no','stop_reason','status','origin','direct_actor_user_id','manager_status','manager_action_user_id','manager_decided_at','manager_rejection_reason','hr_status','hr_action_user_id','hr_decided_at','hr_rejection_reason','approved_at','effective_at','employee_snapshot','operations_manager_snapshot',
    ];
    protected $casts = [
        'direct_actor_user_id' => 'integer',
        'manager_action_user_id' => 'integer',
        'hr_action_user_id' => 'integer',
        'manager_decided_at'=>'datetime',
        'hr_decided_at'=>'datetime',
        'approved_at'=>'datetime',
        'effective_at'=>'datetime',
    ];

    public function setting() { return $this->belongsTo(EmployeeRetentionSetting::class, 'retention_setting_id'); }
    public function retentionRequest() { return $this->belongsTo(EmployeeRetentionRequest::class, 'retention_request_id'); }
    public function employee() { return $this->belongsTo(EmployeeModel::class, 'employee_id'); }
    public function operationsManager() { return $this->belongsTo(EmployeeModel::class, 'operations_manager_employee_id'); }
    public function directActor() { return $this->belongsTo(UserModel::class, 'direct_actor_user_id'); }
}
