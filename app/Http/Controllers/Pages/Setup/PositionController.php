<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PositionModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class PositionController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view position'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed position management page.'
        );

        return view('pages.setup.positions.index');
    }

    public function loadPosition(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view position'), 403);

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'position' => PositionModel::all(),
            ]
        ]);
    }

    public function createPosition(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create position'), 403);

        try {
            $validated = $request->validate([
                'title' => 'required|string',
            ]);

            if (PositionModel::where('title', $validated['title'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Position title already exists.',
                    'errors'  => ['title' => ['This Position title is already taken.']]
                ], 200);
            }

            $position = PositionModel::create($validated);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created position: id=%d, title=%s.',
                    $position->id,
                    $position->title
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Position created successfully!',
                'data'    => $position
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

    public function updatePosition(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update position'), 403);

        try {
            $validated = $request->validate([
                'id'    => 'required|integer|exists:emposition,id',
                'title' => 'required|string',
            ]);

            if (PositionModel::where('title', $validated['title'])
                ->where('id', '!=', $validated['id'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Position code already exists.'
                ], 409);
            }

            $position = PositionModel::find($validated['id']);
            $oldTitle = $position->title;

            $position->update($validated);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated position: id=%d, title=%s -> %s.',
                    $position->id,
                    $oldTitle,
                    $position->title
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Position updated successfully!',
                'data' => $position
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

    public function deletePosition(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete position'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:emposition,id',
            ]);

            $position = PositionModel::findOrFail($validated['id']);
            $positionId = $position->id;
            $positionTitle = $position->title;

            $position->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted position: id=%d, title=%s.',
                    $positionId,
                    $positionTitle
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Position deleted successfully!'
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

    private function logActivity(string $actionKey, string $activity): void
    {
        $this->activityLogger->write(
            moduleKey: 'position',
            actionKey: $actionKey,
            activity: $activity,
            employeeId: null
        );
    }
}
