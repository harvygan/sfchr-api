<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::with('permissions')->get();
        $permissionGroups = Permission::all()
            ->groupBy('group')
            ->map(fn($group) => $group->pluck('name'));

        return view('pages.admin.user-level.roles', compact('roles', 'permissionGroups'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|unique:roles,name',
            'is_employee_role' => 'required|boolean',
            'permissions' => 'array',
            'permissions.*' => 'integer|exists:permissions,id',
        ]);

        $role = DB::transaction(function () use ($request): Role {
            $role = Role::create([
                'name' => $request->name,
                'guard_name' => 'web',
                'is_employee_role' => $request->boolean('is_employee_role'),
            ]);
            $permissions = Permission::query()
                ->whereIn('id', $request->input('permissions', []))
                ->where('guard_name', 'web')
                ->allowedForRole($role)
                ->get();

            if ($permissions->count() !== count(array_unique($request->input('permissions', [])))) {
                abort(422, 'One or more permissions are invalid for this role context.');
            }

            $role->syncPermissions($permissions);

            return $role;
        });

        return response()->json(['status' => 'success', 'role' => $role]);
    }

    public function edit($id)
    {
        $role = Role::findOrFail($id);
        $permissions = Permission::all()->groupBy('group');
        return response()->json([
            'role' => $role,
            'permissions' => $permissions,
            'assigned' => $role->permissions->pluck('name'),
        ]);
    }

    public function update(Request $request, $id)
    {
        $role = Role::findOrFail($id);
        $request->validate([
            'name' => 'required|string|unique:roles,name,' . $id,
            'permissions' => 'array',
        ]);

        $role->update(['name' => $request->name]);
        $role->syncPermissions($request->permissions ?? []);

        return response()->json(['status' => 'success']);
    }
}
