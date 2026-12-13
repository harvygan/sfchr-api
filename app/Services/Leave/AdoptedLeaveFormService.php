<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\DepartmentApproverAssignment;
use App\Models\DepartmentTimekeeperAssignment;
use App\Models\LeaveFilingSubmission;
use App\Models\UserManagement\UserModel;
use App\Services\BranchBrandingService;
use App\Services\LeavePrintService;
use App\Support\Leave\LeavePrintTemplateCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Read-only document data from the original filing snapshot and actual workflow actions. */
final class AdoptedLeaveFormService
{
    public function __construct(
        private readonly LeavePrintService $legacyPrint,
        private readonly BranchBrandingService $branding,
    ) {}

    public function view(LeaveFilingSubmission $submission): string
    {
        $template = (string) ($submission->snapshot['print_template'] ?? 'general');
        if (!LeavePrintTemplateCatalog::supports($template,
            (string) ($submission->snapshot['type']['rules']['filing_profile'] ?? ''))) {
            throw new \DomainException('The saved application form is not compatible with its original leave type.');
        }
        return match ($template) {
            LeavePrintTemplateCatalog::GENERAL => 'pages.employee_page.filling.leave.leave_request_print',
            LeavePrintTemplateCatalog::VACATION => 'pages.employee_page.filling.leave.official_vacation_form',
            LeavePrintTemplateCatalog::SICK => 'pages.employee_page.filling.leave.official_sick_form',
            LeavePrintTemplateCatalog::BIRTHDAY => 'pages.employee_page.filling.leave.official_birthday_form',
        };
    }

    public function data(LeaveFilingSubmission $submission): array
    {
        $submission->loadMissing('leave.employee.department', 'leave.employee.position', 'leave.employee.eminfo', 'leave.branchAtFiling');
        $leave = $submission->leave;
        if (!$leave || !$leave->employee) throw new \DomainException('The original leave application is unavailable.');
        $snapshot = $submission->snapshot;
        if (($snapshot['print_template'] ?? 'general') === LeavePrintTemplateCatalog::GENERAL) {
            $payload = $this->legacyPrint->buildPrintablePayload($leave);
            $payload['leave_type']['label'] = $snapshot['type']['leave_type_name'] ?? $payload['leave_type']['label'];
            $payload['leave_type']['other_text'] = $payload['leave_type']['label'];
            $head = DB::table('leave_approval_actions as action')
                ->join('leave_approval_workflows as workflow', 'workflow.id', '=', 'action.workflow_id')
                ->where('workflow.leavefile_id', $leave->id)->where('action.stage', 'department_head')
                ->where('action.action', 'approve')->orderBy('action.sequence')->first(['action.actor_employee_id']);
            if (!$head) {
                $payload['signatories']['operations_manager'] = null;
                $payload['signatories']['operations_manager_display_name'] = null;
                $payload['signatories']['operations_manager_approval_heading'] = 'FOR APPROVAL BY:';
            } else {
                $name = EmployeeModel::query()->whereKey($head->actor_employee_id)->first()?->full_name;
                $payload['signatories']['operations_manager'] = $name;
                $payload['signatories']['operations_manager_display_name'] = $name;
            }
            $payload['signatories']['operations_manager_approval_status'] = match ($submission->state) {
                'finally_approved' => 'FINALLY APPROVED', 'reversed' => 'FINAL APPROVAL REVERSED',
                'cancelled' => 'APPLICATION CANCELLED', 'rejected' => 'APPLICATION REJECTED',
                default => 'PENDING APPROVAL',
            };
            return $payload;
        }
        $settings = $this->legacyPrint->settingsForPdfDownload();
        $workflow = DB::table('leave_approval_workflows')->where('leavefile_id', $leave->id)->first();
        $actions = $workflow ? DB::table('leave_approval_actions')->where('workflow_id', $workflow->id)
            ->orderBy('sequence')->get() : collect();
        $employeeIds = $actions->pluck('actor_employee_id')->filter(fn ($id) => (int) $id > 0)->unique()->all();
        $actors = EmployeeModel::query()->whereIn('id', $employeeIds)->get()->keyBy('id');
        $actionFor = function (string $stage, array $accepted) use ($actions, $actors): ?array {
            $action = $actions->first(fn ($row) => $row->stage === $stage && in_array($row->action, $accepted, true));
            if (!$action) return null;
            $account = UserModel::query()->whereKey($action->actor_user_id)->first();
            return ['name' => $actors->get((int) $action->actor_employee_id)?->full_name
                ?: (trim((string) ($account?->fullname ?? '')) ?: $account?->username),
                'date' => CarbonImmutable::parse($action->acted_at, config('app.timezone'))->format('F j, Y'),
                'action' => $action->action];
        };
        $profile = $snapshot['type']['rules']['filing_profile'] ?? null;
        $funding = $submission->funding;
        $paid = collect(['vl', 'sl', 'sil', 'birthday', 'benefit'])->sum(fn ($bucket) => (float) ($funding[$bucket] ?? 0));
        $birthday = $snapshot['birth_date_at_filing'] ?? $leave->employee->eminfo?->bdate;
        $birthDate = $birthday ? CarbonImmutable::parse($birthday) : null;
        $branding = $this->branding->resolveForLeave($leave);
        $previous = LeaveFilingSubmission::query()->with('leave')->where('employee_id', $submission->employee_id)
            ->where('leave_type_id', $submission->leave_type_id)->where('id', '<', $submission->id)
            ->orderByDesc('id')->first();
        $previousDate = $previous?->leave?->filingdate;
        $leaveStart = !empty($snapshot['from']) ? CarbonImmutable::parse($snapshot['from']) : null;
        $filingDate = CarbonImmutable::parse($leave->filingdate)->toDateString();
        $timekeeperPrimary = null;
        if ($workflow?->timekeeper_assignment_id) {
            $assignment = DepartmentTimekeeperAssignment::query()->find($workflow->timekeeper_assignment_id);
            $primary = $assignment && (int) $assignment->priority === 1 ? $assignment
                : DepartmentTimekeeperAssignment::query()->where('branch_id', $workflow->branch_id)
                    ->where('department_id', $workflow->department_id)->where('priority', 1)
                    ->where('created_at', '<=', $workflow->created_at)
                    ->whereDate('effective_from', '<=', $filingDate)
                    ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $filingDate))
                    ->orderByDesc('effective_from')->first();
            $timekeeperPrimary = $primary?->employee?->full_name;
        }
        $headPrimary = null;
        if ($workflow?->head_assignment_id) {
            $assignment = DepartmentApproverAssignment::query()->find($workflow->head_assignment_id);
            $primary = $assignment && (int) $assignment->priority === 1 ? $assignment
                : DepartmentApproverAssignment::query()->where('branch_id', $workflow->branch_id)
                    ->where('department_id', $workflow->department_id)->where('priority', 1)
                    ->where('created_at', '<=', $workflow->created_at)
                    ->whereDate('effective_from', '<=', $filingDate)
                    ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $filingDate))
                    ->orderByDesc('effective_from')->first();
            $headPrimary = $primary?->approver?->full_name;
        }
        $paidBuckets = collect(['vl', 'sl', 'sil', 'birthday', 'benefit'])->filter(fn ($bucket) => (float) ($funding[$bucket] ?? 0) > 0)->values();
        $creditTitle = $paidBuckets->contains('benefit') ? strtoupper((string)($snapshot['type']['leave_type_name'] ?? 'INDEPENDENT PAID BENEFIT')).' BENEFIT'
            : ($paidBuckets->count() === 1
            ? strtoupper((string) $paidBuckets->first()).' LEAVE CREDITS'
            : ($profile === 'birthday' ? 'BIRTHDAY LEAVE CREDITS' : 'LEAVE CREDITS'));
        return [
            'submission' => $submission, 'leave' => $leave, 'settings' => $settings,
            'template' => $snapshot['print_template'], 'profile' => $profile,
            'form_title' => match ($snapshot['print_template']) {
                'vacation' => 'APPLICATION FOR VACATION LEAVE',
                'sick' => 'APPLICATION FOR SICK LEAVE',
                'birthday' => 'APPLICATION FOR BIRTHDAY LEAVE',
                default => 'LEAVE APPLICATION',
            },
            'credit_title' => $creditTitle,
            'employee' => $leave->employee,
            'snapshot' => $snapshot, 'funding' => $funding,
            'paid_days' => number_format($paid, 3, '.', ''),
            'unpaid_days' => number_format((float) ($funding['unpaid'] ?? 0), 3, '.', ''),
            'birth_date' => $birthDate?->format('F j, Y'),
            'age_at_filing' => $birthDate ? (int) floor($birthDate->diffInYears(CarbonImmutable::parse($leave->filingdate))) : null,
            'birthday_month_offset' => $birthDate && $leaveStart ? $leaveStart->month - $birthDate->month : null,
            'previous_filing_date' => $previousDate ? CarbonImmutable::parse($previousDate)->format('F j, Y') : null,
            'previous_filing_label' => match ($profile) {
                'sick' => 'Date of previously filed SL',
                'birthday' => 'Date of previously filed Birthday Leave',
                default => ($snapshot['type']['leave_type_code'] ?? null) === 'vacation_leave'
                    ? 'Date of previously filed VL' : 'Date of previously filed '.($snapshot['type']['leave_type_name'] ?? 'Leave'),
            },
            'timekeeper_action' => $actionFor('timekeeper', ['review']),
            'head_action' => $actionFor('department_head', ['approve']),
            'hr_action' => $actionFor('hr_final', ['finalize']),
            'timekeeper_required' => $workflow?->timekeeper_assignment_id !== null,
            'intended_timekeeper' => $timekeeperPrimary ?: 'Unassigned',
            'intended_head' => $headPrimary ?: 'Unassigned',
            'brand_logo' => $settings->show_logo && $branding['source'] === 'branch' ? $branding['logo_data_uri'] : null,
            'brand_logo_issue' => $settings->show_logo && $branding['source'] !== 'branch'
                ? 'The applicable branch logo is unavailable in Branch Branding.' : null,
            'brand_name' => $settings->institution_name ?: 'St. Ferdinand College',
            'brand_address' => $settings->institution_address ?: 'City of Ilagan, Isabela',
            'status' => match ($submission->state) {
                'finally_approved' => 'Finally Approved', 'reversed' => 'Approval Reversed',
                'rejected' => 'Rejected', 'cancelled' => 'Cancelled',
                'provisional' => 'Provisional — Awaiting Posted Birthday Credit',
                default => 'Pending Approval',
            },
        ];
    }
}
