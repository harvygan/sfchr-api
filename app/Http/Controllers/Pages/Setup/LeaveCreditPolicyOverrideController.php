<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Exceptions\InvalidLeaveCreditPolicyAssignment;
use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Models\LeaveCreditPolicySetting;
use App\Models\LeaveCreditYearSnapshot;
use App\Services\Leave\LeaveCreditPolicyAssignmentService;
use App\Services\Leave\LeaveCreditPolicyResolver;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LeaveCreditPolicyOverrideController extends Controller
{
    public function __construct(
        private readonly LeaveCreditPolicyAssignmentService $assignments,
        private readonly LeaveCreditPolicyResolver $resolver,
        private readonly ActivityLogger $logger,
    ) {
        $this->middleware(['auth', 'backoffice.context']);
    }

    public function index()
    {
        $currentYear = (int) now()->year;
        $rows = EmployeeLeaveCreditPolicyAssignment::query()
            ->with(['employee', 'policy', 'assigner'])
            ->orderBy('employee_id')
            ->get();
        $assignedEmployeeIds = $rows->pluck('employee_id');
        $snapshotYears = LeaveCreditYearSnapshot::query()
            ->select(['employee_id', 'credit_year'])
            ->orderBy('credit_year')
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($items): array => $items->pluck('credit_year')->map(fn ($year): int => (int) $year)->values()->all());
        $employees = EmployeeModel::query()
            ->where('emrem', 1)
            ->orderBy('lname')
            ->orderBy('fname')
            ->get(['id', 'ecode', 'dtrid', 'fname', 'mname', 'lname', 'emrem', 'branch', 'dept']);
        $policies = LeaveCreditPolicy::query()
            ->where('is_active', true)
            ->whereIn('accrual_method', [
                LeaveCreditPolicy::ACCRUAL_MONTHLY,
                LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT,
            ])
            ->orderBy('name')
            ->get();
        $defaultPolicy = LeaveCreditPolicySetting::query()->with('defaultPolicy')->find(1)?->defaultPolicy;

        return view('pages.setup.leave_credit_policy_overrides.index', [
            'assignments' => $rows->map(fn (EmployeeLeaveCreditPolicyAssignment $assignment): array => $this->present($assignment, $currentYear, $snapshotYears->get($assignment->employee_id, [])))->values(),
            'employees' => $employees->map(fn (EmployeeModel $employee): array => $this->presentEmployee($employee, $assignedEmployeeIds->contains($employee->id)))->values(),
            'policies' => $policies->map(fn (LeaveCreditPolicy $policy): array => $this->presentPolicy($policy))->values(),
            'defaultPolicy' => $defaultPolicy === null ? null : $this->presentPolicy($defaultPolicy),
            'currentYear' => $currentYear,
            'branches' => ComBranch::query()->orderBy('name')->get(['id', 'name']),
            'departments' => DepartmentModel::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'policy_id' => ['required', 'integer', 'exists:leave_credit_policies,id'],
            'effective_from_year' => ['required', 'integer'],
        ]);
        $assignment = $this->assignments->assign((int) $data['employee_id'], (int) $data['policy_id'], (int) $data['effective_from_year'], $this->actorId($request));
        $this->logger->write('leave_credit_policy_override', 'assign', sprintf(
            'Assigned leave-credit policy override employee_id=%d policy_id=%d effective_from_year=%d.',
            $assignment->employee_id, $assignment->policy_id, $assignment->effective_from_year
        ), $assignment->employee_id, $this->actorId($request));

        return response()->json([
            'message' => 'Employee policy override assigned.',
            'data' => $this->present($assignment, (int) now()->year, $this->snapshotYears($assignment->employee_id)),
        ], 201);
    }

    public function update(Request $request, EmployeeLeaveCreditPolicyAssignment $assignment): JsonResponse
    {
        $data = $request->validate([
            'policy_id' => ['required', 'integer', 'exists:leave_credit_policies,id'],
            'effective_from_year' => ['required', 'integer'],
        ]);
        $before = $assignment->only(['policy_id', 'effective_from_year']);
        $updated = $this->assignments->reassign($assignment, (int) $data['policy_id'], (int) $data['effective_from_year'], $this->actorId($request));
        $this->logger->write('leave_credit_policy_override', 'reassign', sprintf(
            'Changed leave-credit policy override employee_id=%d old_policy_id=%d new_policy_id=%d old_effective_from_year=%d new_effective_from_year=%d.',
            $updated->employee_id, $before['policy_id'], $updated->policy_id, $before['effective_from_year'], $updated->effective_from_year
        ), $updated->employee_id, $this->actorId($request));

        return response()->json([
            'message' => 'Employee policy override updated.',
            'data' => $this->present($updated, (int) now()->year, $this->snapshotYears($updated->employee_id)),
        ]);
    }

    public function clear(Request $request, EmployeeLeaveCreditPolicyAssignment $assignment): JsonResponse
    {
        $before = $assignment->only(['employee_id', 'policy_id', 'effective_from_year']);
        $employeeId = $this->assignments->clear($assignment, $this->actorId($request));
        $this->logger->write('leave_credit_policy_override', 'clear', sprintf(
            'Cleared leave-credit policy override employee_id=%d old_policy_id=%d old_effective_from_year=%d.',
            $employeeId, $before['policy_id'], $before['effective_from_year']
        ), $employeeId, $this->actorId($request));

        return response()->json([
            'message' => 'Employee policy override cleared.',
            'data' => [
                'employee_id' => $employeeId,
                'resolution' => $this->presentResolution($employeeId, (int) now()->year),
            ],
        ]);
    }

    /** @param array<int, int> $snapshotYears */
    private function present(EmployeeLeaveCreditPolicyAssignment $assignment, int $targetYear, array $snapshotYears): array
    {
        $assignment->loadMissing(['employee', 'policy', 'assigner']);

        return [
            'id' => (int) $assignment->id,
            'employee' => $this->presentEmployee($assignment->employee, true),
            'policy' => $this->presentPolicy($assignment->policy),
            'effective_from_year' => (int) $assignment->effective_from_year,
            'assigned_at' => $assignment->assigned_at?->toIso8601String(),
            'assigned_at_label' => $assignment->assigned_at?->format('M d, Y h:i A'),
            'assigned_by_name' => $assignment->assigner?->fullname ?? $assignment->assigner?->username,
            'initialized_years' => array_values($snapshotYears),
            'resolution' => $this->presentResolution((int) $assignment->employee_id, $targetYear),
        ];
    }

    private function presentResolution(int $employeeId, int $targetYear): array
    {
        try {
            $resolved = $this->resolver->resolve($employeeId, $targetYear);

            return [
                'target_year' => $targetYear,
                'source' => $resolved['source'],
                'source_label' => match ($resolved['source']) {
                    'employee_override' => 'Employee Override',
                    'company_default' => 'Company Default',
                    default => 'No Policy Configured',
                },
                'policy_name' => $resolved['policy']?->name,
                'valid' => true,
                'message' => null,
            ];
        } catch (InvalidLeaveCreditPolicyAssignment $exception) {
            return [
                'target_year' => $targetYear,
                'source' => 'invalid',
                'source_label' => 'Invalid Assignment',
                'policy_name' => null,
                'valid' => false,
                'message' => $exception->getMessage(),
            ];
        }
    }

    private function presentEmployee(EmployeeModel $employee, bool $hasAssignment): array
    {
        $lastName = trim((string) $employee->lname);
        $givenNames = collect([$employee->fname, $employee->mname])
            ->map(static fn ($value): string => trim((string) $value))
            ->filter()
            ->implode(' ');

        return [
            'id' => (int) $employee->id,
            'name' => $lastName !== ''
                ? trim($lastName . ($givenNames !== '' ? ', '.$givenNames : ''))
                : $givenNames,
            'code' => $employee->ecode,
            'dtr_id' => $employee->dtrid,
            'branch_id' => $employee->branch === null ? null : (int) $employee->branch,
            'department_id' => $employee->dept === null ? null : (int) $employee->dept,
            'active' => (int) $employee->emrem === 1,
            'has_assignment' => $hasAssignment,
        ];
    }

    private function presentPolicy(LeaveCreditPolicy $policy): array
    {
        return [
            'id' => (int) $policy->id,
            'name' => $policy->name,
            'accrual_method' => $policy->accrual_method,
            'vl_credit_amount' => (string) $policy->vl_credit_amount,
            'sl_credit_amount' => (string) $policy->sl_credit_amount,
            'sil_credit_amount' => (string) $policy->sil_credit_amount,
            'is_active' => (bool) $policy->is_active,
        ];
    }

    /** @return array<int, int> */
    private function snapshotYears(int $employeeId): array
    {
        return LeaveCreditYearSnapshot::query()->where('employee_id', $employeeId)->orderBy('credit_year')->pluck('credit_year')->map(fn ($year): int => (int) $year)->all();
    }

    private function actorId(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
    }
}
