<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\UserManagement\UserModel;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UsernameController extends Controller
{
    /**
     * Show the username management page
     */
    public function index()
    {
        return view('pages.setup.username.index');
    }

    /**
     * Load all users with their assigned role
     */
    public function loadUser()
    {
        $users = UserModel::with('roles')
            ->select(['id', 'username', 'fullname', 'position'])
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn($user) => [
                'id'        => $user->id,
                'username'  => $user->username,
                'fullname'  => $user->fullname,
                'position'  => $user->position,
                'role_name' => $user->getRoleNames()->first() ?? '',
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
        $request->validate([
            'role_name' => 'required|string|exists:roles,name',
            'fullname'  => 'required|string|max:255',
            'position'  => 'nullable|string|max:255',
            'username'  => 'required|string|max:255|unique:muser,username',
            'password'  => 'required|string|min:4|confirmed',
        ]);

        $user = UserModel::create([
            'fullname'  => $request->fullname,
            'username'  => $request->username,
            'uname'     => $request->username, // uname mirrors username
            'position'  => $request->position ?? '',
            'spassword' => md5($request->password), // MD5 password
        ]);

        // Assign role
        $user->assignRole($request->role_name);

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

        $user = UserModel::findOrFail($request->id);

        $data = [
            'fullname' => $request->fullname,
            'username' => $request->username,
            'uname'    => $request->username, // keep uname in sync
            'position' => $request->position ?? '',
        ];

        if ($request->filled('password')) {
            $data['spassword'] = md5($request->password); // MD5 password
        }

        $user->update($data);

        // Sync role
        $user->syncRoles([$request->role_name]);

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
