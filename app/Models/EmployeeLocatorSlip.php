<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeLocatorSlip extends Model
{
    public const PERSONAL_MAX_MINUTES = 120;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'employee_locator_slips';

    protected $guarded = ['id'];

    protected $casts = [
        'employee_id' => 'integer',
        'branch_id_at_filing' => 'integer',
        'department_id_at_filing' => 'integer',
        'department_approver_employee_id' => 'integer',
        'department_approver_assignment_id' => 'integer',
        'date_applied' => 'date',
        'slip_date' => 'date',
        'department_decided_at' => 'datetime',
        'processed_at' => 'datetime',
        'dtr_processing_snapshot' => 'array',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id');
    }

    public function departmentApprover()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_approver_employee_id');
    }

    public function departmentDecider()
    {
        return $this->belongsTo(EmployeeModel::class, 'department_decided_by_employee_id');
    }
}
