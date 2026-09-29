<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeChargeAuthorizationRequest extends Model
{
    public const STATUS_PENDING = 'pending_employee_authorization';
    public const STATUS_PENDING_DEPARTMENT = 'pending';
    public const STATUS_AUTHORIZED = 'authorized';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_COMPLETED = 'completed';

    public const STAGE_EMPLOYEE_AUTHORIZATION = 'employee_authorization';
    public const STAGE_DEPARTMENT_APPROVAL = 'pending_department_approval';
    public const STAGE_PAYROLL_OBLIGATION = 'payroll_obligation';
    public const STAGE_COMPLETED = 'completed';

    public const DECISION_AUTHORIZE = 'authorized';
    public const DECISION_DECLINE = 'declined';

    public const METHOD_ONE_TIME = 'one_time';
    public const METHOD_FIXED_INSTALLMENT = 'fixed_installment';

    public const CATEGORY_PROPERTY_DAMAGE = 'property_damage';
    public const CATEGORY_LOST_PROPERTY = 'lost_unreturned_company_property';
    public const CATEGORY_ACCOUNTABILITY = 'employee_accountability';
    public const CATEGORY_OTHER = 'other';

    public const FREQUENCY_REGULAR = 'regular_cutoff';
    public const FREQUENCY_WEEKLY = 'weekly';
    // V1 values remain recognized for grandfathered requests.
    public const FREQUENCY_SEMI_MONTHLY = 'semi_monthly';
    public const FREQUENCY_MONTHLY_FIRST_CUTOFF = 'monthly_first_cutoff';
    public const FREQUENCY_MONTHLY_MONTH_END = 'monthly_month_end';

    public const AUTHORIZATION_STATEMENT_VERSION = 'account-charge-atd-v2';
    public const AUTHORIZATION_STATEMENT = 'I confirm that I reviewed this Account Charge, including its reason, total amount, number of installments, and payroll schedule, and authorize the company to deduct the specified amount from my salary according to these terms.';

    protected $table = 'employee_charge_authorization_requests';

    protected $guarded = ['id'];

    protected $casts = [
        'employee_id' => 'integer',
        'incident_date' => 'date',
        'total_amount' => 'decimal:2',
        'installment_amount' => 'decimal:2',
        'start_year' => 'integer',
        'start_month' => 'integer',
        'start_cutoff' => 'integer',
        'start_week' => 'integer',
        'number_of_installments' => 'integer',
        'filed_at' => 'datetime',
        'employee_decided_at' => 'datetime',
        'employee_decision_user_id' => 'integer',
        'authorization_statement' => 'string',
        'frozen_terms' => 'array',
        'employee_account_charge_id' => 'integer',
        'cancelled_by_user_id' => 'integer',
        'cancelled_at' => 'datetime',
        'completed_at' => 'datetime',
        'department_approver_employee_id' => 'integer',
        'department_approver_assignment_id' => 'integer',
        'department_approver_snapshot' => 'array',
        'department_approved_by_employee_id' => 'integer',
        'department_action_user_id' => 'integer',
        'department_decided_at' => 'datetime',
    ];

    public static function categories(): array
    {
        return [
            self::CATEGORY_PROPERTY_DAMAGE => 'Property Damage',
            self::CATEGORY_LOST_PROPERTY => 'Lost / Unreturned Company Property',
            self::CATEGORY_ACCOUNTABILITY => 'Employee Accountability',
            self::CATEGORY_OTHER => 'Other',
        ];
    }

    public function employee() { return $this->belongsTo(EmployeeModel::class, 'employee_id'); }
    public function filedBy() { return $this->belongsTo(UserModel::class, 'filed_by_user_id'); }
    public function decisionUser() { return $this->belongsTo(UserModel::class, 'employee_decision_user_id'); }
    public function cancelledBy() { return $this->belongsTo(UserModel::class, 'cancelled_by_user_id'); }
    public function departmentApprover() { return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id'); }
    public function departmentApproverEmployee() { return $this->belongsTo(EmployeeModel::class, 'department_approved_by_employee_id'); }
    public function departmentActionUser() { return $this->belongsTo(UserModel::class, 'department_action_user_id'); }
    public function accountCharge() { return $this->belongsTo(EmployeeAccountCharge::class, 'employee_account_charge_id'); }
    public function supportingDocument() { return $this->hasOne(EmployeeChargeAuthorizationAttachment::class, 'employee_charge_authorization_request_id'); }
    public function histories() { return $this->hasMany(EmployeeChargeAuthorizationHistory::class, 'request_id')->latest('created_at'); }

    public function isEmployeeActionable(): bool
    {
        if ($this->status !== self::STATUS_PENDING || $this->employee_decision !== null) {
            return false;
        }

        // V1 requests were already filed directly to employee consent and have
        // no department-approval status. Preserve those stored terms/stages;
        // newly filed V2 rows can reach this stage only after an approval.
        return ($this->workflow_stage === self::STAGE_EMPLOYEE_AUTHORIZATION
                && in_array($this->department_approval_status, [null, 'approved'], true))
            || ($this->workflow_stage === self::STATUS_PENDING && $this->department_approval_status === null);
    }

    public function departmentApprovalStatus(): string
    {
        if (is_string($this->department_approval_status) && $this->department_approval_status !== '') {
            return $this->department_approval_status;
        }

        return $this->isEmployeeActionable() ? 'approved' : 'pending';
    }

    public function isDepartmentActionable(): bool
    {
        return $this->status === self::STATUS_PENDING_DEPARTMENT
            && $this->workflow_stage === self::STAGE_DEPARTMENT_APPROVAL
            && $this->department_approval_status === 'pending';
    }

    public function categoryLabel(): string
    {
        $frozen = $this->frozen_terms['category_label'] ?? null;
        if (is_string($frozen) && trim($frozen) !== '') {
            return $frozen;
        }

        return $this->categoryRecord?->label ?? (self::categories()[$this->category] ?? 'Other');
    }

    public function categoryRecord()
    {
        return $this->belongsTo(EmployeeChargeCategory::class, 'category', 'code');
    }
}
