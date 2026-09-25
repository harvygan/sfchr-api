<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use App\Models\DepartmentModel;
use App\Models\ComBranch;
use App\Models\TaxTableNameModel;
use App\Models\EmployeeBenefitModel;
use App\Models\EmployeeBenefitAdjustModel;
use App\Models\EmployeeDeductionModel;
use App\Models\EmployeeDeductionAdjustModel;
use App\Models\EmployeeLateDeductionModel;
use App\Models\EmployeeOvertimeAddModel;
use App\Models\EmployeeInformationModel;
use App\Models\EmployeeStatusModel;
use App\Models\ChildrenModel;
use App\Models\EmprevDesignationModel;
use App\Models\Emleaverec;
use App\Models\LeaveCreditRecord;
use App\Models\Leaveconsume;
use App\Models\EmSched;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Models\EmployeeSalaryModel;
use App\Models\EmployeePositionModel;
use App\Models\LateRecordPost;
use App\Models\EmployeeRemarkModel;
use App\Models\Ovtimereq;
use App\Models\UserManagement\UserModel;
use App\Models\Ovtime;
use App\Models\Ovtimerec;
use App\Models\Ovtimeset;
use App\Models\Ovtimereqapp;
use App\Models\EvalTime;
use App\Models\LateRecord;
use App\Models\SchedSpecial;
use App\Models\Evaluatorleave;
use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\Obtimerec;
use App\Models\EmResignedModel;
use App\Models\DtrMac;
use App\Models\Empayroll;
use App\Models\LegacyPayReleaseModel;
use App\Models\Payreleasenet;
use App\Models\Paycontribreak;
use App\Models\EmLoanModel;
use App\Models\EmployeeIssuedItem;
use App\Models\Memo;
use App\Models\MemoResponse;
use App\Models\MemoDecision;
use App\Models\AnnouncementView;
use App\Models\CashAdvance;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeDeduction;
use App\Models\Employee201Document;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\TravelPass;
use App\Models\GovernmentLoan;
use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\LeaveCreditYearSnapshot;

class EmployeeModel extends Model
{
    public const SALARY_BASIS_FIXED = 'Fixed';
    public const SALARY_BASIS_ATTENDANCE_BASED = 'Attendance-Based';

    protected $table = 'employee';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'bankacc',
        'ecode',
        'dtrid',
        'lname',
        'fname',
        'mname',
        'bday',
        'taxexemp',
        'sssno',
        'tin',
        'philno',
        'pagibigmid',
        'pagibigtrack',
        'entrydate',
        'designation',
        'branch',
        'dept',
        'accname',
        'accpass',
        'emrem',
        'emremark',
        'empos',
        'obligatory_deduction_exempt',
        'sss_exempt',
        'philhealth_exempt',
        'pagibig_exempt',
        'dateeffect',
        'dateperma',
        'employee_type',
        'work_category',
        'dateregsign',
        'reasonforresign',
        'lastdaywork',
        'inactive_date',
        'inactive_reason',
        'superid',
        'emploc',
    ];

    protected $casts = [
        'id' => 'integer',
        'branch' => 'integer',
        'dept' => 'integer',
        'emremark' => 'integer',
        'empos' => 'integer',
        'obligatory_deduction_exempt' => 'boolean',
        'sss_exempt' => 'boolean',
        'philhealth_exempt' => 'boolean',
        'pagibig_exempt' => 'boolean',
        'superid' => 'integer',
        'emrem' => 'integer',
        'dateregsign' => 'date:Y-m-d',
        'lastdaywork' => 'date:Y-m-d',
        'inactive_date' => 'date:Y-m-d',
    ];

    protected $appends = ['full_name'];

    public function getFullNameAttribute(): string
    {
        return trim(collect([$this->fname, $this->mname, $this->lname])->filter()->implode(' '));
    }

    public function displayPositionTitle(): string
    {
        return self::displayPositionValue($this->position?->title, $this->designation);
    }

    public static function displayPositionValue(string|int|null $preferredTitle, string|int|null $legacyDesignation = null): string
    {
        foreach ([$preferredTitle, $legacyDesignation] as $candidate) {
            $candidate = trim((string) $candidate);

            if ($candidate !== '' && !is_numeric($candidate)) {
                return $candidate;
            }
        }

        return '—';
    }

    public function getEmployeeTypeLabelAttribute(): string
    {
        return match ((string) ($this->employee_type ?? 'regular')) {
            'non_regularized' => 'Non-Regularized',
            'outsourced' => 'Outsourced',
            'key_personnel' => 'Key Personnel',
            default => 'Regular',
        };
    }

    public function getWorkCategoryLabelAttribute(): string
    {
        return ((string) ($this->work_category ?? 'office')) === 'non_office'
            ? 'Non-Office'
            : 'Office';
    }

    public function getHolidayPayEligibleAttribute(): bool
    {
        return ((string) ($this->work_category ?? 'office')) !== 'non_office';
    }

    public function getSalaryBasisAttribute(): string
    {
        return self::salaryBasisForEmployeeType($this->employee_type);
    }

    public static function salaryBasisForEmployeeType(?string $employeeType): string
    {
        return self::usesFixedSalary($employeeType)
            ? self::SALARY_BASIS_FIXED
            : self::SALARY_BASIS_ATTENDANCE_BASED;
    }

    public static function effectiveSalaryBasis(?string $employeeType, bool $isProbationary): string
    {
        if ($isProbationary) {
            return self::SALARY_BASIS_ATTENDANCE_BASED;
        }

        return self::salaryBasisForEmployeeType($employeeType);
    }

    public static function usesFixedSalary(?string $employeeType): bool
    {
        return in_array((string) ($employeeType ?: 'regular'), ['outsourced', 'key_personnel'], true);
    }

    public function travelPasses()
    {
        return $this->hasMany(TravelPass::class, 'employee_id', 'id');
    }

    public function assignedTravelPasses()
    {
        return $this->hasMany(TravelPass::class, 'operations_manager_employee_id', 'id');
    }

    public function department()
    {
        return $this->belongsTo(DepartmentModel::class, 'dept', 'id');
    }

    public function position()
    {
        return $this->belongsTo(EmployeePositionModel::class, 'empos', 'id');
    }

    public function branchDetail()
    {
        return $this->belongsTo(ComBranch::class, 'branch', 'id');
    }

    public function previousDesignations()
    {
        return $this->hasMany(EmprevDesignationModel::class, 'emid', 'id');
    }

    public function taxExemption()
    {
        return $this->belongsTo(TaxTableNameModel::class, 'taxexemp', 'id');
    }

    public function children()
    {
        return $this->hasMany(ChildrenModel::class, 'emid', 'id');
    }

    public function supervisor()
    {
        return $this->belongsTo(EmployeeModel::class, 'superid', 'id');
    }

    public function eminfo()
    {
        return $this->hasOne(EmployeeInformationModel::class, 'id', 'id');
    }

    public function employee201Documents()
    {
        return $this->hasMany(Employee201Document::class, 'employee_id', 'id')->latest('uploaded_at');
    }

    public function emstatus()
    {
        return $this->belongsTo(EmployeeStatusModel::class, 'id', 'id');
    }

    public function personalInfo()
    {
        return $this->hasOne(EmployeeInformationModel::class, 'id', 'id');
    }

    public function benefits()
    {
        return $this->hasMany(EmployeeBenefitModel::class, 'emid', 'id');
    }

    public function benefitAdjustments()
    {
        return $this->hasMany(EmployeeBenefitAdjustModel::class, 'emid', 'id');
    }

    public function deductions()
    {
        return $this->hasMany(EmployeeDeductionModel::class, 'emid', 'id');
    }

    public function deductionAdjustments()
    {
        return $this->hasMany(EmployeeDeductionAdjustModel::class, 'emid', 'id');
    }

    public function lateDeductions()
    {
        return $this->hasMany(EmployeeLateDeductionModel::class, 'emid', 'id');
    }

    public function overtimePays()
    {
        return $this->hasMany(EmployeeOvertimeAddModel::class, 'emid', 'id');
    }

        public function leaveFiles()
    {
        return $this->hasMany(LeaveFile::class, 'emid', 'id');
    }

    public function filedObTimes()
    {
        return $this->hasMany(OBTime::class, 'dtremid', 'dtrid');
    }

    public function leaveCreditBalance()
    {
        return $this->hasOne(Emleaverec::class, 'emid', 'dtrid');
    }

    public function leaveCreditPolicyAssignment()
    {
        return $this->hasOne(EmployeeLeaveCreditPolicyAssignment::class, 'employee_id', 'id');
    }

    public function leaveCreditYearSnapshots()
    {
        return $this->hasMany(LeaveCreditYearSnapshot::class, 'employee_id', 'id');
    }

    public function leaveCreditRecords()
    {
        return $this->hasMany(LeaveCreditRecord::class, 'emdtrid', 'dtrid');
    }

    public function leaveConsumptions()
    {
        return $this->hasMany(Leaveconsume::class, 'emid', 'id');
    }

    public function salary()
    {
        return $this->hasOne(EmployeeSalaryModel::class, 'emid', 'id');
    }

    public function memos()
    {
        return $this->hasMany(Memo::class, 'employee_id', 'id');
    }

    public function memoResponses()
    {
        return $this->hasMany(MemoResponse::class, 'employee_id', 'id');
    }

    public function memoDecisions()
    {
        return $this->hasMany(MemoDecision::class, 'employee_id', 'id');
    }

    public function announcementViews()
    {
        return $this->hasMany(AnnouncementView::class, 'employee_id', 'id');
    }

    public function schedules()
    {
        return $this->hasMany(EmSched::class, 'emid', 'id');
    }

    public function supervisedEmployees()
    {
        return $this->hasMany(EmployeeModel::class, 'superid', 'id');
    }

    public function hrApprovedLeaveFiles()
    {
        return $this->hasMany(LeaveFile::class, 'hrapp', 'id');
    }

    public function headApprovedLeaveFiles()
    {
        return $this->hasMany(LeaveFile::class, 'headapp', 'id');
    }
    
    public function leaveFilesByDtr()
    {
        return $this->hasMany(LeaveFile::class, 'emdtrid', 'dtrid');
    }

    public function notedObTimes()
    {
        return $this->hasMany(OBTime::class, 'noteid', 'id');
    }

    public function approvedObTimes()
    {
        return $this->hasMany(OBTime::class, 'approvid', 'id');
    }

    public function supervisedObTimes()
    {
        return $this->hasMany(OBTime::class, 'superid', 'id');
    }

    public function lateRecordPosts()
    {
        return $this->hasMany(LateRecordPost::class, 'emid', 'dtrid');
    }

        public function remark()
    {
        return $this->belongsTo(EmployeeRemarkModel::class, 'emremark', 'id');
    }

    public function travelOrders()
    {
        return $this->hasMany(OBTime::class, 'dtremid', 'dtrid')
            ->where('typerec', 3);
    }

    public function overtimeRequests()
    {
        return $this->hasMany(Ovtimereq::class, 'emid', 'id');
    }

    public function overtimeRequestsByDtr()
    {
        return $this->hasMany(Ovtimereq::class, 'emdtrid', 'dtrid');
    }

    public function requestedOvertimeRequests()
    {
        return $this->hasMany(Ovtimereq::class, 'reqby', 'id');
    }

    public function notedOvertimeRequests()
    {
        return $this->hasMany(Ovtimereq::class, 'notedby', 'id');
    }

    public function hrHeadOvertimeRequests()
    {
        return $this->hasMany(Ovtimereq::class, 'hrhead', 'id');
    }

    public function approvedOvertimeRequests()
    {
        return $this->hasMany(Ovtimereq::class, 'appro', 'id');
    }

    public function userAccounts()
    {
        return $this->hasMany(UserModel::class, 'employee_id', 'id');
    }

    public function events()
    {
        return $this->belongsToMany(
            Event::class,
            'event_assignments',
            'employee_id',
            'event_id',
        )->withPivot([
            'employee_code',
            'employee_name',
            'time_in',
            'time_out',
            'time_in_latitude',
            'time_in_longitude',
            'time_out_latitude',
            'time_out_longitude',
            'distance_at_time_in',
            'distance_at_time_out',
        ])->withTimestamps();
    }

    public function employeeAccount()
    {
        return $this->hasOne(UserModel::class, 'employee_id', 'id')
            ->where('account_context', UserModel::CONTEXT_EMPLOYEE);
    }

    public function backOfficeAccounts()
    {
        return $this->hasMany(UserModel::class, 'employee_id', 'id')
            ->where('account_context', UserModel::CONTEXT_BACK_OFFICE);
    }
    
    public function evalTimes()
    {
        return $this->hasMany(EvalTime::class, 'emdtrid', 'dtrid');
    }
    
    public function lateRecords()
    {
        return $this->hasMany(LateRecord::class, 'emid', 'dtrid');
    }
    
    public function lateRecordPost()
    {
        return $this->hasMany(LateRecordPost::class, 'emid', 'dtrid');
    }

    public function overtimeEntries()
    {
        return $this->hasMany(Ovtime::class, 'dtremid', 'dtrid');
    }

    public function overtimeRecords()
    {
        return $this->hasMany(Ovtimerec::class, 'dtremid', 'dtrid');
    }

    public function overtimeSettings()
    {
        return $this->hasMany(Ovtimeset::class, 'dtremid', 'dtrid');
    }

    public function overtimeRequestApprovals()
    {
        return $this->hasMany(Ovtimereqapp::class, 'emid', 'id');
    }

    public function specialSchedules()
    {
        return $this->hasMany(SchedSpecial::class, 'emid', 'dtrid');
    }

    public function evaluatorLeaveRecord()
    {
        return $this->hasOne(Evaluatorleave::class, 'emid', 'id');
    }

    public function notedTravelOrders()
    {
        return $this->hasMany(OBTime::class, 'noteid', 'id')
            ->where('typerec', 3);
    }

    public function approvedTravelOrders()
    {
        return $this->hasMany(OBTime::class, 'approvid', 'id')
            ->where('typerec', 3);
    }

    public function supervisedTravelOrders()
    {
        return $this->hasMany(OBTime::class, 'superid', 'id')
            ->where('typerec', 3);
    }

    public function officialBusinesses()
    {
        return $this->hasMany(OBTime::class, 'dtremid', 'dtrid')
            ->where('typerec', 1);
    }

    public function notedOfficialBusinesses()
    {
        return $this->hasMany(OBTime::class, 'noteid', 'id')
            ->where('typerec', 1);
    }

    public function approvedOfficialBusinesses()
    {
        return $this->hasMany(OBTime::class, 'approvid', 'id')
            ->where('typerec', 1);
    }

    public function supervisedOfficialBusinesses()
    {
        return $this->hasMany(OBTime::class, 'superid', 'id')
            ->where('typerec', 1);
    }

    public function dtrRecords()
    {
        return $this->hasMany(DtrRec::class, 'emid', 'dtrid');
    }

    public function dtrPrintRecords()
    {
        return $this->hasMany(DtrRecPrint::class, 'emid', 'dtrid');
    }

    public function obTimeRecords()
    {
        return $this->hasMany(Obtimerec::class, 'emdtrid', 'dtrid');
    }
    
    public function resignations()
    {
        return $this->hasMany(EmResignedModel::class, 'emid', 'id');
    }

    public function latestResignation()
    {
        return $this->hasOne(EmResignedModel::class, 'emid', 'id')->latestOfMany('id');
    }

    public function dtrMacRecords()
    {
        return $this->hasMany(DtrMac::class, 'emid', 'dtrid');
    }

    public function payrollEntries()
    {
        return $this->hasMany(Empayroll::class, 'emid', 'id');
    }

    public function payReleases()
    {
        return $this->hasMany(LegacyPayReleaseModel::class, 'emid', 'id');
    }

    public function payReleaseNets()
    {
        return $this->hasMany(Payreleasenet::class, 'emid', 'id');
    }

    public function payContributionBreakdowns()
    {
        return $this->hasMany(Paycontribreak::class, 'emid', 'id');
    }

    public function loans()
    {
        return $this->hasMany(EmLoanModel::class, 'employee', 'id');
    }

    public function cashAdvances()
    {
        return $this->hasMany(CashAdvance::class, 'employee_id', 'id');
    }

    public function governmentLoans()
    {
        return $this->hasMany(GovernmentLoan::class, 'employee_id', 'id');
    }

    public function assignedCashAdvances()
    {
        return $this->hasMany(CashAdvance::class, 'operations_manager_employee_id', 'id');
    }

    public function employeeAccountCharges()
    {
        return $this->hasMany(EmployeeAccountCharge::class, 'employee_id', 'id');
    }

    public function activePayables()
    {
        return $this->hasMany(EmployeeAccountCharge::class, 'employee_id', 'id')
            ->whereIn('status', [
                EmployeeAccountCharge::STATUS_APPROVED,
                EmployeeAccountCharge::STATUS_ACTIVE,
                EmployeeAccountCharge::STATUS_ONGOING,
            ]);
    }

    public function accountChargeDeductions()
    {
        return $this->hasMany(EmployeeAccountChargeDeduction::class, 'employee_id', 'id');
    }

    public function retentionSettings()
    {
        return $this->hasMany(EmployeeRetentionSetting::class, 'employee_id', 'id');
    }

    public function retentionSetting()
    {
        return $this->hasOne(EmployeeRetentionSetting::class, 'employee_id', 'id')
            ->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)
            ->latestOfMany();
    }

    public function retentionRequests()
    {
        return $this->hasMany(EmployeeRetentionRequest::class, 'employee_id', 'id');
    }

    public function assignedRetentionRequests()
    {
        return $this->hasMany(EmployeeRetentionRequest::class, 'operations_manager_employee_id', 'id');
    }

    public function pendingRetentionRequests()
    {
        return $this->hasMany(EmployeeRetentionRequest::class, 'employee_id', 'id')
            ->where('status', EmployeeRetentionRequest::STATUS_PENDING);
    }

    public function retentionTransactions()
    {
        return $this->hasMany(EmployeeRetentionTransaction::class, 'employee_id', 'id');
    }

    public function retentionWithdrawalRequests()
    {
        return $this->hasMany(EmployeeRetentionWithdrawalRequest::class, 'employee_id', 'id');
    }

    public function assignedRetentionWithdrawalRequests()
    {
        return $this->hasMany(EmployeeRetentionWithdrawalRequest::class, 'operations_manager_employee_id', 'id');
    }

    public function serviceChargeFilings()
    {
        return $this->hasMany(ServiceChargeFiling::class, 'employee_id', 'id');
    }

    public function issuedItems()
    {
        return $this->hasMany(EmployeeIssuedItem::class, 'employee_id', 'id');
    }

}
