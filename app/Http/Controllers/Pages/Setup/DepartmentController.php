<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\DepartmentModel;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use App\Models\UserManagement\UserModel;

class DepartmentController extends Controller
{
        public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view department'), 403);

        // Return the Blade view for the Branch page
        return view('pages.setup.department.index');
    }

    public function loadDepartment(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view department'), 403);

        $branches = DepartmentModel::with('head')->get();
        $users = UserModel::all();

        LogHistory::create([
            'uid'      => auth()->id(),
            'activity' => "Get Data Department",
            'logdate'  => now(),
            'actionType' => "View"
        ]);

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'department' => $branches,
                'users'    => $users
            ]
        ]);
    }

    public function createDepartment(Request $request) : JsonResponse
    {
        abort_unless(auth()->user()?->can('create department'), 403);
        try {

            $validated = $request->validate([
                'code'    => 'required|string',
                'name'    => 'nullable|string',
                'headid'  => 'nullable|string',
            ]);

            if (DepartmentModel::where('code', $validated['code'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Department code already exists.',
                    'errors'  => ['code' => ['This Department code is already taken.']]
                ], 200);
            }

            $department = DepartmentModel::create($validated);

            LogHistory::create([
                'uid'      => auth()->id(),
                'activity' => "Created Department: Code={$department->code}, Name={$department->name}",
                'logdate'  => now(),
                'actionType' => "Create"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Department created successfully!',
                'data'    => $department
            ], 201);

        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $e->errors()
            ], 422);

        } catch (\Exception $e) {

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    public function updateDepartment(Request $request) : JsonResponse
    {
        abort_unless(auth()->user()?->can('update department'), 403);

        try {
            $validated = $request->validate([
                'id'      => 'required|integer|exists:comoffice,id',
                'code'    => 'required|string',
                'name'    => 'nullable|string',
                'headid'  => 'nullable|integer|exists:muser,id',
            ]);

            // Check duplicate code (excluding current branch)
            if (DepartmentModel::where('code', $validated['code'])
                ->where('id', '!=', $validated['id'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Branch code already exists.'
                ], 409);
            }

            $department = DepartmentModel::find($validated['id']);
            $old    = $department->getOriginal();

            $department->update($validated);


            LogHistory::create([
                'uid'      => auth()->id(),
                'activity' => "Updated Department: ID={$department->id}, Old=" . json_encode($old) . ", New=" . json_encode($department->getAttributes()),
                'logdate'  => now(),
                'actionType' => "Update"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Department updated successfully!',
                'data' => $department
            ], 200);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    public function deleteDepartment(Request $request): JsonResponse
{
    abort_unless(auth()->user()?->can('delete department'), 403);

    try {
        $validated = $request->validate([
            'id' => 'required|integer|exists:comoffice,id',
        ]);

        $department = DepartmentModel::findOrFail($validated['id']);
        $old = $department->getOriginal();

        $department->delete();

        LogHistory::create([
            'uid'        => auth()->id(),
            'activity'   => "Deleted Department: ID={$validated['id']}, Data=" . json_encode($old),
            'logdate'    => now(),
            'actionType' => "Delete"
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Department deleted successfully!'
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Delete failed!',
            'error'   => $e->getMessage()
        ], 500);
    }
}


}
