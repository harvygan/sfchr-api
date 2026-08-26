<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\DepartmentModel;
use App\Models\UserManagement\UserModel;
use App\Models\EmployeeModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DepartmentController extends Controller
{
    private const MODULE_KEY = 'department';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DepartmentApproverResolver $approverResolver
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view department'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed department setup page for department management.'
        );

        return view('pages.setup.department.index');
    }

    public function loadDepartment(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view department'), 403);

        $departments = DepartmentModel::with(['head', 'departmentHead', 'substituteHead'])->get();
        $employees = $this->approverResolver->departmentSetupCandidates();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'department' => $departments,
                'users' => UserModel::all(),
                'employees' => $employees,
            ],
        ]);
    }

    public function createDepartment(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create department'), 403);

        try {
            $validated = $request->validate([
                'code' => 'required|string',
                'name' => 'nullable|string',
                'headid' => 'nullable|string',
                'department_head_employee_id' => ['nullable', 'integer'],
                'substitute_head_employee_id' => ['nullable', 'integer'],
            ]);

            $this->validateApproverAssignments($validated);

            if (DepartmentModel::where('code', $validated['code'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Department code already exists.',
                    'errors' => ['code' => ['This Department code is already taken.']],
                ], 200);
            }

            $department = DepartmentModel::create($validated);
            $department->load('head');

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created department: %s.',
                    $this->describeDepartment($department)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Department created successfully!',
                'data' => $department,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateDepartment(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update department'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:comoffice,id',
                'code' => 'required|string',
                'name' => 'nullable|string',
                'headid' => 'nullable|integer|exists:muser,id',
                'department_head_employee_id' => ['nullable', 'integer'],
                'substitute_head_employee_id' => ['nullable', 'integer'],
            ]);

            $this->validateApproverAssignments($validated);

            if (
                DepartmentModel::where('code', $validated['code'])
                    ->where('id', '!=', $validated['id'])
                    ->exists()
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Branch code already exists.',
                ], 409);
            }

            $department = DepartmentModel::with('head')->findOrFail($validated['id']);
            $old = $department->getOriginal();

            $department->update($validated);
            $department->load('head');

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated department: %s; changes: %s.',
                    $this->describeDepartment($department),
                    $this->buildDepartmentChangeSummary($old, $department)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Department updated successfully!',
                'data' => $department,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteDepartment(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete department'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:comoffice,id',
            ]);

            $department = DepartmentModel::with('head')->findOrFail($validated['id']);
            $departmentSummary = $this->describeDepartment($department);

            $department->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted department: %s.',
                    $departmentSummary
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Department deleted successfully!',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Delete failed!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: null
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so department actions still work.
        }
    }

    private function describeDepartment(DepartmentModel $department): string
    {
        $department->loadMissing('head');

        return sprintf(
            'id=%d, code=%s, name=%s, head=%s',
            (int) $department->id,
            $this->formatAuditValue($department->code),
            $this->formatAuditValue($department->name),
            $this->formatHeadReference(
                $this->normalizeNullableInt($department->headid),
                $department->head
            )
        );
    }

    private function validateApproverAssignments(array $validated): void
    {
        $headId = (int) ($validated['department_head_employee_id'] ?? 0);
        $substituteId = (int) ($validated['substitute_head_employee_id'] ?? 0);

        if ($headId > 0 && $substituteId > 0 && $headId === $substituteId) {
            throw ValidationException::withMessages([
                'substitute_head_employee_id' => 'Department Head and Substitute Head must be different employees.',
            ]);
        }

        foreach ([
            'department_head_employee_id' => $headId,
            'substitute_head_employee_id' => $substituteId,
        ] as $field => $employeeId) {
            if ($employeeId <= 0) {
                continue;
            }

            $employee = EmployeeModel::query()->find($employeeId);
            if (! $employee || (int) $employee->emrem !== 1) {
                throw ValidationException::withMessages([$field => 'Select an active employee.']);
            }

            if (! $this->approverResolver->hasUsableEmployeeApprover($employee)) {
                throw ValidationException::withMessages([$field => 'The selected employee does not have a usable Employee Pages approval account.']);
            }
        }
    }

    private function buildDepartmentChangeSummary(array $old, DepartmentModel $department): string
    {
        $department->loadMissing('head');

        $fields = ['code', 'name'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $department->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        $oldHeadId = $this->normalizeNullableInt($old['headid'] ?? null);
        $newHeadId = $this->normalizeNullableInt($department->headid);

        if ($oldHeadId !== $newHeadId) {
            $headIds = array_values(array_unique(array_filter([$oldHeadId, $newHeadId])));
            $heads = $headIds === []
                ? collect()
                : UserModel::query()->whereIn('id', $headIds)->get()->keyBy('id');

            $changes[] = sprintf(
                'head: %s -> %s',
                $this->formatHeadReference($oldHeadId, $heads->get($oldHeadId)),
                $this->formatHeadReference($newHeadId, $heads->get($newHeadId) ?? $department->head)
            );
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function formatHeadReference(?int $headId, ?UserModel $head = null): string
    {
        if ($headId === null) {
            return 'null';
        }

        $head ??= UserModel::query()->find($headId);

        return sprintf(
            'id=%d, name=%s',
            $headId,
            $this->formatAuditValue($this->resolveUserDisplayName($head))
        );
    }

    private function resolveUserDisplayName(?UserModel $user): string
    {
        if ($user === null) {
            return 'Unknown';
        }

        $displayName = trim((string) ($user->fullname ?? ''));

        if ($displayName !== '') {
            return $displayName;
        }

        $displayName = trim((string) ($user->username ?? ''));

        if ($displayName !== '') {
            return $displayName;
        }

        $displayName = trim((string) ($user->uname ?? ''));

        return $displayName !== '' ? $displayName : 'Unknown';
    }

    private function normalizeNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
