<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
// use Spatie\Permission\Models\Permission;
use App\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class UserLevelController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the user levels page
     */
    public function index()
    {
        abort_unless(auth()->user()?->can('view roles'), 403);

        return view('pages.setup.userlevel.index');
    }

    public function loadLevel()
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
    public function createLevel(Request $request)
    {
        abort_unless(auth()->user()?->can('create roles'), 403);

        $request->validate([
            'code' => 'required|string|max:100|unique:roles,name',
        ]);

        DB::transaction(function () use ($request) {
            Role::create([
                'name' => $request->code,
                'guard_name' => 'web',
            ]);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        return response()->json([
            'success' => true,
            'message' => 'Role created successfully.',
        ]);
    }

    /**
     * Update an existing role
     */
    public function updateLevel(Request $request)
    {
    
        abort_unless(auth()->user()?->can('edit roles'), 403);

        $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
            'code' => 'required|string|max:100|unique:roles,name,' . $request->role_id,
        ]);

        $role = Role::findOrFail($request->role_id);

        // OPTIONAL: protect system roles
        if (in_array($role->name, ['super-admin'])) {
            abort(403, 'This role cannot be renamed.');
        }

        DB::transaction(function () use ($role, $request) {
            $role->update(['name' => $request->code]);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        return response()->json([
            'success' => true,
            'message' => 'Role updated successfully.',
        ]);
    }

    /**
     * Delete a role
     */
    public function deleteLevel(Request $request)
    {
        // ✅ Ensure user has permission
        abort_unless(auth()->user()?->can('delete roles'), 403);

        // ✅ Validate input
        $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
        ]);

        $role = Role::findOrFail($request->role_id);

        // ❌ Protect system roles
        if (in_array($role->name, ['admin', 'super-admin'])) {
            return response()->json([
                'success' => false,
                'message' => 'This role cannot be deleted.',
            ], 403);
        }

        // Prevent deletion if assigned to users
        if ($role->users()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Role is still assigned to users.',
            ], 409);
        }

        // 🔥 Detach permissions first
        $role->syncPermissions([]);

        // 🔥 Clear Spatie cache
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // 🔥 Delete role
        $role->delete();

        return response()->json([
            'success' => true,
            'message' => 'Role deleted successfully.',
        ]);
    }

    /**
     * Get permissions for a role
     */
    public function getPrivileges($role_id)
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
    public function savePrivileges(Request $request)
    {
        
        abort_unless(auth()->user()?->can('assign permissions'), 403);

        $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
            'permissions' => 'array',
            'permissions.*' => 'integer|exists:permissions,id',
        ]);

        $role = Role::findOrFail($request->role_id);

        $permissionNames = Permission::whereIn(
            'id',
            $request->permissions ?? []
        )->pluck('name')->toArray();

        DB::transaction(function () use ($role, $permissionNames) {
            $role->syncPermissions($permissionNames);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        return response()->json([
            'success' => true,
            'message' => 'Permissions saved successfully.',
        ]);
    }
}