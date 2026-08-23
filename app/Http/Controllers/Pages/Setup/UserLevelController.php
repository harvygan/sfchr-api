<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\PermissionContextService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class UserLevelController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly PermissionContextService $permissionContext
    ) {
        $this->middleware('auth');
    }

    /**
     * Show the user levels page
     */
    public function index()
    {
        abort_unless(auth()->user()?->can('view roles'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed user level management page.'
        );

        return view('pages.setup.userlevel.index');
    }

    public function loadLevel(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view roles'), 403);

        $roles = Role::orderBy('name')->get(['id', 'name', 'guard_name', 'is_employee_role']);

        return response()->json([
            'success' => true,
            'data' => ['levels' => $roles],
        ]);
    }

    /**
     * Create a new role
     */
    public function createLevel(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create roles'), 403);

        $request->validate([
            'code' => 'required|string|max:100|unique:roles,name',
            'is_employee_role' => 'required|boolean',
        ]);

        if (
            $request->code === (string) config('authorization.default_employee_role', 'employee')
            && ! $request->boolean('is_employee_role')
        ) {
            return response()->json([
                'success' => false,
                'message' => 'The configured default Employee role must be classified for Employee Pages.',
            ], 422);
        }

        $role = DB::transaction(function () use ($request) {
            $role = Role::create([
                'name' => $request->code,
                'guard_name' => 'web',
                'is_employee_role' => $request->boolean('is_employee_role'),
            ]);

            return $role;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Created user level: role=id=%d, name=%s.',
                $role->id,
                $role->name
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Role created successfully.',
        ]);
    }

    /**
     * Update an existing role
     */
    public function updateLevel(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('edit roles'), 403);

        $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
            'code' => 'required|string|max:100|unique:roles,name,' . $request->role_id,
            'is_employee_role' => 'required|boolean',
            'confirm_context_change' => 'nullable|boolean',
        ]);

        $defaultEmployeeRole = (string) config('authorization.default_employee_role', 'employee');
        $newContext = $request->boolean('is_employee_role');
        $result = DB::transaction(function () use ($request, $defaultEmployeeRole, $newContext): array {
            $locked = Role::query()->lockForUpdate()->findOrFail($request->role_id);
            $locked->load('permissions');

            if (in_array($locked->name, ['super-admin'], true)) {
                abort(403, 'This role cannot be renamed.');
            }

            if ($locked->name === $defaultEmployeeRole) {
                if ($request->code !== $defaultEmployeeRole) {
                    return [
                        'outcome' => 'default_rename_rejected',
                        'message' => 'Update authorization.default_employee_role before renaming the configured default Employee role.',
                    ];
                }

                if (! $newContext) {
                    return [
                        'outcome' => 'default_context_rejected',
                        'message' => 'The configured default Employee role cannot be changed to Back Office context.',
                    ];
                }
            }

            $oldRoleName = $locked->name;
            $contextChanged = ! $locked->hasResolvedContext()
                || $locked->isEmployeeContext() !== $newContext;
            $incompatible = collect();

            if ($contextChanged) {
                $assignedAccountCount = DB::table(config('permission.table_names.model_has_roles'))
                    ->where('role_id', $locked->id)
                    ->where('model_type', UserModel::class)
                    ->count();

                if ($assignedAccountCount > 0) {
                    return [
                        'outcome' => 'assigned_accounts',
                        'assigned_account_count' => $assignedAccountCount,
                    ];
                }

                $candidate = clone $locked;
                $candidate->is_employee_role = $newContext;
                $incompatible = $this->permissionContext->incompatible($candidate, $locked->permissions);

                if ($incompatible->isNotEmpty() && ! $request->boolean('confirm_context_change')) {
                    return [
                        'outcome' => 'confirmation_required',
                        'incompatible' => $incompatible,
                    ];
                }
            }

            $locked->update([
                'name' => $request->code,
                'is_employee_role' => $newContext,
            ]);

            if ($contextChanged && $incompatible->isNotEmpty()) {
                $locked->syncPermissions(
                    $locked->permissions->reject(fn (Permission $permission) => $incompatible->contains('id', $permission->id))
                );
            }

            return [
                'outcome' => 'updated',
                'role' => $locked,
                'old_role_name' => $oldRoleName,
            ];
        });

        if (in_array($result['outcome'], ['default_rename_rejected', 'default_context_rejected'], true)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ], 422);
        }

        if ($result['outcome'] === 'assigned_accounts') {
            $assignedAccountCount = $result['assigned_account_count'];

            return response()->json([
                'success' => false,
                'message' => "Role context cannot change while assigned to {$assignedAccountCount} account(s). Reassign those accounts first.",
                'assigned_account_count' => $assignedAccountCount,
            ], 409);
        }

        if ($result['outcome'] === 'confirmation_required') {
            $incompatible = $result['incompatible'];

            return response()->json([
                'success' => false,
                'requires_confirmation' => true,
                'message' => 'Changing context will remove incompatible permissions. Confirm to continue.',
                'incompatible_permission_count' => $incompatible->count(),
                'incompatible_permissions' => $incompatible->map->only(['id', 'name', 'permission_context'])->values(),
            ], 409);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = $result['role']->refresh();
        $oldRoleName = $result['old_role_name'];

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated user level: role=id=%d, name=%s -> %s.',
                $role->id,
                $oldRoleName,
                $role->name
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Role updated successfully.',
        ]);
    }

    /**
     * Delete a role
     */
    public function deleteLevel(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete roles'), 403);

        $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
        ]);

        $role = Role::findOrFail($request->role_id);

        if (in_array($role->name, ['admin', 'super-admin'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This role cannot be deleted.',
            ], 403);
        }

        if ($role->users()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Role is still assigned to users.',
            ], 409);
        }

        $roleId = $role->id;
        $roleName = $role->name;

        $role->syncPermissions([]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role->delete();

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf(
                'Deleted user level: role=id=%d, name=%s.',
                $roleId,
                $roleName
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Role deleted successfully.',
        ]);
    }

    /**
     * Get permissions for a role
     */
    public function getPrivileges($role_id): JsonResponse
    {
        abort_unless(auth()->user()?->can('assign permissions'), 403);

        $role = Role::with('permissions')->findOrFail($role_id);

        if (! $role->hasResolvedContext()) {
            return response()->json([
                'success' => false,
                'message' => 'This role context is unresolved. Classify the role before managing privileges.',
            ], 409);
        }

        $permissions = $this->permissionContext->allowedQuery($role)
            ->whereNotNull('group')
            ->whereNotNull('sub_group')
            ->orderBy('group')
            ->orderBy('sub_group')
            ->orderBy('name')
            ->get();

        $incompatible = $this->permissionContext->incompatible($role, $role->permissions);
        $unresolvedPermissions = Permission::query()
            ->where('guard_name', $role->guard_name)
            ->whereNull('permission_context')
            ->orderBy('name')
            ->get(['id', 'name', 'fname']);

        return response()->json([
            'success' => true,
            'data' => [
                'role' => $role,
                'permissions' => $permissions,
                'assigned' => $role->permissions->pluck('id')->toArray(),
                'role_context' => $role->isEmployeeContext() ? 'employee' : 'admin',
                'incompatible_assigned' => $incompatible->map->only(['id', 'name', 'fname', 'permission_context'])->values(),
                'unresolved_permissions' => $unresolvedPermissions,
            ],
        ]);
    }

    /**
     * Save permissions for a role
     */
    public function savePrivileges(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('assign permissions'), 403);

        $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
            'permissions' => 'nullable|array',
            'permissions.*' => 'integer',
        ]);

        $submittedIds = collect($request->input('permissions', []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $result = DB::transaction(function () use ($request, $submittedIds): array {
            $role = Role::with('permissions')->lockForUpdate()->findOrFail($request->role_id);

            if (! $role->hasResolvedContext()) {
                return [
                    'valid' => false,
                    'role' => $role,
                    'missing_ids' => collect(),
                    'incompatible' => collect(),
                    'unresolved_role' => true,
                ];
            }
            $oldPermissionNames = $role->permissions->pluck('name')->sort()->values()->toArray();
            $permissions = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('id', $submittedIds)
                ->lockForUpdate()
                ->get();

            $missingIds = $submittedIds->diff($permissions->pluck('id'))->values();
            $incompatible = $this->permissionContext->incompatible($role, $permissions);

            if ($missingIds->isNotEmpty() || $incompatible->isNotEmpty()) {
                return [
                    'valid' => false,
                    'role' => $role,
                    'missing_ids' => $missingIds,
                    'incompatible' => $incompatible,
                    'unresolved_role' => false,
                ];
            }

            $role->syncPermissions($permissions->pluck('name')->all());

            return [
                'valid' => true,
                'role' => $role,
                'old_names' => $oldPermissionNames,
                'new_names' => $permissions->pluck('name')->sort()->values()->toArray(),
                'unresolved_role' => false,
            ];
        });

        if (! $result['valid']) {
            return response()->json([
                'success' => false,
                'message' => ($result['unresolved_role'] ?? false)
                    ? 'This role context is unresolved. Classify the role before managing privileges.'
                    : 'One or more submitted permissions are invalid for this role context.',
                'expected_permission_context' => ($result['unresolved_role'] ?? false)
                    ? null
                    : $this->permissionContext->expectedContextLabel($result['role']),
                'invalid_ids' => $result['missing_ids']->all(),
                'incompatible_permissions' => $result['incompatible']->map->only(['id', 'name', 'permission_context'])->values(),
            ], 422);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = $result['role'];
        $oldPermissionNames = $result['old_names'];
        $permissionNames = $result['new_names'];

        $oldPermissionsText = empty($oldPermissionNames)
            ? '(none)'
            : implode(', ', $oldPermissionNames);

        $newPermissionsText = empty($permissionNames)
            ? '(none)'
            : implode(', ', $permissionNames);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated role privileges: role=id=%d, name=%s, permissions=%s -> %s.',
                $role->id,
                $role->name,
                $oldPermissionsText,
                $newPermissionsText
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Permissions saved successfully.',
        ]);
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        $this->activityLogger->write(
            moduleKey: 'user_level',
            actionKey: $actionKey,
            activity: $activity,
            employeeId: null
        );
    }
}
