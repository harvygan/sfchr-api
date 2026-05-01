<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeRetentionWithdrawalRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_RELEASED = 'released';

    protected $table = 'employee_retention_withdrawal_requests';

    protected $fillable = [
        'employee_id',
        'requested_amount',
        'current_balance_at_request',
        'status',
        'request_reason',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'released_by',
        'released_at',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_id' => 'integer',
        'requested_amount' => 'float',
        'current_balance_at_request' => 'float',
        'approved_by' => 'integer',
        'approved_at' => 'datetime',
        'released_by' => 'integer',
        'released_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function transactions()
    {
        return $this->hasMany(EmployeeRetentionTransaction::class, 'withdrawal_request_id', 'id');
    }

    public function approver()
    {
        return $this->belongsTo(UserModel::class, 'approved_by', 'id');
    }

    public function releaser()
    {
        return $this->belongsTo(UserModel::class, 'released_by', 'id');
    }
}
