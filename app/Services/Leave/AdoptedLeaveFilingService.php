<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveApprovalAction;
use App\Models\LeaveApprovalWorkflow;
use App\Models\LeaveFile;
use App\Models\LeaveFilingSubmission;
use App\Support\UploadedFileStorage;
use App\Support\StoredFile;
use App\Models\LeaveType;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\Approval\DepartmentTimekeeperResolver;
use App\Services\Approval\LeaveApprovalWorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Employee filing, pending reservations, and provisional Birthday funding. */
final class AdoptedLeaveFilingService
{
    public function __construct(
        private readonly LeaveCreditBalanceService $balances,
        private readonly LeaveWorkdayCalculator $workdays,
        private readonly LeaveDurationService $durations,
        private readonly LeaveTypeManagementService $types,
        private readonly LeaveTypeFundingRules $fundingRules,
        private readonly LeaveCreditEntitlementCalculator $calculator,
        private readonly DepartmentApproverResolver $heads,
        private readonly DepartmentTimekeeperResolver $timekeepers,
        private readonly LeaveApprovalWorkflowService $workflow,
        private readonly LeaveFundingProposalService $allocations,
        private readonly IndependentLeaveBenefitService $benefits,
        private readonly LeaveFundingSegmentService $segments,
        private readonly LeavePrintOptionService $printOptions,
    ) {}

    public function availableTypes(?EmployeeModel $employee = null): array
    {
        return LeaveType::query()->with('currentRules')->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (LeaveType $type): bool => $this->supports($type)
                && ($employee === null || $this->eligible($type, $employee)))->map(fn (LeaveType $type): array => [
                'id' => (int) $type->id, 'name' => $type->name, 'code' => $type->code,
                'revision' => (int) $type->currentRules->revision,
                'primary_bucket' => $type->currentRules->rules['primary_bucket'],
                'filing_profile' => $type->currentRules->rules['filing_profile'],
                'filing' => $type->currentRules->rules['filing'] ?? [],
                'approval_profile' => $type->currentRules->rules['approval_profile'],
                'subtypes' => $type->currentRules->rules['subtypes'] ?? [],
                'duration_policy' => $type->currentRules->rules['duration_policy'] ?? null,
                'benefit_policy' => $type->currentRules->rules['benefit_policy'] ?? null,
                'required_documents' => $type->currentRules->rules['required_documents'] ?? [],
            ])->values()->all();
    }

    private function supports(LeaveType $type): bool
    {
        $rules = $type->currentRules?->rules ?? [];
        if (($rules['filing_ready'] ?? true) !== true) return false;
        $profile = $rules['filing_profile'] ?? null;
        $bucket = $rules['primary_bucket'] ?? null;
        return ($profile === 'birthday' && $bucket === 'birthday')
            || (in_array($profile, ['vacation','sick','general'], true) && in_array($bucket, ['vl','sl','sil','benefit'], true))
            || ($profile === 'general' && $bucket === 'none' && $type->legacy_code === null);
    }

    private function eligible(LeaveType $type, EmployeeModel $employee): bool
    {
        $eligibility = $type->currentRules?->rules['eligibility'] ?? [];
        $info = $employee->eminfo;
        if (!empty($eligibility['sex_ids'])
            && !in_array((int) ($info?->sex ?? 0), $eligibility['sex_ids'], true)) return false;
        if (!empty($eligibility['civil_status_ids'])
            && !in_array((int) ($info?->cstatus ?? 0), $eligibility['civil_status_ids'], true)) return false;
        if (!empty($eligibility['min_service_months']) && (!$employee->entrydate
            || CarbonImmutable::parse($employee->entrydate)->diffInMonths(CarbonImmutable::now(), false)
                < $eligibility['min_service_months'])) return false;

        return true;
    }

    /** @return array<string,mixed> */
    public function preview(EmployeeModel $employee, array $input, bool $lock = false): array
    {
        $today = now()->toDateString();
        $from = CarbonImmutable::parse($input['inclusive_from'])->toDateString();
        $to = CarbonImmutable::parse($input['inclusive_to'])->toDateString();
        if ($from > $to || substr($from, 0, 4) !== substr($to, 0, 4)
            || (int) substr($from, 0, 4) !== (int) substr($today, 0, 4)) {
            $this->fail('inclusive_to', 'File each calendar year separately after that year has an initialized credit authority.');
        }
        $type = LeaveType::query()->with('currentRules')->findOrFail((int) $input['leave_type_id']);
        if (! $type->is_active || ! $this->supports($type)) $this->fail('leave_type_id', 'Select an active leave type supported for new filing. Existing legacy categories retain their current workflow.');
        $typeSnapshot = $this->types->filingSnapshot($type);
        $rule = $typeSnapshot['rules'];
        $subtypes = array_values(array_filter($rule['subtypes'] ?? [], fn($option) => ($option['is_active'] ?? true) === true));
        $subtypeCode = trim((string)($input['subtype_code'] ?? ''));
        $subtype = collect($subtypes)->first(fn ($option) => ($option['code'] ?? null) === $subtypeCode);
        if ($subtypes && !$subtype) $this->fail('subtype_code', 'Select a configured sub-type for this leave category.');
        if (!$subtypes && $subtypeCode !== '') $this->fail('subtype_code', 'This leave category has no sub-types.');
        if ($subtype && !empty($subtype['overrides'])) {
            $typeSnapshot['parent_rules'] = $rule;
            $effective = array_replace($rule, $subtype['overrides']);
            $effective['subtypes'] = [];
            $rule = app(LeaveTypeRules::class)->validate($effective);
            $typeSnapshot['rules'] = $rule;
        }
        $year = (int) substr($today, 0, 4);
        $authority = DB::table('leave_credit_entitlement_authorities')->where('employee_id', $employee->id)
            ->where('credit_year', $year)->where('state', 'operational')->whereNotNull('adoption_id')->first();
        if (!$authority) $this->fail('leave_type_id', 'Initialize the employee under an approved leave-credit policy before filing.');
        $eligibility = $rule['eligibility'] ?? [];
        $info = $employee->eminfo;
        if (!empty($eligibility['sex_ids']) && !in_array((int)($info?->sex ?? 0), $eligibility['sex_ids'], true))
            $this->fail('leave_type_id', 'This employee does not meet the configured eligibility for this leave category.');
        if (!empty($eligibility['civil_status_ids']) && !in_array((int)($info?->cstatus ?? 0), $eligibility['civil_status_ids'], true))
            $this->fail('leave_type_id', 'This employee does not meet the configured civil-status eligibility.');
        if (!empty($eligibility['min_service_months']) && (!$employee->entrydate
            || CarbonImmutable::parse($employee->entrydate)->diffInMonths(CarbonImmutable::parse($today), false) < $eligibility['min_service_months']))
            $this->fail('leave_type_id', 'This employee has not completed the configured service period.');
        $frozen = json_decode((string) $authority->frozen_rules, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($frozen) || !hash_equals((string) $authority->rule_fingerprint,
            hash('sha256', json_encode($frozen, JSON_THROW_ON_ERROR)))) {
            throw new \DomainException('The frozen employee credit authority could not be verified.');
        }
        if ($from < ($frozen['facts']['effective_from'] ?? '0000-01-01'))
            $this->fail('inclusive_from','The requested leave starts before this approved employee policy commenced.');
        $duration = $this->durations->normalize($input['duration_type'] ?? LeaveDurationService::WHOLE_DAY);
        if ($duration !== LeaveDurationService::WHOLE_DAY && $from !== $to) $this->fail('duration_type', 'Half-day leave must use one date.');
        $schedule = $this->workdays->calculate($employee, $from, $to, $duration);
        $units = $this->balances->toUnits($schedule['number_of_working_days']);
        if ($units < 1 || collect($schedule['days'])->contains(fn ($day) => !($day['has_valid_duration'] ?? true)))
            $this->fail('inclusive_from', 'Select scheduled working time with a positive leave duration.');
        $durationPolicy = $rule['duration_policy'] ?? [];
        $maxUnits = !empty($durationPolicy['max_days']) ? $this->balances->toUnits($durationPolicy['max_days']) : null;
        $paidMaxUnits = !empty($durationPolicy['max_paid_days']) ? $this->balances->toUnits($durationPolicy['max_paid_days']) : null;
        if ($maxUnits !== null && $units > $maxUnits)
            $this->fail('max_request_duration', $type->name.' allows at most '.$durationPolicy['max_days'].' total working days per application. Requested: '.number_format($units / 1000, 3).'.');
        $excessUnits = $paidMaxUnits !== null ? max(0, $units - $paidMaxUnits) : 0;
        if ($excessUnits > 0 && ($durationPolicy['excess'] ?? 'reject') === 'reject')
            $this->fail('paid_duration_limit', $type->name.' allows at most '.$durationPolicy['max_paid_days'].' paid working days per application. Requested: '.number_format($units / 1000, 3).'; excess: '.number_format($excessUnits / 1000, 3).'. This configuration rejects days beyond the per-application paid limit.');
        $balance = $this->balances->calculate($employee, $year, $today, null, true, $lock);
        if (!($balance['configured'] ?? false) || ($balance['integrity_error'] ?? false))
            $this->fail('leave_type_id', 'The actual posted credit balance is unavailable or requires review.');
        if ((int) ($balance['authority_revision_id'] ?? 0) !== (int) $authority->authority_revision_id)
            $this->fail('leave_type_id', 'The employee-year credit authority changed. Ask HR to review it before filing.');
        $filing = $rule['filing'] ?? [];
        $profile = $rule['filing_profile'];
        $reason = trim((string) ($input['reason'] ?? ''));
        if (($filing['reason_required'] ?? false) && $reason === '') $this->fail('reason', 'Enter a reason for this leave request.');
        $notice = $this->noticeDays($employee, $today, $from);
        $approvalDeadline = array_key_exists('approval_notice_workdays', $filing)
            ? $this->latestApprovalDate($employee, $from, (int)$filing['approval_notice_workdays']) : null;
        $late = $notice < (int) ($filing['filing_notice_workdays'] ?? 0);
        $emergency = (bool) ($input['emergency'] ?? false);
        if ($type->code === 'emergency_leave' && !$emergency)
            $this->fail('emergency', 'Emergency Leave requires documented emergency filing information.');
        if ($type->code === 'emergency_leave' && $emergency && !$late) {
            if ($reason === '' || empty($input['emergency_notice_at']) || empty($input['emergency_evidence']))
                $this->fail('emergency_evidence', 'Document the emergency, Department Head notification and supporting evidence.');
            $this->assertClaimedReturn($input['claimed_return_date'] ?? null, $to, $today);
        }
        if ($profile === 'vacation' && $late) {
            if (!$emergency || !($filing['emergency_allowed'] ?? false)) $this->fail('inclusive_from', 'Ordinary Vacation Leave requires the configured working-day filing notice.');
            if ($reason === '' || empty($input['emergency_notice_at']) || empty($input['emergency_evidence']))
                $this->fail('emergency_evidence', 'Document the emergency, Department Head notification time and supporting evidence.');
            if (CarbonImmutable::parse($input['emergency_notice_at'])->gt(now())) $this->fail('emergency_notice_at', 'Notification cannot be in the future.');
            if (($filing['head_notice_same_day'] ?? false)
                && CarbonImmutable::parse($input['emergency_notice_at'])->toDateString() !== $from)
                $this->fail('emergency_notice_at', 'The documented Department Head notice must be on the first emergency leave date.');
            if ($filing['emergency_file_on_return'] ?? false)
                $this->assertClaimedReturn($input['claimed_return_date'] ?? null, $to, $today);
        }
        if ($profile === 'sick' && ($filing['file_on_return'] ?? false)) {
            $this->assertClaimedReturn($input['claimed_return_date'] ?? null, $to, $today);
        }
        $certificateRequired = $profile === 'sick' && $units > $this->balances->toUnits($filing['certificate_over_days'] ?? '2.000');
        $requiredDocuments = $rule['required_documents'] ?? [];
        if ($certificateRequired) $requiredDocuments[] = 'medical_certificate';
        foreach (['confinement' => 'confinement_document', 'operation' => 'operation_document', 'fitness_applicable' => 'fitness_document'] as $condition => $document) {
            if ($profile === 'sick' && !empty($input[$condition])
                && ($filing[match ($condition) { 'confinement' => 'confinement_documents', 'operation' => 'operation_documents', default => 'fitness_document_when_applicable' }] ?? false))
                $requiredDocuments[] = $document;
        }
        $birthday = null;
        if ($profile === 'birthday') {
            if ($late && ($filing['late_filing'] ?? 'reject') === 'reject')
                $this->fail('inclusive_from', 'Birthday Leave requires the configured advance working-day notice.');
            foreach ([$year, $year - 1] as $candidate) {
                $cycle = $this->calculator->birthday($frozen['birthday'] ?? [], $frozen['facts']['birth_date_snapshot'] ?? null,
                    $candidate, CarbonImmutable::parse($today), $frozen['birthday']['feb29_observance'] ?? null,
                    $frozen['facts']['hire_date_snapshot'] ?? null, $frozen['facts']['effective_from'] ?? null);
                if (($cycle['blocking_codes'] ?? []) === [] && ($cycle['eligible'] ?? null) !== false
                    && $from >= ($cycle['permitted_start'] ?? '9999-12-31') && $to <= ($cycle['permitted_end'] ?? '0000-01-01')
                    && $from >= ($cycle['benefit_start'] ?? '9999-12-31') && $to <= ($cycle['benefit_end'] ?? '0000-01-01')) {
                    $birthday = $cycle; break;
                }
            }
            if (!$birthday) $this->fail('inclusive_from', 'Requested Birthday Leave dates are outside the approved permitted period.');
            if ($units > (int)($birthday['projected_units'] ?? 0))
                $this->fail('inclusive_from','The request exceeds the configured Birthday credit for this benefit period.');
        }
        $resolved = $this->fundingRules->resolve($rule, $frozen);
        if ($resolved['status'] === 'blocked') $this->fail('leave_type_id', $resolved['reason']);
        if ($excessUnits > 0 && !($resolved['policy_unpaid_allowed'] ?? false))
            $this->fail($rule['primary_bucket'] === 'benefit' ? 'benefit_policy_unpaid' : 'ordinary_policy_unpaid', 'The approved employee policy does not permit unpaid excess days for this leave type.');
        $funding = ['vl'=>0,'sl'=>0,'sil'=>0,'birthday'=>0,'benefit'=>0,'unpaid'=>$excessUnits];
        $remaining = $units - $excessUnits;
        $benefit = null;
        if (($rule['primary_bucket'] ?? null) === 'benefit') {
            $policy = $rule['benefit_policy'];
            $relationship = trim((string)($input['benefit_relationship'] ?? ''));
            $allowedRelationships = $policy['qualifying_relationships'] ?? [];
            if ($allowedRelationships && !in_array($relationship, $allowedRelationships, true))
                $this->fail('benefit_relationship', 'Select an approved qualifying relationship.');
            $eventDate = $input['benefit_event_date'] ?? null;
            if ($type->code === 'death_of_kin_leave' && (!$eventDate || $eventDate > $today))
                $this->fail('benefit_event_date', 'The verified date of death must have occurred before filing.');
            $subject = trim((string)($input['benefit_event_person'] ?? ''));
            $periodKey = $this->benefits->periodKey((int)$type->id, $policy, $from, $eventDate, $relationship, $subject);
            $limitUnits = $this->balances->toUnits($policy['paid_days']);
            $availableUnits = $this->benefits->availableUnits((int)$employee->id, (int)$type->id, $periodKey, $limitUnits);
            $benefit = ['period_key'=>$periodKey, 'limit_units'=>$limitUnits, 'available_units'=>$availableUnits,
                'event_date'=>$eventDate, 'relationship'=>$relationship, 'event_person'=>$subject];
            if (!empty($policy['document_required'])) $requiredDocuments[] = 'benefit_event_document';
        }
        foreach ($resolved['sources'] as $bucket) {
            $available = $bucket === 'benefit' ? (int)$benefit['available_units'] : (int) ($balance['available_'.$bucket.'_units'] ?? 0);
            if ($bucket === 'birthday') {
                // A different cycle's retained credit cannot fund this cycle's reservation.
                $grant = DB::table('leave_credit_entitlement_events')->where('employee_id', $employee->id)
                    ->where('entitlement_key', $birthday['identity'])->where('bucket', 'birthday')
                    ->whereDate('effective_date', '<=', $today)->first();
                if (!$grant || ($birthday['expiry_date'] && $today > $birthday['expiry_date'])) $available = 0;
                else $available = min($available, max(0, (int) ($birthday['projected_units'] ?? 0)));
            }
            $portion = min($remaining, max(0, $available));
            $funding[$bucket] = $portion; $remaining -= $portion;
        }
        $provisional = false;
        if ($remaining > 0 && $profile === 'birthday' && !empty($filing['provisional_before_grant'])
            && ($birthday['grant_date'] ?? '') > $today && $from >= $today) {
            $provisional = true;
        } elseif ($remaining > 0 && $benefit) {
            $usage = $this->benefits->usageUnits((int)$employee->id, (int)$type->id, $benefit['period_key']);
            $periodLabel = match ($rule['benefit_policy']['period']) {
                'calendar_year' => 'Annual', 'qualifying_event' => 'Event', default => 'Per-application',
            };
            if (($rule['benefit_policy']['excess'] ?? 'reject') !== 'unpaid')
                $this->fail('benefit_entitlement', implode("\n", [
                    $type->name.' entitlement exceeded',
                    'Requested working days: '.number_format($units/1000,3),
                    $periodLabel.' paid entitlement: '.number_format($benefit['limit_units']/1000,3),
                    'Previously consumed: '.number_format($usage['consumed']/1000,3),
                    'Reserved by pending applications: '.number_format($usage['pending']/1000,3),
                    'Available paid entitlement: '.number_format($benefit['available_units']/1000,3),
                    'Excess days: '.number_format($remaining/1000,3),
                    'The current leave configuration does not permit unpaid excess.',
                ]));
            if (!($resolved['policy_unpaid_allowed'] ?? false))
                $this->fail('benefit_policy_unpaid', $type->name.' permits unpaid excess, but the employee’s frozen approved leave policy rejects unpaid coverage. Excess days: '.number_format($remaining/1000,3).'. Ask HR to review the approved policy; this request has not reserved any benefit.');
            $funding['unpaid'] += $remaining;
        } elseif ($remaining > 0 && ($resolved['insufficient_credit'] ?? 'reject') === 'unpaid') {
            $funding['unpaid'] += $remaining;
        } elseif ($remaining > 0) {
            $this->fail('ordinary_credit', 'Posted available leave credits do not cover this request. The configured credit and approved employee policy do not permit an unpaid remainder.');
        }
        if ($provisional) $funding['birthday'] = 0;
        $fundingSegments = $provisional ? [] : $this->segments->allocate($schedule['days'], $funding, $resolved['sources']);
        $head = $this->heads->resolve($employee, (string) $type->name, $today);
        if (!$head->assignment) $this->fail('department_head', 'Configure an effective Department Head reviewer for this employee scope.');
        $timekeeper = $rule['approval_profile'] === 'timekeeper_head_hr' ? $this->timekeepers->resolve($employee, $today) : null;
        if ($timekeeper && !$timekeeper['assignment']) $this->fail('timekeeper', 'Configure an effective, eligible Department Timekeeper for this employee scope.');
        $material = [$employee->id, $typeSnapshot['revision_id'], $typeSnapshot['rules_hash'], $authority->id,
            $authority->rule_fingerprint, $today, $from, $to, $duration, $units, $funding, $balance['available_vl_units'] ?? null,
            $balance['available_sl_units'] ?? null, $balance['available_sil_units'] ?? null, $balance['available_birthday_units'] ?? null,
            $head->assignment->id, $timekeeper ? $timekeeper['assignment']?->id : null, $reason, $emergency,
            $input['claimed_return_date'] ?? null, $input['emergency_notice_at'] ?? null,
            (bool)($input['confinement'] ?? false), (bool)($input['operation'] ?? false),
            (bool)($input['fitness_applicable'] ?? false), $requiredDocuments,
            $birthday['identity'] ?? null, $provisional, $subtypeCode, $benefit, $fundingSegments];
        return [
            'employee_id'=>(int)$employee->id, 'type'=>$typeSnapshot, 'authority_id'=>(int)$authority->id,
            'authority_fingerprint'=>$authority->rule_fingerprint, 'approved_policy'=>$frozen, 'balance'=>$balance,
            'from'=>$from, 'to'=>$to, 'today'=>$today, 'duration_type'=>$duration, 'days'=>$units/1000,
            'workdays'=>$schedule, 'funding'=>array_map(fn ($value)=>number_format($value/1000,3,'.',''),$funding),
            'funding_units'=>$funding, 'provisional'=>$provisional, 'certificate_required'=>$certificateRequired,
            'required_documents'=>$requiredDocuments,
            'benefit'=>$benefit, 'funding_segments'=>$fundingSegments,
            'subtype'=>$subtype,
            'birthday'=>$birthday, 'notice_days'=>$notice, 'head_assignment_id'=>(int)$head->assignment->id,
            'approval_deadline'=>$approvalDeadline,
            'timekeeper_assignment_id'=>$timekeeper ? $timekeeper['assignment']?->id : null,
            'preview_fingerprint'=>hash('sha256', json_encode($material, JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)),
            'return_verification_required'=>($profile==='sick' && ($filing['file_on_return'] ?? false))
                || ($profile==='vacation' && $late && $emergency && ($filing['emergency_file_on_return'] ?? false)),
        ];
    }

    public function submit(EmployeeModel $employee, array $input, string $fingerprint, string $token, int $userId, array $documents = []): LeaveFilingSubmission
    {
        if (!Str::isUuid($token)) $this->fail('submission_token', 'Reload the form before submitting.');
        $stored = [];
        try {
            foreach ($documents as $kind => $file) {
                if (!$file instanceof UploadedFile) continue;
                $sha256 = UploadedFileStorage::sha256($file, 'Leave supporting document');
                $extension = UploadedFileStorage::extension($file, ['pdf', 'jpg', 'jpeg', 'png'], 'Leave supporting document');
                $path = UploadedFileStorage::storeAs(
                    $file,
                    'leave-filing/'.$employee->id,
                    Str::uuid().'.'.$extension,
                    'local',
                    'Leave supporting document',
                );
                $stored[$kind] = ['path'=>$path,'name'=>$file->getClientOriginalName(),'mime'=>$file->getMimeType(),
                    'size'=>$file->getSize(),'sha256'=>$sha256];
            }
            return DB::transaction(function () use ($employee,$input,$fingerprint,$token,$userId,$stored): LeaveFilingSubmission {
                EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
                if (LeaveFilingSubmission::query()->where('employee_id',$employee->id)->where('submission_token',$token)->exists())
                    $this->fail('submission_token','This request was already submitted. Refresh the application history.');
                $preview = $this->preview($employee,$input,true);
                if (!hash_equals($preview['preview_fingerprint'],$fingerprint))
                    $this->fail('preview_fingerprint','The balance or configuration changed. Review a fresh funding preview before submitting.');
                foreach ($preview['required_documents'] as $requiredDocument)
                    if (!isset($stored[$requiredDocument])) $this->fail($requiredDocument,'Attach the required supporting document before submission.');
                if (($preview['benefit']['period_key'] ?? null) && str_starts_with($preview['benefit']['period_key'], 'event:')
                    && isset($stored['benefit_event_document'])) {
                    $prior = DB::table('leave_filing_documents as document')
                        ->join('leave_filing_submissions as submission', 'submission.id', '=', 'document.submission_id')
                        ->where('submission.employee_id', $employee->id)
                        ->where('submission.leave_type_id', $preview['type']['leave_type_id'])
                        ->whereNotIn('submission.state', ['cancelled', 'rejected', 'reversed'])
                        ->where('document.kind', 'benefit_event_document')
                        ->where('document.sha256', $stored['benefit_event_document']['sha256'])
                        ->pluck('submission.snapshot');
                    foreach ($prior as $savedSnapshot) {
                        $saved = json_decode((string)$savedSnapshot, true);
                        if (($saved['benefit']['period_key'] ?? null) !== $preview['benefit']['period_key'])
                            $this->fail('benefit_event_document', 'This event evidence was already used with different event details. Ask HR to review the existing claim.');
                    }
                }
                $profile = $preview['type']['rules']['filing_profile'];
                $allowedDocuments = match ($profile) {
                    'sick' => ['medical_certificate','confinement_document','operation_document','fitness_document'],
                    'vacation' => !empty($input['emergency']) ? ['emergency_evidence'] : [],
                    default => [],
                };
                if ($preview['benefit']) $allowedDocuments[] = 'benefit_event_document';
                $allowedDocuments = array_values(array_unique([...$allowedDocuments, ...$preview['required_documents']]));
                foreach (array_keys($stored) as $kind)
                    if (!in_array($kind,$allowedDocuments,true)) $this->fail($kind,'This document does not apply to the selected leave type.');
                if (!empty($input['emergency']) && !isset($stored['emergency_evidence']))
                    $this->fail('emergency_evidence','Attach the documented emergency evidence.');
                $this->durations->assertNoActiveOverlap((int)$employee->id,$preview['from'],$preview['to']);
                $type = $preview['type']; $units = $preview['funding_units'];
                $leave = LeaveFile::query()->create([
                    'emid'=>$employee->id,'emdtrid'=>$employee->dtrid,'branch_id_at_filing'=>$employee->branch,
                    'filingdate'=>$preview['today'],'modleave'=>0,'modname'=>$type['leave_type_name'],
                    'spentleave'=>0,'spentname'=>'','noworkday'=>$preview['days'],'duration_type'=>$preview['duration_type'],
                    'dincfdate'=>$preview['from'],'dinctdate'=>$preview['to'],'slnoday'=>$units['sl']/1000,
                    'vlnoday'=>$units['vl']/1000,'leavenoday'=>$preview['days'],
                    'purpose'=>trim((string)($input['reason']??'')),'commu'=>0,'appday'=>0,'appwpay'=>0,
                    'appdayname'=>'','appother'=>0,'apprec'=>0,'apprecname'=>'','hrapp'=>null,
                    'headapp'=>DB::table('department_approver_assignments')->where('id',$preview['head_assignment_id'])->value('approver_employee_id'),
                    'remslnoday'=>$preview['balance']['display_available_sl']??0,
                    'remvlnoday'=>$preview['balance']['display_available_vl']??0,'hrrev'=>0,
                ]);
                $leave->silnoday=$units['sil']/1000; $leave->remsilnoday=$preview['balance']['display_available_sil']??0;
                // Legacy column accepts only VL, SL and SIL. Birthday has its own reservation table.
                $funded = array_keys(array_filter(array_intersect_key($units, array_flip(['vl','sl','sil']))));
                $leave->leave_credit_bucket=count($funded) === 1 ? $funded[0] : null; $leave->save();
                $snapshot = [
                    'type'=>$type,'authority_id'=>$preview['authority_id'],'authority_fingerprint'=>$preview['authority_fingerprint'],
                    'branch_id'=>(int)$employee->branch,'department_id'=>(int)$employee->dept,'from'=>$preview['from'],
                    'to'=>$preview['to'],'duration_type'=>$preview['duration_type'],'days'=>$preview['days'],
                    'reason'=>trim((string)($input['reason']??'')),'workdays'=>$preview['workdays']['days'],
                    'available_at_filing'=>collect(['vl','sl','sil','birthday'])->mapWithKeys(
                        fn ($bucket)=>[$bucket=>$preview['balance']['available_'.$bucket.'_units']??null])->all(),
                    'benefit_available_at_filing'=>$preview['benefit']['available_units'] ?? null,
                    'notice_days'=>$preview['notice_days'],'approval_profile'=>$type['rules']['approval_profile'],
                    'subtype'=>$preview['subtype'], 'funding_segments'=>$preview['funding_segments'],
                    'benefit'=>$preview['benefit'],
                     'approval_deadline'=>$preview['approval_deadline'],
                     'final_funding_not_before'=>$preview['provisional'] ? ($preview['birthday']['grant_date']??null) : null,
                    'print_template'=>$type['rules']['print_template'],
                    'print_options'=>$type['rules']['print_template'] === 'vacation' ? $this->printOptions->vacation() : null,
                    'filing_requirements'=>$type['rules']['filing'],
                    'required_documents'=>$preview['required_documents'],
                     'claimed_return_date'=>$input['claimed_return_date']??null,'return_verified'=>false,
                     'confinement'=>(bool)($input['confinement']??false),
                     'operation'=>(bool)($input['operation']??false),
                     'fitness_applicable'=>(bool)($input['fitness_applicable']??false),
                    'emergency'=>(bool)($input['emergency']??false),'emergency_notice_at'=>$input['emergency_notice_at']??null,
                    'birthday_grant_key'=>$preview['birthday']['identity']??null,
                    'birthday_expiry_date'=>$preview['birthday']['expiry_date']??null,
                     'birthday_permitted_end'=>$preview['birthday']['permitted_end']??null,
                    'birth_date_at_filing'=>$preview['approved_policy']['facts']['birth_date_snapshot']??null,
                ];
                $submission = LeaveFilingSubmission::query()->create([
                    'employee_id'=>$employee->id,'leavefile_id'=>$leave->id,'leave_type_id'=>$type['leave_type_id'],
                    'leave_type_revision_id'=>$type['revision_id'],'entitlement_authority_id'=>$preview['authority_id'],
                    'leave_type_rules_hash'=>$type['rules_hash'],'authority_fingerprint'=>$preview['authority_fingerprint'],
                    'submission_token'=>$token,'snapshot'=>$snapshot,'funding'=>$preview['funding'],
                    'state'=>$preview['provisional']?'provisional':'pending','submitted_by_user_id'=>$userId,
                ]);
                $this->allocations->recordAdoptedRequested($leave,$units,$userId,(int)$employee->id);
                if ($units['benefit'] > 0) $this->benefits->reserve((int)$employee->id, (int)$type['leave_type_id'],
                    (int)$leave->id, $preview['benefit']['period_key'], $units['benefit'],
                    $preview['benefit']['limit_units'], $type['rules_hash']);
                if ($units['birthday']>0) DB::table('leave_credit_birthday_reservations')->insert([
                    'employee_id'=>$employee->id,'grant_key'=>$preview['birthday']['identity'],'leave_request_id'=>$leave->id,
                    'amount'=>$units['birthday']/1000,'state'=>'pending','created_at'=>now(),'updated_at'=>now(),
                ]);
                $this->workflow->initialize($leave,$type,$preview['timekeeper_assignment_id'],$preview['head_assignment_id']);
                foreach ($stored as $kind=>$document) DB::table('leave_filing_documents')->insert([
                    'submission_id'=>$submission->id,'kind'=>$kind,'private_path'=>$document['path'],
                    'original_name'=>$document['name'],'mime_type'=>$document['mime'],'size_bytes'=>$document['size'],
                    'sha256'=>$document['sha256'],'uploaded_by_user_id'=>$userId,'created_at'=>now(),'updated_at'=>now(),
                ]);
                return $submission;
            });
        } catch (\Throwable $exception) {
            foreach ($stored as $document) StoredFile::delete($document['path'], ['local']);
            throw $exception;
        }
    }

    public function cancel(EmployeeModel $employee, int $submissionId, int $userId, string $reason): LeaveFilingSubmission
    {
        return DB::transaction(function () use ($employee,$submissionId,$userId,$reason): LeaveFilingSubmission {
            EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $submission=LeaveFilingSubmission::query()->whereKey($submissionId)->where('employee_id',$employee->id)->lockForUpdate()->firstOrFail();
            if (!in_array($submission->state,['pending','provisional'],true))
                $this->fail('submission','Only a pending request can be cancelled.');
            $workflow=LeaveApprovalWorkflow::query()->where('leavefile_id',$submission->leavefile_id)->lockForUpdate()->firstOrFail();
            if (!in_array($workflow->state,['pending_timekeeper','pending_head','pending_hr'],true))
                $this->fail('submission','Only a request awaiting review can be cancelled.');
            $leave=LeaveFile::query()->whereKey($submission->leavefile_id)->lockForUpdate()->firstOrFail();
            $this->benefits->release((int)$leave->id, 'cancelled');
            DB::table('leave_request_funding_allocations')->where('leavefile_id',$leave->id)
                ->where('stage','requested')->where('status','active')->update(['status'=>'voided','updated_at'=>now()]);
            $birthdayReservation = DB::table('leave_credit_birthday_reservations')->where('leave_request_id',$leave->id)
                ->where('state','pending')->lockForUpdate()->first();
            if ($birthdayReservation) {
                DB::table('leave_credit_birthday_reservations')->where('id',$birthdayReservation->id)
                    ->update(['state'=>'cancelled','resolved_at'=>now(),'updated_at'=>now()]);
                $expiry = $submission->snapshot['birthday_expiry_date'] ?? null;
                if ($expiry && now()->toDateString() > $expiry) {
                    $grant = DB::table('leave_credit_entitlement_events')->where('employee_id',$employee->id)
                        ->where('entitlement_key',$birthdayReservation->grant_key)->lockForUpdate()->first();
                    if (!$grant) $this->fail('submission','The original Birthday award needs review before its reservation can be released.');
                    DB::table('leave_credit_entitlement_events')->insert([
                        'employee_id'=>$employee->id,'bucket'=>'birthday','event_type'=>'expiry',
                        'benefit_period'=>$grant->benefit_period,'earning_period'=>null,
                        'accounting_year'=>$grant->accounting_year,'effective_date'=>now()->toDateString(),
                        'posted_at'=>now(),'amount'=>-((float)$birthdayReservation->amount),
                        'authority_id'=>$grant->authority_id,'rule_fingerprint'=>$grant->rule_fingerprint,
                        'entitlement_key'=>'birthday:expiry_release:'.$birthdayReservation->id,
                        'reverses_id'=>null,'reason'=>'Pending Birthday request cancelled after configured expiry',
                        'actor_id'=>$userId,'created_at'=>now(),'updated_at'=>now(),
                    ]);
                }
            }
            $leave->apprec=2; $leave->hrrev=2; $leave->save();
            $old=$workflow->state; $workflow->state='cancelled'; $workflow->version++; $workflow->save();
            LeaveApprovalAction::query()->create([
                'workflow_id'=>$workflow->id,'sequence'=>$workflow->version-1,'stage'=>'employee','action'=>'cancel',
                'from_state'=>$old,'to_state'=>'cancelled','actor_employee_id'=>$employee->id,'actor_user_id'=>$userId,
                'branch_id'=>$workflow->branch_id,'department_id'=>$workflow->department_id,'assignment_id'=>null,
                'reason'=>$reason,'acted_at'=>now(),
            ]);
            $submission->state='cancelled'; $submission->version++; $submission->cancelled_at=now();
            $submission->cancelled_by_user_id=$userId; $submission->cancellation_reason=$reason; $submission->save();
            return $submission;
        });
    }

    /** Reserved funding for a provisional Birthday request, without creating an award. */
    public function revalidateProvisional(EmployeeModel $employee, int $submissionId, int $expectedVersion, int $userId): LeaveFilingSubmission
    {
        return DB::transaction(function () use ($employee,$submissionId,$expectedVersion,$userId): LeaveFilingSubmission {
            EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $submission = LeaveFilingSubmission::query()->whereKey($submissionId)->where('employee_id',$employee->id)
                ->lockForUpdate()->firstOrFail();
            if ($submission->state !== 'provisional' || $submission->version !== $expectedVersion)
                $this->fail('submission','This provisional request has changed. Reload before revalidating funding.');
            $snapshot = $submission->snapshot;
            if (($snapshot['type']['rules']['primary_bucket'] ?? null) !== 'birthday')
                $this->fail('submission','Only provisional Birthday requests use this funding step.');
            if (empty($snapshot['birthday_grant_key']) || now()->toDateString() > ($snapshot['birthday_expiry_date'] ?? '9999-12-31'))
                $this->fail('submission','The applicable Birthday credit has expired or its award identity is unavailable.');
            if (now()->toDateString() > ($snapshot['birthday_permitted_end'] ?? '0000-01-01'))
                $this->fail('submission','The approved Birthday leave window has passed. Funding needs reviewed handling.');
            $authority = DB::table('leave_credit_entitlement_authorities')->where('id',$submission->entitlement_authority_id)->first();
            if (!$authority || $authority->state !== 'operational' || !hash_equals((string)$authority->rule_fingerprint,(string)$submission->authority_fingerprint))
                $this->fail('submission','The approved employee-year authority changed. Request HR review before funding.');
            $workflow = LeaveApprovalWorkflow::query()->where('leavefile_id',$submission->leavefile_id)->lockForUpdate()->firstOrFail();
            if (!in_array($workflow->state,['pending_timekeeper','pending_head','pending_hr'],true))
                $this->fail('submission','The review stage has changed. Ask HR to review the request.');
            $grant = DB::table('leave_credit_entitlement_events')->where('employee_id',$employee->id)
                ->where('bucket','birthday')->where('entitlement_key',$snapshot['birthday_grant_key'])
                ->whereDate('effective_date','<=',now()->toDateString())->first();
            if (!$grant) $this->fail('submission','The Birthday credit has not been posted. This request remains provisional.');
            $year = (int) substr((string)$snapshot['from'],0,4);
            $balance = $this->balances->calculate($employee,$year,now()->toDateString(),null,true,true);
            $amountUnits = $this->balances->toUnits($snapshot['days']);
            if ((int)($balance['available_birthday_units']??0) < $amountUnits)
                $this->fail('submission','Posted Birthday credit is insufficient. This request remains provisional.');
            DB::table('leave_credit_birthday_reservations')->insert([
                'employee_id'=>$employee->id,'grant_key'=>$snapshot['birthday_grant_key'],
                'leave_request_id'=>$submission->leavefile_id,'amount'=>$amountUnits/1000,
                'state'=>'pending','created_at'=>now(),'updated_at'=>now(),
            ]);
            $submission->state='pending'; $submission->version++;
            $submission->funding=['birthday'=>number_format($amountUnits/1000,3,'.','')]; $submission->save();
            return $submission;
        });
    }

    private function noticeDays(EmployeeModel $employee,string $today,string $from): int
    {
        if ($from<=$today) return 0;
        $start=CarbonImmutable::parse($today)->addDay(); $end=CarbonImmutable::parse($from)->subDay();
        if ($end->lt($start)) return 0;
        return (int) round($this->workdays->calculate($employee,$start->toDateString(),$end->toDateString())['number_of_working_days']);
    }

    private function latestApprovalDate(EmployeeModel $employee,string $from,int $workingDays): string
    {
        $cursor=CarbonImmutable::parse($from);
        if ($workingDays < 1) return $cursor->toDateString();
        $count=0;
        for ($steps=0; $steps<730; $steps++) {
            $cursor=$cursor->subDay();
            if ($this->workdays->calculate($employee,$cursor->toDateString(),$cursor->toDateString())['number_of_working_days']>0)
                $count++;
            if ($count >= $workingDays) return $cursor->toDateString();
        }
        $this->fail('inclusive_from','The configured approval deadline could not be calculated from the employee schedule.');
    }

    private function assertClaimedReturn(mixed $value, string $leaveEnd, string $today): void
    {
        if ($value === null || $value === '')
            $this->fail('claimed_return_date', 'Enter the date you actually returned to work.');
        $date = (string) $value;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))
            $this->fail('claimed_return_date', 'Enter a valid actual return date.');
        if ($date > $today)
            $this->fail('claimed_return_date', 'The actual return date is in the future. File after returning to work.');
        if ($date < $leaveEnd)
            $this->fail('claimed_return_date', 'The actual return date cannot be before the requested leave ends.');
    }

    private function fail(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
}
