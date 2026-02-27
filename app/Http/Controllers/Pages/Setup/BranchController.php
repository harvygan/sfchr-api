<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ComBranch;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use App\Models\UserManagement\UserModel;
use App\Models\System\LogHistory;

class BranchController extends Controller
{
        public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        // Return the Blade view for the Branch page
        abort_unless(auth()->user()?->can('view branch'), 403);

        return view('pages.setup.branch.index');
    }
    
    public function loadBranch(): JsonResponse
    {
    
    abort_unless(auth()->user()?->can('view branch'), 403);

    $branches = ComBranch::with('head')->get();
    $users = UserModel::all();

    // Replace null fullname in branches -> head
    $branches->transform(function ($branch) {
        if ($branch->head) {
            $branch->head->fullname = $branch->head->fullname ?? $branch->head->username ?? $branch->head->uname ?? 'No Name';
        }
        return $branch;
    });

    // Also do this for users, so your dropdown shows names properly
    $users->transform(function ($user) {
        $user->fullname = $user->fullname ?? $user->username ?? $user->uname ?? 'No Name';
        return $user;
    });

    LogHistory::create([
        'uid'      => auth()->id(),
        'activity' => "Get Data Branch",
        'logdate'  => now(),
        'actionType' => "View"
    ]);

    return response()->json([
        'status' => true,
        'code'   => 200,
        'data'   => [
            'branches' => $branches,
            'users'    => $users
        ]
    ]);
    }


    public function createBranch(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create branch'), 403);

        try {
            $validated = $request->validate([
                'code'    => 'required|string',
                'name'    => 'nullable|string',
                'address' => 'required|string',
                'telno'   => 'required|string',
                'headid'  => 'nullable|string',
            ]);

            if (ComBranch::where('code', $validated['code'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Branch code already exists.',
                    'errors'  => ['code' => ['This branch code is already taken.']]
                ], 200);
            }

            $branch = ComBranch::create($validated);

            // ✅ Add log here
            LogHistory::create([
                'uid'      => auth()->id(),
                'activity' => "Created Branch: Code={$branch->code}, Name={$branch->name}",
                'logdate'  => now(),
                'actionType' => "Create"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Branch created successfully!',
                'data'    => $branch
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

    public function updateBranch(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update branch'), 403);

        try {
            $validated = $request->validate([
                'id'      => 'required|integer|exists:combranch,id',
                'code'    => 'required|string',
                'name'    => 'nullable|string',
                'address' => 'required|string',
                'telno'   => 'required|string',
                'headid'  => 'nullable|integer|exists:muser,id',
            ]);

            if (ComBranch::where('code', $validated['code'])
                ->where('id', '!=', $validated['id'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Branch code already exists.'
                ], 409);
            }

            $branch = ComBranch::find($validated['id']);
            $old    = $branch->getOriginal();

            $branch->update($validated);

            // ✅ Add log here
            LogHistory::create([
                'uid'      => auth()->id(),
                'activity' => "Updated Branch: ID={$branch->id}, Old=" . json_encode($old) . ", New=" . json_encode($branch->getAttributes()),
                'logdate'  => now(),
                'actionType' => "Update"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Branch updated successfully!',
                'data'    => $branch
            ], 200);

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
    
    
public function deleteBranch(Request $request): JsonResponse
{
    abort_unless(auth()->user()?->can('delete branch'), 403);

    try {
        $validated = $request->validate([
            'id' => 'required|integer|exists:combranch,id',
        ]);

        $branch = ComBranch::findOrFail($validated['id']);
        $old = $branch->getOriginal();

        $branch->delete();

        LogHistory::create([
            'uid'        => auth()->id(),
            'activity'   => "Deleted Branch: ID={$branch->id}, Data=" . json_encode($old),
            'logdate'    => now(),
            'actionType' => "Delete"
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Branch deleted successfully.'
        ], 200);

    } catch (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'success' => false,
            'message' => 'Validation failed',
            'errors'  => $e->errors()
        ], 422);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to delete branch.',
            'error'   => $e->getMessage()
        ], 500);
    }
}


}
