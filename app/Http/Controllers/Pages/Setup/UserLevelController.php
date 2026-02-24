<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class UserLevelController extends Controller
{
    /**
     * Show the user levels page
     */
    public function index()
    {
        return view('pages.setup.userlevel.index');
    }

    /**
     * Load all roles (levels)
     */
    public function loadLevel()
    {
        $roles = Role::orderBy('name')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'levels' => $roles
            ]
        ]);
    }

    /**
     * Create a new role
     */
    public function createLevel(Request $request)
    {
        $request->validate([
            'code' => 'required|string|max:100|unique:roles,name',
        ]);

        Role::create([
            'name' => $request->code,
            'guard_name' => 'web',
        ]);

        return response()->json(['success' => true, 'message' => 'Role created successfully.']);
    }

    /**
     * Update an existing role
     */
    public function updateLevel(Request $request)
    {
        $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
            'code' => 'required|string|max:100|unique:roles,name,' . $request->role_id,
        ]);

        $role = Role::findOrFail($request->role_id);
        $role->name = $request->code;
        $role->save();

        return response()->json(['success' => true, 'message' => 'Role updated successfully.']);
    }

    /**
     * Delete a role
     */
    public function deleteLevel(Request $request)
    {
        $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
        ]);

        $role = Role::findOrFail($request->role_id);
        $role->delete();

        return response()->json(['success' => true, 'message' => 'Role deleted successfully.']);
    }

    /**
     * Get permissions for a role
     */
    public function getPrivileges($role_id)
    {
        $role = Role::findOrFail($role_id);
        $allPermissions = Permission::orderBy('name')->get();
        $assigned = $role->permissions->pluck('id')->toArray();

        return response()->json([
            'success' => true,
            'data' => [
                'role' => $role,
                'permissions' => $allPermissions,
                'assigned' => $assigned,
            ]
        ]);
    }

    /**
     * Save permissions for a role
     */
    public function savePrivileges(Request $request)
    {
        $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
            'permissions' => 'array',
            'permissions.*' => 'integer|exists:permissions,id',
        ]);

        $role = Role::findOrFail($request->role_id);

        $permissions = Permission::whereIn('id', $request->permissions ?? [])->pluck('name')->toArray();

        // Assign permissions
        $role->syncPermissions($permissions);

        return response()->json([
            'success' => true,
            'message' => 'Permissions saved successfully.',
        ]);
    }
}
