<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\PositionModel;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AccountContextService;
use App\Services\Authorization\RoleAssignmentService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use RuntimeException;

class UsernameController extends Controller
{
    private const MODULE_KEY = 'username';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly AccountContextService $accountContext,
        private readonly RoleAssignmentService $roleAssignment
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view users'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed username management page for user account and role assignment administration.'
        );

        return view('pages.setup.username.index');
    }

    public function loadUser(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view users'), 403);

        $users = UserModel::with(['roles:name', 'canonicalPosition:id,title'])
            ->select(['id', 'username', 'fullname', 'position', 'position_id', 'employee_id', 'account_context'])
            ->orderBy('id')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'username' => $user->username,
                'fullname' => $user->fullname,
                'position_id' => $user->position_id,
                'position' => $user->canonicalPosition?->title ?: $user->position,
                'role_name' => $user->roles->first()->name ?? '',
                'employee_id' => $user->employee_id,
                'account_context' => $this->resolveContextLabel($user),
            ]);

        $roles = Role::where('guard_name', 'web')
            ->orderBy('name')
            ->get(['name', 'is_employee_role']);

        return response()->json([
            'success' => true,
            'data' => [
                'users' => $users,
                'levels' => $roles,
                'positions' => PositionModel::query()->orderBy('title')->get(['id', 'title']),
            ],
        ]);
    }

    public function createUser(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create users') && auth()->user()?->can('assign roles'), 403);

        $request->validate([
            'role_name' => [
                'required',
                'string',
                Rule::exists('roles', 'name')->where(fn ($query) => $query
                    ->where('guard_name', 'web')
                    ->where('is_employee_role', false)),
            ],
            'fullname' => 'required|string|max:255',
            'position_id' => ['required', 'integer', Rule::exists('emposition', 'id')],
            'username' => 'required|string|max:255|unique:muser,username',
            'password' => 'required|string|min:4|confirmed',
            'account_context' => 'prohibited',
        ]);

        $user = null;

        DB::transaction(function () use ($request, &$user) {
            $position = PositionModel::query()->findOrFail($request->integer('position_id'));
            $user = UserModel::create([
                'fullname' => $request->fullname,
                'username' => $request->username,
                'uname' => $request->username,
                'position_id' => $position->id,
                'position' => $position->title,
                'spassword' => Hash::make($request->password),
                'account_context' => UserModel::CONTEXT_BACK_OFFICE,
            ]);

            $role = Role::backOfficeContext()
                ->where('guard_name', 'web')
                ->where('name', $request->role_name)
                ->firstOrFail();

            $user = $this->roleAssignment->assign($user, $role);
        });

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Created user account: %s.',
                $this->describeUser($user)
            ),
            employeeId: $user?->employee_id
        );

        return response()->json([
            'success' => true,
            'message' => 'User created successfully.',
        ]);
    }

    public function updateUser(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('edit users') && auth()->user()?->can('assign roles'), 403);

        $request->validate([
            'id' => 'required|integer|exists:muser,id',
            'role_name' => 'required|string',
            'fullname' => 'required|string|max:255',
            'position_id' => ['required', 'integer', Rule::exists('emposition', 'id')],
            'username' => [
                'required',
                'string',
                'max:255',
                Rule::unique('muser', 'username')->ignore($request->id),
            ],
            'password' => 'nullable|string|min:4|confirmed',
            'account_context' => 'prohibited',
        ]);

        $user = UserModel::with('roles:name')->findOrFail($request->id);

        if (! $user->hasResolvedAccountContext()) {
            return response()->json([
                'success' => false,
                'message' => 'This account is unresolved and requires approved administrative remediation.',
            ], 409);
        }

        $role = Role::query()
            ->where('name', $request->role_name)
            ->where('guard_name', 'web')
            ->first();

        if (! $role) {
            return response()->json([
                'success' => false,
                'message' => 'The selected role is invalid.',
            ], 422);
        }

        try {
            $this->accountContext->assertRoleMatchesAccount($user, $role);
        } catch (RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }
        $old = $user->getOriginal();
        $oldRoleName = $user->roles->first()->name ?? null;
        $passwordUpdated = false;

        DB::transaction(function () use ($request, $user, $role, &$passwordUpdated) {
            $position = PositionModel::query()->findOrFail($request->integer('position_id'));
            $data = [
                'fullname' => $request->fullname,
                'username' => $request->username,
                'uname' => $request->username,
                'position_id' => $position->id,
                'position' => $position->title,
            ];

            if ($request->filled('password')) {
                $data['spassword'] = Hash::make($request->password);
                $passwordUpdated = true;
            }

            $user->update($data);
            $this->roleAssignment->assign($user, $role);
        });

        $user->load('roles:name');

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated user account: %s; changes: %s.',
                $this->describeUser($user),
                $this->buildUserChangeSummary($old, $user, $oldRoleName, $passwordUpdated)
            ),
            employeeId: $user->employee_id
        );

        return response()->json([
            'success' => true,
            'message' => 'User updated successfully.',
        ]);
    }

    public function deleteUser(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete users'), 403);

        $request->validate([
            'id' => 'required|integer|exists:muser,id',
        ]);

        $user = UserModel::with('roles:name')->findOrFail($request->id);
        $userSummary = $this->describeUser($user);
        $employeeId = $user->employee_id;

        $user->delete();

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf(
                'Deleted user account: %s.',
                $userSummary
            ),
            employeeId: $employeeId
        );

        return response()->json([
            'success' => true,
            'message' => 'User deleted successfully.',
        ]);
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so username management actions still work.
        }
    }

    private function resolveContextLabel(UserModel $user): string
    {
        return $user->hasResolvedAccountContext()
            ? (string) $user->account_context
            : 'unresolved';
    }

    private function describeUser(UserModel $user): string
    {
        $roleName = $user->roles->first()->name ?? null;

        return sprintf(
            'id=%d, username=%s, fullname=%s, position=%s, role=%s, employee_id=%s',
            (int) $user->id,
            $this->formatAuditValue($user->username),
            $this->formatAuditValue($user->fullname),
            $this->formatAuditValue($user->position),
            $this->formatAuditValue($roleName),
            $this->formatAuditValue($user->employee_id)
        );
    }

    private function buildUserChangeSummary(
        array $old,
        UserModel $user,
        ?string $oldRoleName,
        bool $passwordUpdated
    ): string {
        $fields = ['fullname', 'username', 'position', 'position_id'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $user->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        $newRoleName = $user->roles->first()->name ?? null;

        if ((string) $oldRoleName !== (string) $newRoleName) {
            $changes[] = sprintf(
                'role: %s -> %s',
                $this->formatAuditValue($oldRoleName),
                $this->formatAuditValue($newRoleName)
            );
        }

        if ($passwordUpdated) {
            $changes[] = 'password: updated';
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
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
