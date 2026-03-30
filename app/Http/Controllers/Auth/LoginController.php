<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\UserManagement\UserModel;
use App\Models\EmployeeModel;

class LoginController extends Controller
{
    public function viewLogin(): View
    {
        return view('pages.login.index');
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = UserModel::where('username', trim($request->username))->first();

        if (!$user || empty($user->spassword)) {
            return response()->json([
                'status' => 401,
                'success' => false,
                'message' => 'Invalid credentials',
            ], 401);
        }

        if (!Hash::check($request->password, $user->spassword)) {
            return response()->json([
                'status' => 401,
                'success' => false,
                'message' => 'Invalid credentials',
            ], 401);
        }

        Auth::login($user);
        $request->session()->regenerate();

        LogHistory::create([
            'uid'        => $user->id,
            'activity'   => $user->username . ' logged in',
            'logdate'    => now(),
            'actionType' => 'View',
        ]);

        return response()->json([
            'status' => 200,
            'success' => true,
            'message' => 'Login successful',
            'redirect' => route('dashboard'),
        ]);
    }

    public function logout(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            LogHistory::create([
                'uid'        => $user->id,
                'activity'   => $user->username . ' logged out',
                'logdate'    => now(),
                'actionType' => 'View'
            ]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('dashboard');
    }
}
