<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\System\LogHistory;
use App\Models\TardinessModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view attendance'), 403);

        return view('pages.setup.attendance.index');
    }

    public function loadTardiness(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view attendance'), 403);

        $tardiness = TardinessModel::with('deduction')->get();

        $this->logAttendanceActivity(
            'view',
            'Viewed attendance tardiness records.'
        );

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'Tardiness' => $tardiness,
            ],
        ]);
    }

    public function createAttendance(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create attendance'), 403);

        try {
            $validated = $request->validate([
                'deduc' => 'required|string',
                'tardi' => 'required',
                'tardie' => 'required',
                'tardien' => 'required',
                'tardin' => 'required',
            ]);

            if (TardinessModel::where('deduc', $validated['deduc'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Attendance Deduction already exists.',
                    'errors' => ['code' => ['This attendance deduction id is already taken.']],
                ], 200);
            }

            $attendance = TardinessModel::create($validated);

            $this->logAttendanceActivity(
                'create',
                "Created attendance deduction: id={$attendance->id}, deduc={$attendance->deduc}"
            );

            return response()->json([
                'success' => true,
                'message' => 'Attendance created successfully!',
                'data' => $attendance,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateAttendance(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update attendance'), 403);

        try {
            $validated = $request->validate([
                'deduc' => 'required|string',
                'tardi' => 'required|numeric',
                'tardie' => 'required|numeric',
                'tardien' => 'required|integer',
                'tardin' => 'required|integer',
                'id' => 'required|integer',
            ]);

            $attendance = TardinessModel::findOrFail($validated['id']);

            if (
                TardinessModel::where('deduc', $validated['deduc'])
                    ->where('id', '!=', $validated['id'])
                    ->exists()
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Attendance Deduction already exists.',
                    'errors' => ['deduc' => ['This attendance deduction id is already taken.']],
                ], 200);
            }

            $attendance->update($validated);

            $this->logAttendanceActivity(
                'update',
                "Updated attendance deduction: id={$attendance->id}, deduc={$attendance->deduc}"
            );

            return response()->json([
                'success' => true,
                'message' => 'Attendance updated successfully!',
                'data' => $attendance,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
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

            $this->logAttendanceActivity(
                'delete',
                'Deleted attendance deduction: id=' . $validated['id'] . ', data=' . json_encode($old)
            );

            return response()->json([
                'success' => true,
                'message' => 'Attendance deleted successfully!',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function logAttendanceActivity(string $actionKey, string $activity): void
    {
        $loggedAt = now();
        $userId = Auth::id();

        LogHistory::create([
            'uid' => $userId,
            'activity' => $activity,
            'logdate' => $loggedAt,
            'actionType' => ucfirst($actionKey),
            'logged_at' => $loggedAt,
            'module_key' => 'attendance',
            'action_key' => $actionKey,
            'actor_user_id' => $userId,
            'employee_id' => null,
            'log_version' => 2,
        ]);
    }
}
