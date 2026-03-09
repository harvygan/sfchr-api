<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;
use App\Models\UserManagement\UserModel;
use App\Models\EmployeeModel;

class LoginController extends Controller
{
    public function viewLogin() : View
    {
        return view('pages.login.index');
    }


    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = UserModel::where('username', $request->username)->first();


           if ($user && $user->spassword === md5($request->password)) {
               Auth::login($user);
               $request->session()->regenerate();


               LogHistory::create([
                   'uid'      => auth()->id(),
                   'activity' => $user->username . ' logged in',
                   'logdate'  => now(),
                   'actionType' => "View"
                ]);


               return response()->json([
                   'status' => 200,
                   'success' => true,
                   'message' => 'Login successful',
                   'redirect' => route('dashboard'),
               ]);
            }

        return response()->json([
            'status' => 401,
            'success' => false,
            'message' => 'Invalid credentials',
        ], 401);
    }


    public function logout(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            LogHistory::create([
                'uid'        => $user->id,
                'activity'   => $user->username . ' logged out',
                'logdate'    => now(),
                'actionType' => "View"
            ]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('dashboard');
    }

}



