<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use Illuminate\Http\Request;

class UserManagementController extends Controller
{
    // LIST
        public function index()
    {
        $users = UserModel::all();
        $roles = Role::all(); // fetch all roles

        // pass both users and roles to the view
        return view('pages.admin.user-management.index', compact('users', 'roles'));
    }

    // STORE
    public function store(Request $request)
    {
        UserModel::create([
            'fullname' => $request->fullname,
            'username' => $request->username,
            'uname'    => $request->uname,
            'dept'     => $request->dept,
            'position' => $request->position,
            'spassword'=> bcrypt($request->password),
            'account_context' => UserModel::CONTEXT_BACK_OFFICE,
        ]);

        return redirect()->back()->with('success', 'User added successfully');
    }

    // EDIT (AJAX or normal)
    public function edit($id)
    {
        return response()->json(UserModel::findOrFail($id));
    }

    // UPDATE ✅
    public function update(Request $request, $id)
    {
        $user = UserModel::findOrFail($id);

        $user->update([
            'fullname' => $request->fullname,
            'username' => $request->username,
            'uname'    => $request->uname,
            'dept'     => $request->dept,
            'position' => $request->position,
        ]);

        return redirect()->back()->with('success', 'User updated successfully');
    }

    // DELETE ✅
    public function destroy($id)
    {
        UserModel::findOrFail($id)->delete();
        return redirect()->back()->with('success', 'User deleted successfully');
    }
}
