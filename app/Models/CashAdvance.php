<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class CashAdvance extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_ONGOING = 'ongoing';
    public const STATUS_FULLY_PAID = 'fully_paid';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'cash_advances';

    protected $fillable = [
        'employee_id',
        'requested_amount',
        'approved_amount',
        'purpose',
        'preferred_terms',
        'requested_at',
        'authorized_for_deduction',
        'authorized_at',
        'authorized_by_user_id',
        'status',
        'approved_by_user_id',
        'approved_at',
        'rejected_by_user_id',
        'rejected_at',
        'rejected_reason',
        'remarks',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'requested_amount' => 'float',
        'approved_amount' => 'float',
        'requested_at' => 'datetime',
        'authorized_for_deduction' => 'boolean',
        'authorized_at' => 'datetime',
        'authorized_by_user_id' => 'integer',
        'approved_by_user_id' => 'integer',
        'approved_at' => 'datetime',
        'rejected_by_user_id' => 'integer',
        'rejected_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function authorizedBy()
    {
        return $this->belongsTo(UserModel::class, 'authorized_by_user_id', 'id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(UserModel::class, 'approved_by_user_id', 'id');
    }

    public function rejectedBy()
    {
        return $this->belongsTo(UserModel::class, 'rejected_by_user_id', 'id');
    }

    public function employeeAccountCharge()
    {
        return $this->hasOne(EmployeeAccountCharge::class, 'source_id', 'id')
            ->where('source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE);
    }
}
