<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\UserManagement\UserModel;

class CashAdvanceAdditionalDeductionRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $table = 'cash_advance_additional_deduction_requests';
    protected $fillable = ['employee_account_charge_id', 'employee_id', 'requested_amount', 'approved_amount', 'requested_effective_date', 'approved_effective_date', 'authorization_confirmed', 'employee_reason', 'status', 'rejection_reason', 'reviewer_remarks', 'reviewed_by_user_id', 'reviewed_at'];
    protected $casts = ['employee_account_charge_id' => 'integer', 'employee_id' => 'integer', 'requested_amount' => 'float', 'approved_amount' => 'float', 'requested_effective_date' => 'date', 'approved_effective_date' => 'date', 'authorization_confirmed' => 'boolean', 'reviewed_by_user_id' => 'integer', 'reviewed_at' => 'datetime'];

    public function accountCharge() { return $this->belongsTo(EmployeeAccountCharge::class, 'employee_account_charge_id'); }
    public function employee() { return $this->belongsTo(EmployeeModel::class, 'employee_id'); }
    public function approver() { return $this->belongsTo(UserModel::class, 'reviewed_by_user_id'); }
}
