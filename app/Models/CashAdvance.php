<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class CashAdvance extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_ONGOING = 'ongoing';
    public const STATUS_FULLY_PAID = 'fully_paid';
    public const STATUS_CANCELLED = 'cancelled';
    public const MANAGER_STATUS_PENDING = 'pending';
    public const MANAGER_STATUS_APPROVED = 'approved';
    public const MANAGER_STATUS_REJECTED = 'rejected';
    public const WORKFLOW_DEPARTMENT_HEAD_SUBSTITUTE_V1 = 'department_head_substitute_v1';
    public const WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2 = 'branch_department_approver_v2';
    public const FILING_GATE_ACTIONABLE = 'actionable';
    public const FILING_GATE_HELD = 'held';

    protected $table = 'cash_advances';

    protected $fillable = [
        'employee_id',
        'branch_id_at_filing',
        'requested_amount',
        'approved_amount',
        'purpose',
        'preferred_terms',
        'requested_at',
        'authorized_for_deduction',
        'authorized_at',
        'authorized_by_user_id',
        'requires_manager_approval',
        'operations_manager_employee_id',
        'department_approver_employee_id',
        'department_approver_source',
        'workflow_version',
        'approved_by_employee_id',
        'operations_manager_status',
        'operations_manager_approved_at',
        'operations_manager_rejected_at',
        'operations_manager_rejection_reason',
        'operations_manager_action_user_id',
        'operations_manager_action_ip',
        'operations_manager_action_user_agent',
        'employee_signature_path',
        'cash_advance_letter_path',
        'cash_advance_letter_original_name',
        'cash_advance_letter_mime_type',
        'cash_advance_letter_size_bytes',
        'cash_advance_letter_checksum_sha256',
        'existing_balance_amount',
        'status',
        'approved_by_user_id',
        'approved_at',
        'rejected_by_user_id',
        'rejected_at',
        'rejected_reason',
        'remarks',
        'cash_advance_purpose_id',
        'purpose_name_snapshot',
        'purpose_is_priority_snapshot',
        'purpose_specify',
        'payable_term_months',
        'filing_gate_status',
        'held_at',
        'released_at',
        'hold_reason',
        'released_by_user_id',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'branch_id_at_filing' => 'integer',
        'requested_amount' => 'float',
        'approved_amount' => 'float',
        'requested_at' => 'datetime',
        'authorized_for_deduction' => 'boolean',
        'authorized_at' => 'datetime',
        'authorized_by_user_id' => 'integer',
        'requires_manager_approval' => 'boolean',
        'operations_manager_employee_id' => 'integer',
        'department_approver_employee_id' => 'integer',
        'approved_by_employee_id' => 'integer',
        'operations_manager_approved_at' => 'datetime',
        'operations_manager_rejected_at' => 'datetime',
        'operations_manager_action_user_id' => 'integer',
        'cash_advance_letter_size_bytes' => 'integer',
        'existing_balance_amount' => 'float',
        'approved_by_user_id' => 'integer',
        'approved_at' => 'datetime',
        'rejected_by_user_id' => 'integer',
        'rejected_at' => 'datetime',
        'cash_advance_purpose_id' => 'integer',
        'purpose_is_priority_snapshot' => 'boolean',
        'payable_term_months' => 'integer',
        'held_at' => 'datetime',
        'released_at' => 'datetime',
        'released_by_user_id' => 'integer',
    ];

    public function usesDepartmentApproverWorkflow(): bool
    {
        return in_array($this->workflow_version, [
            self::WORKFLOW_DEPARTMENT_HEAD_SUBSTITUTE_V1,
            self::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2,
        ], true);
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function branchAtFiling()
    {
        return $this->belongsTo(ComBranch::class, 'branch_id_at_filing', 'id');
    }

    public function scopeActionable(Builder $query): Builder
    {
        if (Schema::hasColumn($this->getTable(), 'filing_gate_status')) {
            $query->where($this->getTable() . '.filing_gate_status', self::FILING_GATE_ACTIONABLE);
        }

        return $query;
    }

    public function isHeldByFilingGate(): bool
    {
        return (string) $this->filing_gate_status === self::FILING_GATE_HELD;
    }

    public function filingGateLabel(): string
    {
        return $this->isHeldByFilingGate()
            ? 'Held until the approval queue reopens'
            : 'Actionable';
    }

    public function configuredPurpose()
    {
        return $this->belongsTo(CashAdvancePurpose::class, 'cash_advance_purpose_id');
    }

    public function authorizedBy()
    {
        return $this->belongsTo(UserModel::class, 'authorized_by_user_id', 'id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(UserModel::class, 'approved_by_user_id', 'id');
    }

    public function operationsManager()
    {
        return $this->belongsTo(EmployeeModel::class, 'operations_manager_employee_id', 'id');
    }

    public function approvedByEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'approved_by_employee_id', 'id');
    }

    public function departmentApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id', 'id');
    }

    public function operationsManagerActionUser()
    {
        return $this->belongsTo(UserModel::class, 'operations_manager_action_user_id', 'id');
    }

    public function rejectedBy()
    {
        return $this->belongsTo(UserModel::class, 'rejected_by_user_id', 'id');
    }

    public function employeeAccountCharge()
    {
        return $this->hasOne(EmployeeAccountCharge::class, 'source_id', 'id')
            ->where('employee_account_charges.source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE);
    }
}
