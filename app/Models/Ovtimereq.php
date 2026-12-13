<?php

namespace App\Models;

use App\Models\EmployeeModel;
use App\Models\ComBranch;
use App\Models\Ovtimereqapp;
use App\Models\OvtimereqSegment;
use App\Models\Ovtime;
use App\Models\Ovtimerec;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Ovtimereq extends Model
{
    protected $table = 'ovtimereq';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emid',
        'emdtrid',
        'branch_id_at_filing',
        'datefiling',
        'purpose',
        'dincfdate',
        'dinctdate',
        'inchr',
        'targetacc',
        'reqby',
        'notedby',
        'hrhead',
        'appro',
        'amin',
        'amout',
        'pmin',
        'pmout',
        'ot_start_at',
        'ot_end_at',
        'approved_payable_start_at',
        'approved_payable_end_at',
        'manual_adjustment_reason',
        'manually_adjusted_by',
        'manually_adjusted_at',
        'reqrem',
        'appnoted',
        'apphead',
        'appreq',
        'accomplish',
        'reqclaim',
        'reqfiling',
        'appreqclaim',
        'delclaim',
        'hrrec',
        'hrrecclaim',
        'department_approver_source',
    ];

    protected $casts = [
        'id' => 'integer',
        'emid' => 'integer',
        'emdtrid' => 'integer',
        'branch_id_at_filing' => 'integer',
        'reqby' => 'integer',
        'notedby' => 'integer',
        'hrhead' => 'integer',
        'appro' => 'integer',
        'manually_adjusted_by' => 'integer',
        'ot_start_at' => 'datetime',
        'ot_end_at' => 'datetime',
        'approved_payable_start_at' => 'datetime',
        'approved_payable_end_at' => 'datetime',
        'manually_adjusted_at' => 'datetime',
        'department_approver_source' => 'string',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function branchAtFiling()
    {
        return $this->belongsTo(ComBranch::class, 'branch_id_at_filing', 'id');
    }

    public function employeeByDtr()
    {
        return $this->belongsTo(EmployeeModel::class, 'emdtrid', 'dtrid');
    }

    public function requestedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'reqby', 'id');
    }

    public function notedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'notedby', 'id');
    }

    public function hrHeadEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'hrhead', 'id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'appro', 'id');
    }

    public function scopeVisibleToDepartmentApprover(Builder $query, EmployeeModel $approver): Builder
    {
        $approverId = (int) $approver->id;

        return $query->where(function (Builder $owner) use ($approverId): void {
            $owner->where(function (Builder $newWorkflow) use ($approverId): void {
                $newWorkflow->whereNotNull('ovtimereq.department_approver_source')
                    ->where(function (Builder $assigned) use ($approverId): void {
                        $assigned->where('ovtimereq.notedby', (string) $approverId)
                            ->orWhereExists(function ($assignment) use ($approverId): void {
                                $assignment->selectRaw('1')
                                    ->from('department_approver_assignments as daa')
                                    ->join('employee as filing_employee', function ($join): void {
                                        $join->on('filing_employee.branch', '=', 'daa.branch_id')
                                            ->on('filing_employee.dept', '=', 'daa.department_id');
                                    })
                                    ->where(function ($filer): void {
                                        $filer->whereColumn('filing_employee.id', 'ovtimereq.emid')
                                            ->orWhereColumn('filing_employee.dtrid', 'ovtimereq.emdtrid');
                                    })
                                    ->where('daa.approver_employee_id', $approverId)
                                    ->whereNull('daa.deactivated_at')
                                    ->whereRaw('daa.effective_from <= COALESCE(DATE(ovtimereq.dincfdate), DATE(ovtimereq.datefiling))')
                                    ->where(function ($effective): void {
                                        $effective->whereNull('daa.effective_to')
                                            ->orWhereRaw('daa.effective_to >= COALESCE(DATE(ovtimereq.dincfdate), DATE(ovtimereq.datefiling))');
                                    });
                            });
                    });
            })->orWhere(function (Builder $legacyWorkflow) use ($approverId): void {
                $legacyWorkflow->whereNull('ovtimereq.department_approver_source')
                    ->where('ovtimereq.appro', (string) $approverId);
            });
        });
    }

    public function isDeleted(): bool
    {
        return (int) ($this->delclaim ?? 0) === 1;
    }

    public function isFullyApproved(): bool
    {
        return (int) ($this->appreq ?? 0) === 1;
    }

    public function isPendingImmediateSuperior(): bool
    {
        return (int) ($this->appnoted ?? 0) === 0
            && (int) ($this->apphead ?? 0) === 0
            && (int) ($this->appreq ?? 0) === 0
            && !$this->isDeleted();
    }

    public function isPendingHrad(): bool
    {
        return (int) ($this->appnoted ?? 0) === 1
            && (int) ($this->apphead ?? 0) === 0
            && (int) ($this->appreq ?? 0) === 0
            && !$this->isDeleted();
    }

    public function isPendingApprovingAuthority(): bool
    {
        return (int) ($this->appnoted ?? 0) === 1
            && (int) ($this->apphead ?? 0) === 1
            && (int) ($this->appreq ?? 0) === 0
            && !$this->isDeleted();
    }

    public function approvalLogs()
    {
        return $this->hasMany(Ovtimereqapp::class, 'reqid', 'id');
    }

    public function segments()
    {
        return $this->hasMany(OvtimereqSegment::class, 'ovtimereq_id', 'id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function overtimeEntries()
    {
        return $this->hasMany(Ovtime::class, 'otreq', 'id');
    }

    public function overtimeRecords()
    {
        return $this->hasMany(Ovtimerec::class, 'otreq', 'id');
    }

}
