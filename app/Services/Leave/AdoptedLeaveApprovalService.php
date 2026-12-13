<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveApprovalAction;
use App\Models\LeaveApprovalWorkflow;
use App\Models\LeaveFile;
use App\Models\LeaveFilingSubmission;
use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\Approval\DepartmentTimekeeperResolver;
use App\Services\Approval\LeaveApprovalWorkflowService;
use App\Services\DTR\DtrEvaluationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Coordinates the adopted filing's stages, funding, consumption, and derived DTR effect. */
final class AdoptedLeaveApprovalService
{
    public function __construct(
        private readonly LeaveApprovalWorkflowService $workflows,
        private readonly DepartmentApproverResolver $heads,
        private readonly DepartmentTimekeeperResolver $timekeepers,
        private readonly LeaveCreditBalanceService $balances,
        private readonly LeaveFundingProposalService $funding,
        private readonly LeaveDtrEffectService $dtr,
        private readonly IndependentLeaveBenefitService $benefits,
    ) {}

    public function review(LeaveFilingSubmission $request, int $version, UserModel $user, string $action, ?string $reason = null): LeaveFilingSubmission
    {
        if (!in_array($action, ['review', 'approve', 'reject'], true)) $this->fail('action', 'Select a supported review action.');
        return DB::transaction(function () use ($request, $version, $user, $action, $reason): LeaveFilingSubmission {
            $employee = EmployeeModel::query()->whereKey($request->employee_id)->lockForUpdate()->firstOrFail();
            $submission = LeaveFilingSubmission::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $workflow = LeaveApprovalWorkflow::query()->where('leavefile_id', $submission->leavefile_id)->lockForUpdate()->firstOrFail();
            if ($workflow->version !== $version || !in_array($submission->state, ['pending','provisional'], true))
                $this->fail('version', 'This request changed. Reload it before reviewing.');
            $stage = $workflow->state;
            $actor = $user->employee_id ? EmployeeModel::query()->findOrFail((int)$user->employee_id) : null;
            if (!$actor || !$user->hasValidEmployeeContext() || !$this->heads->accountHasApprovalGroupPermission($user)
                || (int)$actor->id === (int)$employee->id) $this->fail('actor', 'You are not eligible to review this employee request.');
            if ((int) $workflow->branch_id !== (int) $employee->branch
                || (int) $workflow->department_id !== (int) $employee->dept)
                $this->fail('actor', 'The employee department changed. HR must review the assignment before approval continues.');
            if ($stage === 'pending_timekeeper') {
                if (!in_array($action, ['review','reject'], true)) $this->fail('action', 'The Timekeeper must review or reject this request.');
                $current = $this->timekeepers->resolve($employee, now()->toDateString());
                if (!$current['assignment'] || (int)($current['employee']?->id ?? 0) !== (int)$actor->id)
                    $this->fail('actor','The assigned Timekeeper is not currently eligible.');
            } elseif ($stage === 'pending_head') {
                if (!in_array($action, ['approve','reject'], true)) $this->fail('action', 'The Department Head must approve or reject this request.');
                $current = $this->heads->resolve($employee, (string)($submission->snapshot['type']['leave_type_name'] ?? ''), now());
                if (!$current->assignment || (int)($current->approver?->id ?? 0) !== (int)$actor->id)
                    $this->fail('actor','The assigned Department Head is not currently eligible.');
            } else $this->fail('action','This request is not awaiting an employee reviewer.');
            if ($action === 'reject' && trim((string)$reason) === '') $this->fail('reason','Enter the rejection reason.');
            $updated = $this->workflows->act($workflow,$action,$version,$actor,$user,$reason);
            if ($action === 'reject') {
                $this->releasePending($submission,$user->id);
                $submission->state = 'rejected';
                $leave = LeaveFile::query()->whereKey($submission->leavefile_id)->lockForUpdate()->firstOrFail();
                $leave->apprec = 2; $leave->hrrev = 2; $leave->apprecname = $reason; $leave->save();
            } elseif ($updated->state === 'pending_hr') {
                $leave = LeaveFile::query()->whereKey($submission->leavefile_id)->lockForUpdate()->firstOrFail();
                $leave->apprec = 1; $leave->headapp = $actor->id; $leave->save();
            }
            $submission->version++; $submission->save();
            return $submission->fresh();
        });
    }

    public function finalize(LeaveFilingSubmission $request, int $version, UserModel $user, array $verification): LeaveFilingSubmission
    {
        if (!$user->can('approve transaction leave') || !$user->hasValidBackOfficeContext())
            $this->fail('actor','HR final approval permission is required.');
        return DB::transaction(function () use ($request,$version,$user,$verification): LeaveFilingSubmission {
            $employee=EmployeeModel::query()->whereKey($request->employee_id)->lockForUpdate()->firstOrFail();
            $submission=LeaveFilingSubmission::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $workflow=LeaveApprovalWorkflow::query()->where('leavefile_id',$submission->leavefile_id)->lockForUpdate()->firstOrFail();
            $leave=LeaveFile::query()->whereKey($submission->leavefile_id)->lockForUpdate()->firstOrFail();
            if ($workflow->version !== $version || $workflow->state !== 'pending_hr' || $submission->state !== 'pending'
                || (int)$leave->hrrev !== 0 || (int)$leave->apprec !== 1)
                $this->fail('version','This request is not ready for final approval. Reload its current status.');
            $snapshot=$submission->snapshot;
            $authority=DB::table('leave_credit_entitlement_authorities')->where('id',$submission->entitlement_authority_id)->lockForUpdate()->first();
            if (!$authority || $authority->state !== 'operational'
                || !hash_equals((string)$authority->rule_fingerprint,(string)$submission->authority_fingerprint))
                $this->fail('authority','The frozen employee credit authority requires review.');
            $funding=$submission->funding;
            $units=[];
            foreach (['vl','sl','sil','birthday','benefit','unpaid'] as $bucket) $units[$bucket]=$this->balances->toUnits($funding[$bucket]??0);
            if (array_sum($units) !== $this->balances->toUnits($snapshot['days']))
                $this->fail('funding','The saved funding no longer matches the requested duration.');
            $asOf=now()->toDateString();
            $year=(int)substr((string)$snapshot['from'],0,4);
            $balance=$this->balances->calculate($employee,$year,$asOf,(int)$leave->id,true,true);
            if (!($balance['configured']??false) || ($balance['integrity_error']??false))
                $this->fail('funding','The posted credit balance is unavailable.');
            foreach (['vl','sl','sil'] as $bucket)
                if ($units[$bucket]>(int)($balance['available_'.$bucket.'_units']??0))
                    $this->fail('funding','Posted '.$bucket.' credits no longer cover the approved request.');
            if ($units['birthday']>0) {
                $reservation=DB::table('leave_credit_birthday_reservations')->where('leave_request_id',$leave->id)
                    ->where('grant_key',$snapshot['birthday_grant_key'])->where('state','pending')->lockForUpdate()->first();
                if (!$reservation || $this->balances->toUnits($reservation->amount)!==$units['birthday'])
                    $this->fail('funding','A posted Birthday award must be reserved before final approval.');
            }
            if ($units['benefit'] > 0) {
                $policy = $snapshot['type']['rules']['benefit_policy'] ?? [];
                if (($policy['period'] ?? null) === 'qualifying_event' && empty($verification['benefit_event_verified']))
                    $this->fail('benefit_event', 'HR must verify the qualifying event and its supporting document.');
            }
            $rules=$snapshot['type']['rules']??[];
            $documents=DB::table('leave_filing_documents')->where('submission_id',$submission->id)->pluck('kind')->all();
            foreach (($this->requiredDocuments($snapshot)??[]) as $kind)
                if (!in_array($kind,$documents,true)) $this->fail('documents','A required supporting document is missing.');
            if (array_intersect($documents,['medical_certificate','confinement_document','operation_document','fitness_document'])
                && empty($verification['medical_documents_verified']))
                $this->fail('documents','HR must verify the submitted medical document status before approval.');
            if (in_array('supporting_document', $documents, true) && empty($verification['supporting_documents_verified']))
                $this->fail('documents','HR must verify the supporting document before approval.');
            if (($snapshot['claimed_return_date']??null)!==null) $this->assertAttendanceReturn($employee,$snapshot);
            $deadline=$snapshot['approval_deadline']??null;
            $birthdayGrantTimingException = ($rules['filing_profile'] ?? null) === 'birthday'
                && ($snapshot['final_funding_not_before'] ?? null) !== null
                && $deadline < $snapshot['final_funding_not_before'];
            if ($deadline && $asOf>$deadline && !$birthdayGrantTimingException
                && empty($verification['deadline_exception_reason']))
                $this->fail('deadline','The approval deadline passed. Record the authorized exception reason.');
            if (($snapshot['emergency']??false) && empty($verification['emergency_verified']))
                $this->fail('emergency','HR must verify the emergency notification and evidence.');
            $this->assertNoReleasedPayroll($employee,(string)$snapshot['from'],(string)$snapshot['to']);
            $this->funding->recordAdoptedFinal($leave,$funding,(int)$user->id);
            if ($units['benefit'] > 0) $this->benefits->consume((int)$leave->id, $units['benefit'], (int)$user->id);
            $paid=($units['vl']+$units['sl']+$units['sil']+$units['birthday']+$units['benefit'])/1000;
            $unpaid=$units['unpaid']/1000;
            $leave->appday=$paid; $leave->appwpay=$unpaid; $leave->appother=0;
            $leave->vlnoday=$units['vl']/1000; $leave->slnoday=$units['sl']/1000;
            $leave->silnoday=$units['sil']/1000; $leave->hrrev=1; $leave->hrapp=$user->employee_id;
            $leave->save();
            DB::table('leavehrapp')->insert(['leavefile'=>$leave->id,'rem'=>1,'vlapp'=>$leave->vlnoday,
                'slapp'=>$leave->slnoday,'silapp'=>$leave->silnoday]);
            DB::table('leaveconsume')->insert(['leavefile'=>$leave->id,'datefile'=>$leave->filingdate,
                'dateeffect'=>$asOf,'emid'=>$employee->id,'vl'=>$leave->vlnoday,
                'sl'=>$leave->slnoday,'sil'=>$leave->silnoday]);
            if ($units['birthday']>0) DB::table('leave_credit_birthday_reservations')
                ->where('leave_request_id',$leave->id)->where('state','pending')
                ->update(['state'=>'approved','resolved_at'=>now(),'updated_at'=>now()]);
            $this->dtr->apply($leave);
            if (Schema::hasTable('dtrrec') && Schema::hasTable('dtrrecprint') && Schema::hasTable('evaltime'))
                app(DtrEvaluationService::class)->evaluateEmployee((string)$employee->dtrid,
                    (string)$snapshot['from'],(string)$snapshot['to']);
            $this->recordAction($workflow,'hr_final','finalize','finally_approved',$user,
                json_encode($verification,JSON_THROW_ON_ERROR));
            $submission->state='finally_approved'; $submission->version++; $submission->save();
            return $submission->fresh();
        });
    }

    public function rejectHr(LeaveFilingSubmission $request, int $version, UserModel $user, string $reason): LeaveFilingSubmission
    {
        if (!$user->can('disapprove transaction leave') || !$user->hasValidBackOfficeContext())
            $this->fail('actor', 'HR rejection permission is required.');
        if (mb_strlen(trim($reason)) < 5) $this->fail('reason', 'Enter the reason for rejection.');
        return DB::transaction(function () use ($request, $version, $user, $reason): LeaveFilingSubmission {
            EmployeeModel::query()->whereKey($request->employee_id)->lockForUpdate()->firstOrFail();
            $submission = LeaveFilingSubmission::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $workflow = LeaveApprovalWorkflow::query()->where('leavefile_id', $submission->leavefile_id)->lockForUpdate()->firstOrFail();
            $leave = LeaveFile::query()->whereKey($submission->leavefile_id)->lockForUpdate()->firstOrFail();
            if ($submission->state !== 'pending' || $workflow->state !== 'pending_hr' || $workflow->version !== $version)
                $this->fail('version', 'This request changed. Reload it before rejecting.');
            $this->releasePending($submission, (int) $user->id);
            $leave->hrrev = 2; $leave->apprecname = $reason; $leave->save();
            $this->recordAction($workflow, 'hr_final', 'reject', 'rejected', $user, $reason);
            $submission->state = 'rejected'; $submission->version++; $submission->save();
            return $submission->fresh();
        });
    }

    public function reverse(LeaveFilingSubmission $request, int $version, UserModel $user, string $reason): LeaveFilingSubmission
    {
        if (!$user->can('approve transaction leave') || !$user->hasValidBackOfficeContext())
            $this->fail('actor', 'HR reversal permission is required.');
        if (mb_strlen(trim($reason)) < 5) $this->fail('reason', 'Enter the reviewed reversal reason.');
        if (!Schema::hasTable('leave_filing_reversals')) $this->fail('reversal', 'Reviewed reversal storage is unavailable.');
        return DB::transaction(function () use ($request, $version, $user, $reason): LeaveFilingSubmission {
            $employee = EmployeeModel::query()->whereKey($request->employee_id)->lockForUpdate()->firstOrFail();
            $submission = LeaveFilingSubmission::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $workflow = LeaveApprovalWorkflow::query()->where('leavefile_id', $submission->leavefile_id)->lockForUpdate()->firstOrFail();
            $leave = LeaveFile::query()->whereKey($submission->leavefile_id)->lockForUpdate()->firstOrFail();
            if ($submission->state !== 'finally_approved' || $workflow->state !== 'finally_approved'
                || $workflow->version !== $version || (int) $leave->hrrev !== 1)
                $this->fail('version', 'Only a current final approval can be reviewed for reversal.');
            if (DB::table('leave_filing_reversals')->where('submission_id', $submission->id)->exists())
                $this->fail('reversal', 'This final approval has already been reversed.');
            if (!DB::table('leaveconsume')->where('leavefile', $leave->id)->lockForUpdate()->exists())
                $this->fail('reversal', 'The original finalized consumption could not be verified.');
            $this->assertNoReleasedPayroll($employee, (string) $submission->snapshot['from'], (string) $submission->snapshot['to']);
            $this->dtr->remove($leave);
            if ($this->balances->toUnits($submission->funding['benefit'] ?? 0) > 0)
                $this->benefits->reverse((int)$leave->id);
            DB::table('leave_filing_reversals')->insert([
                'submission_id' => $submission->id, 'leavefile_id' => $leave->id,
                'employee_id' => $employee->id, 'credit_year' => (int) substr((string) $submission->snapshot['from'], 0, 4),
                'funding' => json_encode($submission->funding, JSON_THROW_ON_ERROR),
                'reason' => $reason, 'reviewed_by_user_id' => $user->id,
                'reversed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $birthday = DB::table('leave_credit_birthday_reservations')->where('leave_request_id', $leave->id)
                ->where('state', 'approved')->lockForUpdate()->first();
            if ($birthday) {
                DB::table('leave_credit_birthday_reservations')->where('id', $birthday->id)
                    ->update(['state' => 'reversed', 'resolved_at' => now(), 'updated_at' => now()]);
                $expiry = $submission->snapshot['birthday_expiry_date'] ?? null;
                if ($expiry && now()->toDateString() > $expiry) {
                    $grant = DB::table('leave_credit_entitlement_events')->where('employee_id', $employee->id)
                        ->where('entitlement_key', $birthday->grant_key)->lockForUpdate()->first();
                    if (!$grant) $this->fail('reversal', 'The Birthday grant needs review before reversal.');
                    DB::table('leave_credit_entitlement_events')->insert([
                        'employee_id' => $employee->id, 'bucket' => 'birthday', 'event_type' => 'expiry',
                        'benefit_period' => $grant->benefit_period, 'earning_period' => null,
                        'accounting_year' => $grant->accounting_year, 'effective_date' => now()->toDateString(),
                        'posted_at' => now(), 'amount' => -((float) $birthday->amount),
                        'authority_id' => $grant->authority_id, 'rule_fingerprint' => $grant->rule_fingerprint,
                        'entitlement_key' => 'birthday:expiry_release:'.$birthday->id,
                        'reverses_id' => null, 'reason' => 'Final leave reversed after Birthday expiry: '.$reason,
                        'actor_id' => $user->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
            // Keep the original approval and consumption rows for audit, while excluding
            // this reversed leave from payroll's active-final-approval query.
            $leave->hrrev = 3;
            $leave->save();
            if (Schema::hasTable('dtrrec') && Schema::hasTable('dtrrecprint') && Schema::hasTable('evaltime'))
                app(DtrEvaluationService::class)->evaluateEmployee((string) $employee->dtrid,
                    (string) $submission->snapshot['from'], (string) $submission->snapshot['to']);
            $this->recordAction($workflow, 'hr_final', 'reverse', 'reversed', $user, $reason);
            $submission->state = 'reversed'; $submission->version++; $submission->save();
            return $submission->fresh();
        });
    }

    private function requiredDocuments(array $snapshot): array
    {
        $filing=$snapshot['filing_requirements']??[];
        $required=[];
        if (($snapshot['type']['rules']['filing_profile']??null)==='sick') {
            if ($this->balances->toUnits($snapshot['days']??0)>$this->balances->toUnits($filing['certificate_over_days']??'2.000'))
                $required[]='medical_certificate';
            foreach (['confinement'=>'confinement_document','operation'=>'operation_document','fitness_applicable'=>'fitness_document'] as $condition=>$document)
                if (($snapshot[$condition]??false) && ($filing[match($condition){'confinement'=>'confinement_documents','operation'=>'operation_documents',default=>'fitness_document_when_applicable'}]??false))
                    $required[]=$document;
        }
        if (($snapshot['emergency']??false)) $required[]='emergency_evidence';
        return array_values(array_unique([...$required, ...($snapshot['required_documents'] ?? [])]));
    }

    private function assertAttendanceReturn(EmployeeModel $employee,array $snapshot): void
    {
        $date=(string)$snapshot['claimed_return_date'];
        if ($date>now()->toDateString()) $this->fail('return','The claimed actual return date is in the future.');
        if (!Schema::hasTable('dtrrec')) $this->fail('return','Authoritative attendance records are unavailable.');
        $rows=DB::table('dtrrec')->where('emid',$employee->dtrid)->whereDate('dtrdate',$date)->get();
        if (!$rows->contains(fn($row)=>collect(['amin','amout','pmin','pmout'])->contains(fn($field)=>filled($row->{$field}??null))))
            $this->fail('return','No recorded attendance punch verifies the claimed return date.');
    }

    private function assertNoReleasedPayroll(EmployeeModel $employee,string $from,string $to): void
    {
        if (!Schema::hasTable('payrelease')) return;
        $query=DB::table('payrelease')->where('emid',$employee->id)->where('payrel',1)
            ->where('lyr',(int)substr($from,0,4))
            ->whereBetween('lmnth',[(int)substr($from,5,2),(int)substr($to,5,2)]);
        if (Schema::hasColumn('payrelease','payroll_coverage_from') && Schema::hasColumn('payrelease','payroll_coverage_to'))
            $query->where(function($q)use($from,$to){$q->where(function($dated)use($from,$to){
                $dated->where('payroll_coverage_from','<=',$to)->where('payroll_coverage_to','>=',$from);
            })->orWhereNull('payroll_coverage_from');});
        if ($query->exists()) $this->fail('payroll','Released payroll covers this request. Use a reviewed payroll correction first.');
    }

    private function recordAction(LeaveApprovalWorkflow $workflow,string $stage,string $action,string $next,UserModel $user,?string $reason): void
    {
        $previous=$workflow->state;
        $workflow->state=$next; $workflow->version++; $workflow->save();
        LeaveApprovalAction::query()->create(['workflow_id'=>$workflow->id,'sequence'=>$workflow->version-1,
            'stage'=>$stage,'action'=>$action,'from_state'=>$previous,'to_state'=>$next,
            'actor_employee_id'=>(int)($user->employee_id??0),'actor_user_id'=>$user->id,
            'branch_id'=>$workflow->branch_id,'department_id'=>$workflow->department_id,
            'assignment_id'=>null,'reason'=>$reason,'acted_at'=>now()]);
    }

    private function releasePending(LeaveFilingSubmission $submission,int $userId): void
    {
        $this->benefits->release((int)$submission->leavefile_id, 'cancelled');
        DB::table('leave_request_funding_allocations')->where('leavefile_id',$submission->leavefile_id)
            ->where('stage','requested')->where('status','active')->update(['status'=>'voided','updated_at'=>now()]);
        $reservation=DB::table('leave_credit_birthday_reservations')->where('leave_request_id',$submission->leavefile_id)
            ->where('state','pending')->lockForUpdate()->first();
        if (!$reservation) return;
        DB::table('leave_credit_birthday_reservations')->where('id',$reservation->id)
            ->update(['state'=>'cancelled','resolved_at'=>now(),'updated_at'=>now()]);
        $expiry=$submission->snapshot['birthday_expiry_date']??null;
        if ($expiry && now()->toDateString()>$expiry) {
            $grant=DB::table('leave_credit_entitlement_events')->where('employee_id',$submission->employee_id)
                ->where('entitlement_key',$reservation->grant_key)->lockForUpdate()->first();
            if (!$grant) $this->fail('funding','The Birthday award must be reviewed before release.');
            DB::table('leave_credit_entitlement_events')->insert([
                'employee_id'=>$submission->employee_id,'bucket'=>'birthday','event_type'=>'expiry',
                'benefit_period'=>$grant->benefit_period,'earning_period'=>null,'accounting_year'=>$grant->accounting_year,
                'effective_date'=>now()->toDateString(),'posted_at'=>now(),'amount'=>-((float)$reservation->amount),
                'authority_id'=>$grant->authority_id,'rule_fingerprint'=>$grant->rule_fingerprint,
                'entitlement_key'=>'birthday:expiry_release:'.$reservation->id,'reverses_id'=>null,
                'reason'=>'Pending Birthday request rejected after expiry','actor_id'=>$userId,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
    }

    private function fail(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
}
