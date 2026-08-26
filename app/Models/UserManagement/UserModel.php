<?php

namespace App\Models\UserManagement;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;
use App\Models\Announcement;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Models\EmployeeRetentionSetting;
use App\Models\Memo;
use App\Models\MemoDecision;
use App\Models\PositionModel;
use App\Models\System\LogHistory;
use App\Services\Authorization\AccountContextService;

class UserModel extends Authenticatable
{
    use HasRoles;

    public const CONTEXT_EMPLOYEE = 'employee';
    public const CONTEXT_BACK_OFFICE = 'backoffice';

    protected $guard_name = 'web';
    protected $table = 'muser';
    protected $primaryKey = 'id';

    protected $fillable = [
        'levid',
        'fullname',
        'username',
        'uname',
        'dept',
        'spassword',
        'position',
        'position_id',
        'semid',
        'puid',
        'role_type',
        'employee_id',
        'account_context',
    ];

    public $timestamps = false;

    public function getAuthPassword()
    {
        return $this->spassword;
    }

    public function isEmployeeAccount(): bool
    {
        return $this->account_context === self::CONTEXT_EMPLOYEE;
    }

    public function isBackOfficeAccount(): bool
    {
        return $this->account_context === self::CONTEXT_BACK_OFFICE;
    }

    public function hasResolvedAccountContext(): bool
    {
        return $this->isEmployeeAccount() || $this->isBackOfficeAccount();
    }

    public function hasValidEmployeeContext(): bool
    {
        return app(AccountContextService::class)->isEmployee($this);
    }

    public function hasValidBackOfficeContext(): bool
    {
        return app(AccountContextService::class)->isBackOffice($this);
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function canonicalPosition()
    {
        return $this->belongsTo(PositionModel::class, 'position_id', 'id');
    }

    public function activityLogs()
    {
        return $this->hasMany(LogHistory::class, 'actor_user_id', 'id');
    }

    public function assignedMemos()
    {
        return $this->hasMany(Memo::class, 'assigned_by', 'id');
    }

    public function memoDecisions()
    {
        return $this->hasMany(MemoDecision::class, 'decided_by', 'id');
    }

    public function announcements()
    {
        return $this->hasMany(Announcement::class, 'posted_by', 'id');
    }

    public function requestedRetentionRequests()
    {
        return $this->hasMany(EmployeeRetentionRequest::class, 'requested_by_user_id', 'id');
    }

    public function approvedRetentionRequests()
    {
        return $this->hasMany(EmployeeRetentionRequest::class, 'employee_approval_user_id', 'id');
    }

    public function cancelledRetentionRequests()
    {
        return $this->hasMany(EmployeeRetentionRequest::class, 'cancelled_by_user_id', 'id');
    }

    public function retentionRequestHistories()
    {
        return $this->hasMany(EmployeeRetentionRequestHistory::class, 'actor_user_id', 'id');
    }

    public function createdRetentionSettings()
    {
        return $this->hasMany(EmployeeRetentionSetting::class, 'created_by', 'id');
    }
}
