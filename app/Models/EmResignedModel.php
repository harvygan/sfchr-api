<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmResignedModel extends Model
{
    protected $table = 'emresigned';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'emid',
        'datefile',
        'reason',
        'dateeffect',
        'remarks',
        'clearance',
        'status',
        'filed_by',
        'approved_by',
        'approved_at',
        'disapproved_by',
        'disapproved_at',
        'cancelled_by',
        'cancelled_at',
        'action_remarks',
    ];

    protected $casts = [
        'id'             => 'integer',
        'emid'           => 'integer',
        'datefile'       => 'date:Y-m-d',
        'dateeffect'     => 'date:Y-m-d',
        'remarks'        => 'integer',
        'clearance'      => 'integer',
        'filed_by'       => 'integer',
        'approved_by'    => 'integer',
        'approved_at'    => 'datetime',
        'disapproved_by' => 'integer',
        'disapproved_at' => 'datetime',
        'cancelled_by'   => 'integer',
        'cancelled_at'   => 'datetime',
    ];

    protected $appends = [
        'status_label',
        'approved_by_name',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function remark()
    {
        return $this->belongsTo(EmployeeRemarkModel::class, 'remarks', 'id');
    }

    public function filedBy()
    {
        return $this->belongsTo(UserModel::class, 'filed_by', 'id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(UserModel::class, 'approved_by', 'id');
    }

    public function disapprovedBy()
    {
        return $this->belongsTo(UserModel::class, 'disapproved_by', 'id');
    }

    public function cancelledBy()
    {
        return $this->belongsTo(UserModel::class, 'cancelled_by', 'id');
    }

    public function getClearanceLabelAttribute(): string
    {
        return match ((int) $this->clearance) {
            1 => 'Pending',
            2 => 'Cleared',
            3 => 'Uncleared',
            default => '',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ((string) ($this->status ?? 'pending')) {
            'approved' => 'Approved',
            'disapproved' => 'Disapproved',
            'cancelled' => 'Cancelled',
            default => 'Pending',
        };
    }

    public function getApprovedByNameAttribute(): string
    {
        $user = $this->approvedBy;

        if (! $user) {
            return '';
        }

        return $user->fullname ?: ($user->username ?: ($user->uname ?: ''));
    }
}
