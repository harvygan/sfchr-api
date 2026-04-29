<?php

namespace App\Models\UserManagement;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;
use App\Models\Announcement;
use App\Models\EmployeeModel;
use App\Models\Memo;
use App\Models\MemoDecision;
use App\Models\System\LogHistory;

class UserModel extends Authenticatable
{
    use HasRoles;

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
        'semid',
        'puid',
        'role_type',
        'employee_id',
    ];

    public $timestamps = false;

    public function getAuthPassword()
    {
        return $this->spassword;
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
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
}
