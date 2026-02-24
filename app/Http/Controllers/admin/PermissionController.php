<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Js;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    public function index(): View
    {
        $permissions = Permission::with('roles')
            ->orderBy('group')
            ->orderBy('name')
            ->get()
            ->groupBy('group');

        return view('pages.admin.permission.index', compact('permissions'));
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|unique:permissions,name',
            'group' => 'required|string',
        ]);

        $permission = Permission::create([
            'name' => $request->name,
            'group' => $request->group,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Permission created successfully!',
            'permission' => $permission
        ]);
    }
}
