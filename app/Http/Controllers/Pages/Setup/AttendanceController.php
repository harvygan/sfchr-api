<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\System\LogHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use App\Models\TardinessModel;

class AttendanceController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(){

        abort_unless(auth()->user()?->can('view attendance'), 403);

        return view('pages.setup.attendance.index');
    }

    public function loadTardiness() : JsonResponse
    {
        abort_unless(auth()->user()?->can('view attendance'), 403);

        $tardiness = TardinessModel::with('deduction')->get();

        LogHistory::create([
            'uid'      => auth()->id(),
            'activity' => "View Attendance",
            'logdate'  => now(),
                'actionType' => "View"
            ]);

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'Tardiness' => $tardiness
            ]
        ]);
    }

    public function createAttendance(Request $request) : JsonResponse
    {

        abort_unless(auth()->user()?->can('create attendance'), 403);

        try {
            // Validate input
            $validated = $request->validate([
                'deduc'     => 'required|string',
                'tardi' => 'required',
                'tardie'   => 'required',
                'tardien'   => 'required',
                'tardin'    => 'required',
            ]);

            // Check duplicate code
            if (TardinessModel::where('deduc', $validated['deduc'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Attendance Deduction already exists.',
                    'errors'  => ['code' => ['This attendance deduction id is already taken.']]
                ], 200);
            }

            $attendance = TardinessModel::create($validated);

            LogHistory::create([
                'uid'      => auth()->id(),
                'activity' => "Created Attendance: Deduction={$attendance->id}",
                'logdate'  => now(),
                'actionType' => "Create"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Attendance created successfully!',
                'data'    => $attendance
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

    public function updateAttendance(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update attendance'), 403);

        try {
            // Validate input
            $validated = $request->validate([
                'deduc'     => 'required|string',
                'tardi'     => 'required|numeric',
                'tardie'    => 'required|numeric',
                'tardien'   => 'required|integer',
                'tardin'    => 'required|integer',
                'id'        => 'required|integer',
            ]);

            // Find the attendance record
            $attendance = TardinessModel::findOrFail($validated['id']);

            // Check for duplicate 'deduc' in other records
            if (TardinessModel::where('deduc', $validated['deduc'])->where('id', '!=', $validated['id'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Attendance Deduction already exists.',
                    'errors'  => ['deduc' => ['This attendance deduction id is already taken.']]
                ], 200);
            }

            // Update the record
            $attendance->update($validated);

            // Log the update
            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => "Updated Attendance: Deduction={$attendance->id}",
                'logdate'    => now(),
                'actionType' => "Update"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Attendance updated successfully!',
                'data'    => $attendance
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
    
    public function deleteAttendance(Request $request): JsonResponse
{   
    abort_unless(auth()->user()?->can('delete attendance'), 403);

    try {
        $validated = $request->validate([
            'id' => 'required|integer|exists:tardiness,id',
        ]);

        $attendance = TardinessModel::findOrFail($validated['id']);
        $old = $attendance->getOriginal();

        $attendance->delete();

        LogHistory::create([
            'uid'        => auth()->id(),
            'activity'   => "Deleted Attendance: ID={$validated['id']}, Data=" . json_encode($old),
            'logdate'    => now(),
            'actionType' => "Delete"
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Attendance deleted successfully!'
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

}
