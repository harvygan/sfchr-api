<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

use App\Models\BenefitModel;
use App\Models\System\LogHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class BenefitController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view benefit'), 403);

        LogHistory::create([
        'uid'      => auth()->id(),
        'activity' => "View Benefits",
        'logdate'  => now(),
            'actionType' => "View"
        ]);
        
        return view('pages.setup.benefits.index');
    }

    public function loadBenefit() : JsonResponse
    {
        abort_unless(auth()->user()?->can('view benefit'), 403);

        $benefit = BenefitModel::all();

        LogHistory::create([
        'uid'      => auth()->id(),
        'activity' => "Get Benefits",
        'logdate'  => now(),
            'actionType' => "Load"
        ]);

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'Benefit' => $benefit
            ]
        ]);
    }

    public function updateContribution(Request $request) : JsonResponse
    {
        abort_unless(auth()->user()->can('check-uncheck contribution'), 403);
        $request->validate([
            'id'    => 'required|integer|exists:benefit,id',
            'field' => 'required|string',
            'value' => 'required|in:0,1',
        ]);

        $allowed = ['contri', 'tax', 'ssscon'];
        if (!in_array($request->field, $allowed)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Field not allowed'
            ], 400);
        }

        $benefit = BenefitModel::findOrFail($request->id);
        $benefit->{$request->field} = $request->value;
        $benefit->save();

        LogHistory::create([
            'uid'      => Auth::id(),
            'activity' => Auth::user()->name . ": Update benefit field "
                . $request->field . " to " . $request->value
                . " (Benefit ID: " . $benefit->id . ")",
            'logdate'  => now(),
            'actionType' => "Update"
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Field updated successfully',
            'field'   => $request->field,
            'value'   => $request->value,
        ]);
    }

    public function createBenefit(Request $request) : JsonResponse
    {
        abort_unless(auth()->user()->can('create benefit'), 403);
        try {
            $validated = $request->validate([
                'code'      => 'required|string',
                'name'      => 'required|string',
                'typebeni'  => 'required',
                'ratebeni'  => 'required_if:typebeni,2',
            ]);

            if (BenefitModel::where('code', $validated['code'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Benefit code already exists.',
                    'errors'  => ['code' => ['This benefit code is already taken.']]
                ], 200);
            }

            $benefit = BenefitModel::create($validated);

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => "Created Benefit: Code={$benefit->code}",
                'logdate'    => now(),
                'actionType' => "Create"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Benefit created successfully!',
                'data'    => $benefit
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

    public function updateBenefit(Request $request) : JsonResponse
    {
        abort_unless(auth()->user()->can('update benefit'), 403);

        try {
            $validated = $request->validate([
                'id'       => 'required|integer|exists:benefit,id',
                'code'     => 'required|string',
                'name'     => 'required|string',
                'typebeni' => 'required',
                'ratebeni' => 'required_if:typebeni,2',
            ]);

            if (BenefitModel::where('code', $validated['code'])
                ->where('id', '!=', $validated['id'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Benefit code already exists.'
                ], 409);
            }

           $benefit = BenefitModel::findOrFail($validated['id']);

            $old = $benefit->getOriginal(); 
            $benefit->update($validated);


            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => "Updated Benefit: ID={$benefit->id}, Old=" . json_encode($old) . ", New=" . json_encode($benefit->getAttributes()),
                'logdate'    => now(),
                'actionType' => "Update"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Benefit updated successfully!',
                'data'    => $benefit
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



public function deleteBenefit(Request $request): JsonResponse
{
    abort_unless(auth()->user()->can('delete benefit'), 403);

    try {
        $request->validate([
            'id' => 'required|integer|exists:benefit,id',
        ]);

        $benefit = BenefitModel::findOrFail($request->id);

        $benefit->schedules()->delete();
        $benefit->delete();

        return response()->json([
            'success' => true,
            'message' => 'Benefit + linked schedules deleted successfully.'
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to delete benefit.',
            'error'   => $e->getMessage()
        ], 500);
    }
}

}
