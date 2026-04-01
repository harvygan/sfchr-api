<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserLevelController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger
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

        $roles = Role::orderBy('name')->get();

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
        ]);

        $role = DB::transaction(function () use ($request) {
            $role = Role::create([
                'name' => $request->code,
                'guard_name' => 'web',
            ]);

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role;
        });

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
        ]);

        $role = Role::findOrFail($request->role_id);

        if (in_array($role->name, ['super-admin'], true)) {
            abort(403, 'This role cannot be renamed.');
        }

        $oldRoleName = $role->name;

        DB::transaction(function () use ($role, $request) {
            $role->update(['name' => $request->code]);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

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

        $permissions = Permission::whereNotNull('group')
            ->whereNotNull('sub_group')
            ->orderBy('group')
            ->orderBy('sub_group')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'role' => $role,
                'permissions' => $permissions,
                'assigned' => $role->permissions->pluck('id')->toArray(),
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
            'permissions' => 'array',
            'permissions.*' => 'integer|exists:permissions,id',
        ]);

        $role = Role::with('permissions')->findOrFail($request->role_id);

        $oldPermissionNames = $role->permissions
            ->pluck('name')
            ->sort()
            ->values()
            ->toArray();

        $permissionNames = Permission::whereIn(
            'id',
            $request->permissions ?? []
        )->pluck('name')->toArray();

        DB::transaction(function () use ($role, $permissionNames) {
            $role->syncPermissions($permissionNames);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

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
