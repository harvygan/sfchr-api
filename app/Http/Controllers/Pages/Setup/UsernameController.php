<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\UserManagement\UserModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Illuminate\Support\Facades\Hash;

class UsernameController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the username management page
     */
    public function index()
    {
        abort_unless(auth()->user()?->can('view users'), 403);

        return view('pages.setup.username.index');
    }

    /**
     * Load all users with their assigned role
     */
    public function loadUser()
    {
        abort_unless(auth()->user()?->can('view users'), 403);

        $users = UserModel::with('roles:name')
            ->select(['id', 'username', 'fullname', 'position'])
            ->orderBy('id')
            ->get()
            ->map(fn ($user) => [
                'id'        => $user->id,
                'username'  => $user->username,
                'fullname'  => $user->fullname,
                'position'  => $user->position,
                'role_name' => $user->roles->first()->name ?? '',
            ]);

        $roles = Role::orderBy('name')->get(['name']);

        return response()->json([
            'success' => true,
            'data' => [
                'users'  => $users,
                'levels' => $roles,
            ],
        ]);
    }

    /**
     * Create a new user and assign a role
     */
    public function createUser(Request $request)
    {

        abort_unless(auth()->user()?->can('create users') && auth()->user()?->can('assign roles'), 403);

        $request->validate([
            'role_name' => 'required|string|exists:roles,name',
            'fullname'  => 'required|string|max:255',
            'position'  => 'nullable|string|max:255',
            'username'  => 'required|string|max:255|unique:muser,username',
            'password'  => 'required|string|min:4|confirmed',
        ]);

        DB::transaction(function () use ($request) {
            $user = UserModel::create([
                'fullname'  => $request->fullname,
                'username'  => $request->username,
                'uname'     => $request->username,
                'position'  => $request->position ?? '',
                'spassword' => Hash::make($request->password),
            ]);

            $user->assignRole($request->role_name);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        return response()->json([
            'success' => true,
            'message' => 'User created successfully.',
        ]);
    }

    /**
     * Update an existing user and their role
     */
    public function updateUser(Request $request)
    {

        abort_unless(auth()->user()?->can('edit users') && auth()->user()?->can('assign roles'), 403);
        $request->validate([
            'id'        => 'required|integer|exists:muser,id',
            'role_name' => 'required|string|exists:roles,name',
            'fullname'  => 'required|string|max:255',
            'position'  => 'nullable|string|max:255',
            'username'  => [
                'required',
                'string',
                'max:255',
                Rule::unique('muser', 'username')->ignore($request->id),
            ],
            'password'  => 'nullable|string|min:4|confirmed',
        ]);

        DB::transaction(function () use ($request) {
            $user = UserModel::findOrFail($request->id);

            $data = [
                'fullname' => $request->fullname,
                'username' => $request->username,
                'uname'    => $request->username,
                'position' => $request->position ?? '',
            ];

            if ($request->filled('password')) {
                $data['spassword'] = Hash::make($request->password);
            }

            $user->update($data);
            $user->syncRoles([$request->role_name]);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        return response()->json([
            'success' => true,
            'message' => 'User updated successfully.',
        ]);
    }

    /**
     * Delete a user
     */
    public function deleteUser(Request $request)
    {

        abort_unless(auth()->user()?->can('delete users'), 403);

        $request->validate([
            'id' => 'required|integer|exists:muser,id',
        ]);

        UserModel::findOrFail($request->id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'User deleted successfully.',
        ]);
    }
}
