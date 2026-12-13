<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\Obtimerec;
use App\Models\LeaveCreditRecord;
use App\Models\Obtimetravel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeInformationModel;
use App\Models\EmployeePositionModel;
use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\EvalTime;

class OBTime extends Model
{
    protected $table = 'obtime';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'travel_pass_id',
        'dtremid',
        'branch_id_at_filing',
        'filingdate',
        'dfdate',
        'dtdate',
        'lpurpos',
        'typerec',
        'noday',
        'slnoday',
        'vlnoday',
        'tinam',
        'toutam',
        'tinpm',
        'toutpm',
        'klev',
        'obtype',
        'emreq',
        'aplv',
        'typeofleave',
        'dateresume',
        'superid',
        'saplv',
        'suppapp',
        'noteid',
        'noteapp',
        'approvid',
        'approapp',
        'placevisit',
        'allowance_type',
        'allowance_rate',
        'allowance_days',
        'allowance_amount',
        'allowance_remarks',
        'disapproval_reason',
        'is_payrollable',
        'approved_allowance_amount',
        'allowance_approval_remarks',
        'allowance_approved_by',
        'allowance_approved_at',
        'allowance_applied_to_payroll',
        'allowance_payroll_id',
        'allowance_payrelease_id',
        'allowance_applied_at',
        'destination_from',
        'leavefile',
        'leavefileapp',
        'department_approver_source'
    ];

    protected $casts = [
        'travel_pass_id' => 'integer',
        'dtremid' => 'integer',
        'branch_id_at_filing' => 'integer',
        'typerec' => 'integer',
        'noday' => 'float',
        'slnoday' => 'float',
        'vlnoday' => 'float',
        'obtype' => 'integer',
        'emreq' => 'integer',
        'aplv' => 'integer',
        'saplv' => 'integer',
        'noteid' => 'integer',
        'noteapp' => 'integer',
        'approvid' => 'integer',
        'approapp' => 'integer',
        'leavefile' => 'integer',
        'leavefileapp' => 'integer',
        'department_approver_source' => 'string',
        'allowance_rate' => 'float',
        'allowance_days' => 'float',
        'allowance_amount' => 'float',
        'is_payrollable' => 'boolean',
        'approved_allowance_amount' => 'float',
        'allowance_approved_by' => 'integer',
        'allowance_applied_to_payroll' => 'boolean',
        'allowance_payroll_id' => 'integer',
        'allowance_payrelease_id' => 'integer',

        'filingdate' => 'date',
        'dfdate' => 'date',
        'dtdate' => 'date',
        'dateresume' => 'date',
        'allowance_approved_at' => 'datetime',
        'allowance_applied_at' => 'datetime',
    ];

    /**
     * Employee relationship
     * employee.dtrid = obtime.dtremid
     */
    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'dtremid', 'dtrid');
    }

    public function branchAtFiling()
    {
        return $this->belongsTo(ComBranch::class, 'branch_id_at_filing', 'id');
    }

    
    public function employeeDepartment()
    {
        return $this->hasOneThrough(
            DepartmentModel::class,
            EmployeeModel::class,
            'dtrid',   // employee.dtrid
            'id',      // comoffice.id
            'dtremid', // obtime.dtremid
            'dept'     // employee.dept
        );
    }

        public function employeeBranch()
    {
        return $this->hasOneThrough(
            ComBranch::class,
            EmployeeModel::class,
            'dtrid',    // employee.dtrid
            'id',       // combranch.id
            'dtremid',  // obtime.dtremid
            'branch'    // employee.branch
        );
    }

        public function employeePosition()
    {
        return $this->hasOneThrough(
            EmployeePositionModel::class,
            EmployeeModel::class,
            'dtrid',   // employee.dtrid
            'id',      // emposition.id
            'dtremid', // obtime.dtremid
            'empos'    // employee.empos
        );
    }

        public function employeeInformation()
    {
        return $this->hasOneThrough(
            EmployeeInformationModel::class,
            EmployeeModel::class,
            'dtrid',   // employee.dtrid
            'id',      // eminfo.id
            'dtremid', // obtime.dtremid
            'id'       // employee.id
        );
    }

    /**
     * Noted by employee
     */
    public function notedEmployee()
    {
        return $this->belongsTo(EmployeeModel::class, 'noteid', 'id');
    }

    public function departmentApprovedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'suppapp', 'id');
    }

    /**
     * Approved by employee
     */
    public function approvedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'approvid', 'id');
    }

    public function allowanceApprovedBy()
    {
        return $this->belongsTo(EmployeeModel::class, 'allowance_approved_by', 'id');
    }

        public function leaveFile()
    {
        return $this->belongsTo(LeaveFile::class, 'leavefile', 'id');
    }

    public function supervisor()
    {
        return $this->belongsTo(EmployeeModel::class, 'superid', 'id');
    }

    public function dailyRecords()
    {
        return $this->hasMany(Obtimerec::class, 'obtimeid', 'id');
    }

    public function leaveCreditRecords()
    {
        return $this->hasMany(LeaveCreditRecord::class, 'recid', 'id');
    }

    public function travelItineraries()
    {
        return $this->hasMany(Obtimetravel::class, 'obtime', 'id');
    }

    public function officialBusinessItineraries()
    {
        return $this->hasMany(OfficialBusinessItinerary::class, 'official_business_id', 'id')
            ->orderBy('travel_date')
            ->orderBy('sequence')
            ->orderBy('id');
    }

    public function scopeTravelOrder($query)
    {
        return $query->where('typerec', 3);
    }

    public function isEmployeeEditable(): bool
    {
        return (int) $this->emreq === 1
            && (int) $this->noteapp > 0
            && (int) $this->noteapp <= 7
            && ! (bool) ($this->allowance_applied_to_payroll ?? false);
    }

    public function scopePendingTravelApproval($query)
    {
        return $query
            ->where('typerec', 3)
            ->whereIn('saplv', [1, 2]);
    }

    public function isPendingTravelApproval(): bool
    {
        return in_array((int) $this->saplv, [1, 2], true);
    }

    public function isApprovedTravelOrder(): bool
    {
        return (int) $this->saplv === 0;
    }

    public function isDisapprovedTravelOrder(): bool
    {
        return in_array((int) $this->saplv, [8, 9], true);
    }

    public function scopeOfficialBusiness($query)
    {
        return $query->where('typerec', 1);
    }

    public function scopePendingOfficialBusinessApproval($query)
    {
        return $query
            ->where('typerec', 1)
            ->whereIn('noteapp', [1, 2]);
    }

    public function isPendingOfficialBusinessApproval(): bool
    {
        return in_array((int) $this->noteapp, [1, 2], true);
    }

    public function isApprovedOfficialBusiness(): bool
    {
        return (int) $this->noteapp === 0;
    }

    public function isDisapprovedOfficialBusiness(): bool
    {
        return in_array((int) $this->noteapp, [8, 9], true);
    }

    public function approvedLeaveFile()
    {
        return $this->belongsTo(LeaveFile::class, 'leavefileapp', 'id');
    }

    public function branch()
    {
        return $this->employeeBranch();
    }

    public function department()
    {
        return $this->employeeDepartment();
    }

    public function position()
    {
        return $this->employeePosition();
    }

    public function employeeInfo()
    {
        return $this->employeeInformation();
    }

    public function approver()
    {
        return $this->approvedBy();
    }

    public function adjustmentDetails()
    {
        return $this->hasMany(Obtimerec::class, 'obtimeid', 'id');
    }

    public function dtrRecord()
    {
        return $this->hasOne(DtrRec::class, 'emid', 'emdtrid')
            ->whereColumn('dtrrec.dtrdate', 'obtimerec.ddate');
    }

    public function dtrPrintRecord()
    {
        return $this->hasOne(DtrRecPrint::class, 'emid', 'emdtrid')
            ->whereColumn('dtrrecprint.dtrdate', 'obtimerec.ddate');
    }

    public function evaluation()
    {
        return $this->hasOne(EvalTime::class, 'emdtrid', 'emdtrid')
            ->whereColumn('evaltime.ddate', 'obtimerec.ddate');
    }

}
