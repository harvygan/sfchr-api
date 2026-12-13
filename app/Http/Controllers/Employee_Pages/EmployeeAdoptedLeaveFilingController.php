<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\DepartmentApproverAssignment;
use App\Models\DepartmentTimekeeperAssignment;
use App\Models\LeaveFilingSubmission;
use App\Models\UserManagement\UserModel;
use App\Services\Leave\AdoptedLeaveFilingService;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Leave\AdoptedLeaveFormService;
use App\Services\PdfDownloadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class EmployeeAdoptedLeaveFilingController extends Controller
{
    public function __construct(private readonly AdoptedLeaveFilingService $filings,
        private readonly LeaveCreditBalanceService $balances) {}

    private function employee(): EmployeeModel
    {
        $id = (int) (auth()->user()?->employee_id ?? 0);
        abort_if($id < 1, 403, 'An employee-linked account is required.');
        return EmployeeModel::query()->findOrFail($id);
    }

    public function catalog(): JsonResponse
    {
        $employee = $this->employee();
        $today = now()->toDateString();
        $balance = $this->balances->calculate($employee, (int) now()->year, $today);
        $policyReady = app(\App\Services\Leave\LeaveCreditAdoptedCapabilityGuard::class)
            ->isAdopted((int) $employee->id, (int) now()->year);
        return response()->json(['types'=>$this->filings->availableTypes($employee),
            'balances'=>collect(['vl','sl','sil','birthday'])->mapWithKeys(fn ($bucket)=>[
                $bucket=>($balance['configured']??false)
                    ? number_format(max(0,(int)($balance['available_'.$bucket.'_units']??0))/1000,3,'.','') : null,
            ])->all(),
            'configured'=>(bool)($balance['configured']??false),
            'policy_ready'=>$policyReady,
            'can_submit'=>$policyReady && (bool)auth()->user()?->can('create employee leave')]);
    }

    private function input(Request $request): array
    {
        return $request->validate([
            'leave_type_id'=>['required','integer','exists:leave_types,id'],
            'subtype_code'=>['nullable','string','max:64'],
            'inclusive_from'=>['required','date_format:Y-m-d'],
            'inclusive_to'=>['required','date_format:Y-m-d','after_or_equal:inclusive_from'],
            'duration_type'=>['nullable','in:whole_day,first_half,second_half'],
            'reason'=>['nullable','string','max:2000'],
            'emergency'=>['nullable','boolean'],
            'emergency_notice_at'=>['nullable','date'],
            'claimed_return_date'=>['nullable','date_format:Y-m-d'],
            'confinement'=>['nullable','boolean'],
            'operation'=>['nullable','boolean'],
            'fitness_applicable'=>['nullable','boolean'],
            'benefit_event_date'=>['nullable','date_format:Y-m-d'],
            'benefit_relationship'=>['nullable','string','max:80'],
            'benefit_event_person'=>['nullable','string','max:160'],
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $employee=$this->employee();
        $input=$this->input($request);
        $input['emergency_evidence']=$request->hasFile('emergency_evidence') || $request->boolean('emergency_evidence_present');
        $preview=$this->filings->preview($employee,$input);
        return response()->json(['preview'=>$this->publicPreview($preview)]);
    }

    public function submit(Request $request): JsonResponse
    {
        $employee=$this->employee();
        $input=$this->input($request);
        $more=$request->validate([
            'preview_fingerprint'=>['required','regex:/^[a-f0-9]{64}$/'],
            'submission_token'=>['required','uuid'],
            'medical_certificate'=>['nullable','file','mimes:pdf,jpg,jpeg,png','max:10240'],
            'emergency_evidence'=>['nullable','file','mimes:pdf,jpg,jpeg,png','max:10240'],
            'confinement_document'=>['nullable','file','mimes:pdf,jpg,jpeg,png','max:10240'],
            'operation_document'=>['nullable','file','mimes:pdf,jpg,jpeg,png','max:10240'],
            'fitness_document'=>['nullable','file','mimes:pdf,jpg,jpeg,png','max:10240'],
            'benefit_event_document'=>['nullable','file','mimes:pdf,jpg,jpeg,png','max:10240'],
            'supporting_document'=>['nullable','file','mimes:pdf,jpg,jpeg,png','max:10240'],
        ]);
        $input['emergency_evidence']=$request->hasFile('emergency_evidence');
        $files=[];
        foreach (['medical_certificate','emergency_evidence','confinement_document','operation_document','fitness_document','benefit_event_document','supporting_document'] as $kind)
            if ($request->hasFile($kind)) $files[$kind]=$request->file($kind);
        $submission=$this->filings->submit($employee,$input,$more['preview_fingerprint'],$more['submission_token'],(int)auth()->id(),$files);
        return response()->json(['message'=>'Pending leave application submitted. No credits were consumed or DTR posted.',
            'submission_id'=>$submission->id,'state'=>$submission->state],201);
    }

    public function history(): JsonResponse
    {
        $employee=$this->employee();
        $rows=LeaveFilingSubmission::query()->where('employee_id',$employee->id)->orderByDesc('id')->limit(100)
            ->get(['id','leavefile_id','snapshot','funding','state','version','created_at','cancelled_at']);
        $documents=DB::table('leave_filing_documents')->whereIn('submission_id',$rows->pluck('id'))
            ->get(['id','submission_id','kind','original_name'])->groupBy('submission_id');
        $workflows=DB::table('leave_approval_workflows')->whereIn('leavefile_id',$rows->pluck('leavefile_id'))
            ->get(['id','leavefile_id','state','timekeeper_assignment_id','head_assignment_id'])->keyBy('leavefile_id');
        $actions=DB::table('leave_approval_actions')->whereIn('workflow_id',$workflows->pluck('id'))
            ->orderBy('sequence')->get(['workflow_id','stage','action','from_state','actor_employee_id','actor_user_id','reason','acted_at'])
            ->groupBy('workflow_id');
        $timekeepers=DepartmentTimekeeperAssignment::query()->with('employee')
            ->whereIn('id',$workflows->pluck('timekeeper_assignment_id')->filter()->unique())->get()->keyBy('id');
        $heads=DepartmentApproverAssignment::query()->with('approver')
            ->whereIn('id',$workflows->pluck('head_assignment_id')->filter()->unique())->get()->keyBy('id');
        $userNames=UserModel::query()->whereIn('id',$actions->flatten(1)->pluck('actor_user_id')->unique())
            ->get()->mapWithKeys(fn ($account)=>[$account->id=>trim((string)($account->fullname??''))?:$account->username]);
        $employeeNames=EmployeeModel::query()->whereIn('id',$actions->flatten(1)->pluck('actor_employee_id')->filter()->unique())
            ->get()->mapWithKeys(fn ($actor)=>[$actor->id=>$actor->full_name]);
        return response()->json(['applications'=>$rows->map(function ($row) use ($documents,$workflows,$actions,$timekeepers,$heads,$userNames,$employeeNames) {
            $data=$row->toArray();
            $workflow=$workflows->get($row->leavefile_id);
            $data['approval_stage']=$workflow?->state;
            $workflowActions=$workflow ? ($actions->get($workflow->id)??collect()) : collect();
            $data['approval_history']=$workflow ? $workflowActions->map(fn ($action)=>[
                'stage'=>$action->stage,'action'=>$action->action,
                'actor_name'=>$employeeNames->get($action->actor_employee_id)
                    ??$userNames->get($action->actor_user_id)??'Account '.$action->actor_user_id,
                'reason'=>$action->reason,'acted_at'=>$action->acted_at,
                'acted_at_display'=>$action->acted_at
                    ? \Carbon\CarbonImmutable::parse($action->acted_at,config('app.timezone'))->format('F j, Y g:i A')
                    : null,
            ])->values()->all() : [];
            $snapshot=is_array($row->snapshot)?$row->snapshot:[];
            $profile=(string)($snapshot['approval_profile']??'');
            $route=match($profile){
                'timekeeper_head_hr'=>[
                    ['key'=>'timekeeper','label'=>'Department Timekeeper','approver'=>$timekeepers->get($workflow?->timekeeper_assignment_id)?->employee?->full_name],
                    ['key'=>'department_head','label'=>'Department Head','approver'=>$heads->get($workflow?->head_assignment_id)?->approver?->full_name],
                    ['key'=>'hr_final','label'=>'HR final review','approver'=>null],
                ],
                'head_hr','department_head_hr'=>[
                    ['key'=>'department_head','label'=>'Department Head','approver'=>$heads->get($workflow?->head_assignment_id)?->approver?->full_name],
                    ['key'=>'hr_final','label'=>'HR final review','approver'=>null],
                ],
                default=>[],
            };
            $pendingKey=match((string)($workflow?->state??'')){
                'pending_timekeeper'=>'timekeeper','pending_head'=>'department_head','pending_hr'=>'hr_final',default=>null,
            };
            $terminal=(string)($workflow?->state??'');
            if($terminal==='cancelled'){
                $lastAction=$workflowActions->last();
                $pendingKey=match((string)($lastAction?->from_state??'')){
                    'pending_timekeeper'=>'timekeeper','pending_head'=>'department_head','pending_hr'=>'hr_final',default=>null,
                };
            }
            $rejectedStage=$workflowActions->first(fn($action)=>$action->action==='reject')?->stage;
            $data['approval_path']=collect($route)->map(function($stage,$index)use($workflowActions,$pendingKey,$terminal,$rejectedStage,$route){
                $action=$workflowActions->first(fn($entry)=>$entry->stage===$stage['key']);
                if($action){$state=$action->action==='reject'?'rejected':($action->action==='cancel'?'cancelled':'completed');}
                elseif($terminal==='finally_approved'){$state='completed';}
                elseif($rejectedStage){
                    $rejectedIndex=array_search($rejectedStage,array_column($route,'key'),true);
                    $state=$rejectedIndex===false
                        ? 'upcoming'
                        : ($index<$rejectedIndex?'completed':($index===$rejectedIndex?'rejected':'skipped'));
                }elseif($terminal==='cancelled'){$state=$stage['key']===$pendingKey?'cancelled':($pendingKey===null?'skipped':($index<array_search($pendingKey,array_column($route,'key'),true)?'completed':'upcoming'));}
                elseif($pendingKey!==null){$pendingIndex=array_search($pendingKey,array_column($route,'key'),true);$state=$pendingIndex===false?'upcoming':($stage['key']===$pendingKey?'current':($index<$pendingIndex?'completed':'upcoming'));}
                else{$state='upcoming';}
                return ['label'=>$stage['label'],'approver'=>$stage['approver'],'state'=>$state];
            })->values()->all();
            $data['documents']=($documents->get($row->id)??collect())->map(fn ($document)=>[
                'kind'=>$document->kind,'name'=>$document->original_name,
                'url'=>route('employee_page.filling.leave.adopted.documents.download',
                    ['submission'=>$row->id,'document'=>$document->id]),
            ])->values()->all();
            return $data;
        })]);
    }

    public function cancel(Request $request, LeaveFilingSubmission $submission): JsonResponse
    {
        $employee=$this->employee();
        $data=$request->validate(['reason'=>['required','string','min:5','max:1000']]);
        $result=$this->filings->cancel($employee,(int)$submission->id,(int)auth()->id(),$data['reason']);
        return response()->json(['message'=>'Pending application cancelled and reservation released.','state'=>$result->state]);
    }

    public function revalidate(Request $request, LeaveFilingSubmission $submission): JsonResponse
    {
        $employee=$this->employee();
        $data=$request->validate(['version'=>['required','integer','min:1']]);
        $result=$this->filings->revalidateProvisional($employee,(int)$submission->id,(int)$data['version'],(int)auth()->id());
        return response()->json(['message'=>'Posted Birthday credit is now reserved for this pending application.',
            'state'=>$result->state,'version'=>$result->version]);
    }

    public function download(LeaveFilingSubmission $submission, int $document)
    {
        $employee=$this->employee();
        abort_unless((int)$submission->employee_id===(int)$employee->id,403);
        $row=DB::table('leave_filing_documents')->where('submission_id',$submission->id)->where('id',$document)->first();
        abort_unless($row,404);
        abort_unless(Storage::disk('local')->exists($row->private_path),404);
        return Storage::disk('local')->download($row->private_path,$row->original_name);
    }

    public function printForm(LeaveFilingSubmission $submission, AdoptedLeaveFormService $forms)
    {
        abort_unless(auth()->user()?->can('employee leave print')
            && (int) $submission->employee_id === (int) $this->employee()->id, 403);
        return view($forms->view($submission), $forms->data($submission));
    }

    public function downloadForm(LeaveFilingSubmission $submission, AdoptedLeaveFormService $forms, PdfDownloadService $pdf)
    {
        abort_unless(auth()->user()?->can('employee leave print')
            && (int) $submission->employee_id === (int) $this->employee()->id, 403);
        $data = $forms->data($submission);
        if ($forms->view($submission) === 'pages.employee_page.filling.leave.leave_request_print')
            $data['pdf_stylesheet'] = file_get_contents(public_path('css/print/leave-request-form.css'));
        return $pdf->download($forms->view($submission), $data,
            'SFC-Leave-Application-'.$submission->id.'.pdf');
    }

    private function publicPreview(array $preview): array
    {
        return [
            'leave_type'=>$preview['type']['leave_type_name'],'revision'=>$preview['type']['revision'],
            'primary_bucket'=>$preview['type']['rules']['primary_bucket'],
            'approval_profile'=>$preview['type']['rules']['approval_profile'],
            'from'=>$preview['from'],'to'=>$preview['to'],'days'=>number_format($preview['days'],3,'.',''),
            'funding'=>$preview['funding'],'balances'=>collect(['vl','sl','sil','birthday'])->mapWithKeys(fn ($bucket)=>[
                $bucket=>isset($preview['balance']['available_'.$bucket.'_units'])
                    ? number_format(max(0,(int)$preview['balance']['available_'.$bucket.'_units'])/1000,3,'.','') : null,
            ])->all(),
            'provisional'=>$preview['provisional'],'certificate_required'=>$preview['certificate_required'],
            'required_documents'=>$preview['required_documents'],
            'benefit'=>$preview['benefit'], 'funding_segments'=>$preview['funding_segments'],
            'return_verification_required'=>$preview['return_verification_required'],
            'notice_days'=>$preview['notice_days'],'preview_fingerprint'=>$preview['preview_fingerprint'],
            'subtype'=>$preview['subtype'] ?? null,
            'approval_deadline'=>$preview['approval_deadline'],
            'can_submit'=>(bool)auth()->user()?->can('create employee leave'),
        ];
    }
}
